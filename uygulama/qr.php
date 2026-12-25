<?php
// Küçük QR kod üretici (bayt modu, M düzeyi hata düzeltme, sürüm 1-6, en fazla 106 karakter).
// Hazır kütüphane ve GD eklentisi gerektirmez; sonucu SVG olarak döner.

function qrSvg($metin)
{
    // sürüm => [blok başına hata düzeltme baytı, blok sayısı, blok başına veri baytı]
    $surumler = [1 => [10, 1, 16], [16, 1, 28], [26, 1, 44], [18, 2, 32], [24, 2, 43], [16, 4, 27]];
    foreach ($surumler as $surum => list($ecc, $blok, $veriBoyu)) {
        if (strlen($metin) <= $blok * $veriBoyu - 2) {
            break;
        }
    }
    $kapasite = $blok * $veriBoyu;
    if (strlen($metin) > $kapasite - 2) {
        return null;
    }

    // 1) Veri bitleri: mod (0100) + uzunluk + baytlar + bitiş + dolgu
    $bit = '0100' . sprintf('%08b', strlen($metin));
    foreach (str_split($metin) as $h) {
        $bit .= sprintf('%08b', ord($h));
    }
    $bit .= '0000';
    $veri = array_map('bindec', str_split($bit, 8));
    for ($i = 0; count($veri) < $kapasite; $i++) {
        $veri[] = $i % 2 ? 0x11 : 0xEC;
    }

    // 2) Her bloğun hata düzeltme baytları; bloklar sırayla birer bayt karıştırılır
    $bloklar = array_chunk($veri, $veriBoyu);
    $duzeltme = array_map(function ($b) use ($ecc) { return reedSolomon($b, $ecc); }, $bloklar);
    $akis = '';
    foreach ([[$bloklar, $veriBoyu], [$duzeltme, $ecc]] as list($grup, $boy)) {
        for ($i = 0; $i < $boy; $i++) {
            foreach ($grup as $b) {
                $akis .= sprintf('%08b', $b[$i]);
            }
        }
    }

    // 3) Sabit desenler. $m: 0/1 değer, $sabit: veri yazılmayacak hücreler
    $n = 17 + 4 * $surum;
    $m = $sabit = array_fill(0, $n, array_fill(0, $n, 0));
    $yaz = function ($s, $k, $d) use (&$m, &$sabit, $n) {
        if ($s >= 0 && $k >= 0 && $s < $n && $k < $n) {
            $m[$s][$k] = $d ? 1 : 0;
            $sabit[$s][$k] = 1;
        }
    };
    for ($i = 0; $i < $n; $i++) { // zamanlama çizgileri
        $yaz(6, $i, $i % 2 === 0);
        $yaz($i, 6, $i % 2 === 0);
    }
    foreach ([[3, 3], [3, $n - 4], [$n - 4, 3]] as list($s, $k)) { // üç köşe karesi
        for ($a = -4; $a <= 4; $a++) {
            for ($b = -4; $b <= 4; $b++) {
                $u = max(abs($a), abs($b));
                $yaz($s + $a, $k + $b, $u !== 2 && $u !== 4);
            }
        }
    }
    if ($surum > 1) { // hizalama karesi
        for ($a = -2; $a <= 2; $a++) {
            for ($b = -2; $b <= 2; $b++) {
                $yaz($n - 7 + $a, $n - 7 + $b, max(abs($a), abs($b)) !== 1);
            }
        }
    }

    // 4) Biçim bilgisi: M düzeyi (00) + maske 0 (000) için standarttaki sabit değer
    $bicim = 0b101010000010010;
    for ($i = 0; $i < 15; $i++) {
        $d = $bicim >> $i & 1;
        $yaz($i < 6 ? $i : ($i < 8 ? $i + 1 : $n - 15 + $i), 8, $d);
        $yaz(8, $i < 8 ? $n - 1 - $i : ($i === 8 ? 7 : 14 - $i), $d);
    }
    $yaz($n - 8, 8, 1);

    // 5) Veriyi sağ alttan başlayıp iki sütunluk zikzakla yerleştir, maske 0 uygula
    $sira = 0;
    for ($sag = $n - 1, $yukari = true; $sag > 0; $sag -= 2, $yukari = !$yukari) {
        if ($sag === 6) {
            $sag--;
        }
        for ($i = 0; $i < $n; $i++) {
            $s = $yukari ? $n - 1 - $i : $i;
            foreach ([$sag, $sag - 1] as $k) {
                if (!$sabit[$s][$k]) {
                    $m[$s][$k] = (int)($akis[$sira++] ?? 0) ^ (($s + $k) % 2 === 0 ? 1 : 0);
                }
            }
        }
    }

    $yol = '';
    foreach ($m as $s => $satir) {
        foreach ($satir as $k => $d) {
            $yol .= $d ? 'M' . ($k + 2) . ' ' . ($s + 2) . 'h1v1h-1z' : '';
        }
    }
    $b = $n + 4;
    return "<svg xmlns=\"http://www.w3.org/2000/svg\" viewBox=\"0 0 $b $b\" shape-rendering=\"crispEdges\"><rect width=\"$b\" height=\"$b\" fill=\"#0B0F19\"/><path fill=\"#00F59B\" d=\"$yol\"/></svg>";
}

// GF(256) üzerinde çarpma (QR standardındaki 0x11D polinomu)
function gfCarp($a, $b)
{
    $r = 0;
    for (; $b; $b >>= 1) {
        if ($b & 1) {
            $r ^= $a;
        }
        $a = $a << 1 ^ ($a & 0x80 ? 0x11D : 0);
    }
    return $r;
}

function reedSolomon($veri, $adet)
{
    $uretec = [1];
    $kok = 1;
    for ($i = 0; $i < $adet; $i++) {
        $yeni = array_merge($uretec, [0]);
        foreach ($uretec as $j => $c) {
            $yeni[$j + 1] ^= gfCarp($c, $kok);
        }
        $uretec = $yeni;
        $kok = gfCarp($kok, 2);
    }
    $kalan = array_fill(0, $adet, 0);
    foreach ($veri as $v) {
        $carpan = $v ^ array_shift($kalan);
        $kalan[] = 0;
        foreach ($kalan as $j => $k) {
            $kalan[$j] = $k ^ gfCarp($uretec[$j + 1], $carpan);
        }
    }
    return $kalan;
}
