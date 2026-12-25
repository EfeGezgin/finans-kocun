<?php
// Bütün modüllerin kullandığı küçük yardımcılar: hata, doğrulama, metin ve sayı işlemleri.

// Kullanıcıya gösterilecek hata. api/index.php bunu yakalayıp JSON cevaba çevirir.
class ApiHatasi extends Exception
{
}

function hata($kod, $mesaj)
{
    throw new ApiHatasi($mesaj, $kod);
}

// ---------------- FORM DOĞRULAMA ----------------
// Hepsi aynı kalıpta çalışır: geçerliyse temiz değeri döner, değilse
// hangi alanın düzeltileceğini söyleyen bir hata fırlatır.

// Zorunlu metin. Etiket ve tırnak karakterleri tipografik karşılıklarına çevrilir;
// böylece kullanıcı metni sayfada HTML veya JavaScript olarak çalışamaz.
function metinAl($veri, $alan, $etiket, $enFazla = 100, $varsayilan = null)
{
    $deger = $veri[$alan] ?? null;
    if ($deger === null || $deger === '') {
        if ($varsayilan !== null) {
            return $varsayilan;
        }
        hata(400, "$etiket boş bırakılamaz.");
    }
    if (!is_string($deger)) {
        hata(400, "$etiket metin olmalıdır.");
    }
    $deger = trim(guvenliMetin($deger));
    if ($deger === '') {
        hata(400, "$etiket boş bırakılamaz.");
    }
    if (mb_strlen($deger) > $enFazla) {
        hata(400, "$etiket en fazla $enFazla karakter olabilir.");
    }
    return $deger;
}

function guvenliMetin($metin)
{
    $metin = strtr($metin, ['<' => '‹', '>' => '›', '"' => '”', "'" => '’', '`' => '’', '\\' => '/']);
    return preg_replace('/&(?=[#a-z])/i', '& ', $metin); // "&#39;" gibi HTML kodları da çalışmasın
}

// Sayı. $enAz sınırı dahildir; $sifirOlmaz verilirse 0 kabul edilmez.
function sayiAl($veri, $alan, $etiket, $enAz = 0, $sifirOlmaz = false, $varsayilan = null)
{
    $deger = $veri[$alan] ?? null;
    if ($deger === null || $deger === '') {
        if ($varsayilan !== null) {
            return $varsayilan;
        }
        hata(400, "$etiket boş bırakılamaz.");
    }
    if (!is_numeric($deger) || !is_finite((float)$deger)) {
        hata(400, "$etiket bir sayı olmalıdır.");
    }
    $deger = (float)$deger;
    if ($sifirOlmaz && $deger <= 0) {
        hata(400, "$etiket 0'dan büyük olmalıdır.");
    }
    if ($deger < $enAz) {
        hata(400, $enAz == 0 ? "$etiket negatif olamaz." : "$etiket en az $enAz olabilir.");
    }
    if ($deger > 1000000000) {
        hata(400, "$etiket çok büyük.");
    }
    return $deger;
}

function tamSayiAl($veri, $alan, $etiket, $enAz, $enCok, $varsayilan = null)
{
    $deger = $veri[$alan] ?? $varsayilan;
    if (filter_var($deger, FILTER_VALIDATE_INT) === false || $deger < $enAz || $deger > $enCok) {
        hata(400, "$etiket $enAz ile $enCok arasında tam sayı olmalıdır.");
    }
    return (int)$deger;
}

function secimAl($veri, $alan, $etiket, $liste, $varsayilan = null)
{
    $deger = $veri[$alan] ?? $varsayilan;
    if (!in_array($deger, $liste, true)) {
        hata(400, "$etiket için geçerli bir seçenek seçin.");
    }
    return $deger;
}

function tarihAl($veri, $alan, $etiket, $zorunlu = true)
{
    $deger = $veri[$alan] ?? '';
    if (($deger === '' || $deger === null) && !$zorunlu) {
        return null;
    }
    if (!is_string($deger) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $deger, $p) || !checkdate((int)$p[2], (int)$p[3], (int)$p[1])) {
        hata(400, "$etiket geçerli bir tarih olmalıdır.");
    }
    return $deger;
}

// ---------------- METİN VE SAYI ----------------

// Türkçe küçük harf: I -> ı, İ -> i
function kucukHarf($metin)
{
    return mb_strtolower(strtr($metin, ['I' => 'ı', 'İ' => 'i']), 'UTF-8');
}

// Metinde kelimelerden herhangi biri geçiyor mu?
function iceriyor($metin, $kelimeler)
{
    foreach ((array)$kelimeler as $k) {
        if ($k !== '' && mb_strpos($metin, $k) !== false) {
            return true;
        }
    }
    return false;
}

function para($tutar, $ondalik = 0)
{
    return number_format($tutar, $ondalik, '.', ',');
}

function tarihYaz(DateTimeInterface $t)
{
    return $t->format('j') . ' ' . AYLAR[(int)$t->format('n')] . ' ' . $t->format('Y');
}

function bugun()
{
    return new DateTimeImmutable('today');
}

// JSON gönderip JSON alır. Bağlantı kurulamazsa null döner.
function httpIstek($adres, $veri = null, $basliklar = [], $sure = 10)
{
    $c = curl_init($adres);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $sure, CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $basliklar)]);
    if ($veri !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($veri));
    }
    $cevap = curl_exec($c);
    curl_close($c);
    return is_string($cevap) ? json_decode($cevap, true) : null;
}
