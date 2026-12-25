<?php
// Gelir / gider kayıtları, düzenli ödemeler, aylık karşılaştırma ve bildirimler.

function islemleriGetir($uid, $g = [])
{
    $kosul = ['user_id' => $uid];
    if (in_array($g['trans_type'] ?? '', ['income', 'expense'], true)) {
        $kosul['type'] = $g['trans_type'];
    }
    if (is_string($g['category'] ?? null) && $g['category'] !== '') {
        $kosul['category'] = $g['category'];
    }
    $limit = tamSayiAl($g, 'limit', 'Limit', 1, 200, 50);
    $baslangic = tamSayiAl($g, 'offset', 'Başlangıç', 0, 1000000, 0);
    $liste = yeniUstte(kayitlar('transactions', $kosul));
    return array_map(fn($t) => islemCevabi(adlariEkle($t)), array_slice($liste, $baslangic, $limit));
}

function yeniUstte($islemler)
{
    usort($islemler, fn($a, $b) => strcmp($b['date'], $a['date']) ?: $b['id'] <=> $a['id']);
    return $islemler;
}

// İşlemde yalnızca hesap ve kart id'si saklanır; adları ilgili dosyadan bulunur
function adlariEkle($t)
{
    $t['account_name'] = $t['account_id'] ? bul('accounts', ['id' => $t['account_id']])['name'] ?? null : null;
    $t['card_name'] = $t['credit_card_id'] ? bul('credit_cards', ['id' => $t['credit_card_id']])['card_name'] ?? null : null;
    return $t;
}

function islemCevabi($t)
{
    unset($t['paid_statement'], $t['paid_current']); // İç hesap alanları dışarı verilmez
    return $t;
}

function islemBul($id, $uid)
{
    $t = bul('transactions', ['id' => $id, 'user_id' => $uid]);
    if (!$t) {
        hata(404, 'İşlem kaydı bulunamadı. Hiçbir değişiklik yapılmadı.');
    }
    return adlariEkle($t);
}

// İlk aktif nakit hesap; yoksa ilk hesap
function varsayilanHesap($uid)
{
    return bul('accounts', ['user_id' => $uid, 'is_active_cash' => 1]) ?? bul('accounts', ['user_id' => $uid]);
}

// Formu kontrol eder ve kaydedilecek satırı hazırlar (ekleme ve düzenleme ortak kullanır).
function islemKontrol($g, $uid)
{
    $t = [
        'date' => tarihAl($g, 'date', 'Tarih'),
        'type' => secimAl($g, 'type', 'İşlem türü', ['income', 'expense']),
        'category' => secimAl($g, 'category', 'Kategori', array_column(KATEGORILER, 'name')),
        'amount' => round(sayiAl($g, 'amount', 'Tutar', 0, true), 2),
        'description' => metinAl($g, 'description', 'Açıklama', 200),
        'payment_method' => secimAl($g, 'payment_method', 'Ödeme yöntemi', ['account', 'cash', 'credit_card'], 'cash'),
        'emotion_tag' => secimAl($g, 'emotion_tag', 'Harcama nedeni', DUYGULAR, 'essential'),
        'account_id' => null,
        'credit_card_id' => null,
    ];
    if ($t['amount'] <= 0) {
        hata(400, "Tutar 0'dan büyük olmalıdır.");
    }

    $kartId = $g['credit_card_id'] ?? null;
    if ($t['payment_method'] === 'credit_card') {
        // Kart seçilmediyse ilk kart kullanılır
        $kart = bul('credit_cards', ['user_id' => $uid] + ($kartId ? ['id' => (int)$kartId] : []));
        if (!$kart) {
            hata(400, $kartId ? 'Seçilen kredi kartı bulunamadı.' : 'Kayıtlı kredi kartınız yok. Önce bir kart ekleyin.');
        }
        $t['credit_card_id'] = $kart['id'];
        return $t;
    }

    // Hesap seçilmediyse ilk aktif nakit hesabı kullanılır
    $hesapId = $g['account_id'] ?? null;
    $hesap = $hesapId ? bul('accounts', ['id' => (int)$hesapId, 'user_id' => $uid]) : varsayilanHesap($uid);
    if ($hesapId && !$hesap) {
        hata(400, 'Seçilen banka hesabı bulunamadı.');
    }
    $t['account_id'] = $hesap['id'] ?? null;

    // Hesaptan kart borcu ödeme: gider + kart seçili + borç kategorisi
    if ($kartId && $t['type'] === 'expense' && $t['category'] === 'Kredi & Finans') {
        $t['credit_card_id'] = kartBul((int)$kartId, $uid)['id'];
    }
    return $t;
}

// Kaydın hesap bakiyesine ve kart borcuna etkisi. $yon = 1 uygular, -1 geri alır.
function etkiUygula($t, $yon)
{
    if ($t['account_id']) {
        // Tutar TL'dir; döviz hesabında hesabın kendi birimine çevrilir
        $isaret = ($t['type'] === 'income' ? 1 : -1) * $yon;
        $h = bul('accounts', ['id' => $t['account_id']]);
        guncelle('accounts', ['id' => $h['id']], ['balance' => round($h['balance'] + $isaret * $t['amount'] / $h['exchange_rate'], 4)]);
    }
    if (!$t['credit_card_id']) {
        return;
    }
    $k = bul('credit_cards', ['id' => $t['credit_card_id']]);
    if ($t['payment_method'] === 'credit_card') {
        // Kartla harcama dönem borcunu artırır, karta iade azaltır
        $isaret = ($t['type'] === 'expense' ? 1 : -1) * $yon;
        guncelle('credit_cards', ['id' => $k['id']], ['current_debt' => max(0.0, round($k['current_debt'] + $isaret * $t['amount'], 2))]);
        return;
    }
    // Borç ödemesi: önce ekstre, artanı dönem borcu. Ne kadarının nereye gittiği
    // kayıtta saklanır; kayıt silinirse borç aynen geri gelir.
    if ($yon === 1) {
        $t['paid_statement'] = min($t['amount'], $k['statement_debt']);
        $t['paid_current'] = min($t['amount'] - $t['paid_statement'], $k['current_debt']);
        guncelle('transactions', ['id' => $t['id']], ['paid_statement' => $t['paid_statement'], 'paid_current' => $t['paid_current']]);
    }
    guncelle('credit_cards', ['id' => $k['id']], [
        'statement_debt' => round($k['statement_debt'] - $yon * $t['paid_statement'], 2),
        'current_debt' => round($k['current_debt'] - $yon * $t['paid_current'], 2),
    ]);
}

function islemEkle($g, $uid)
{
    return toplu(function () use ($g, $uid) {
        $t = islemKontrol($g, $uid);
        $t['user_id'] = $uid;
        $t['is_nlp_generated'] = empty($g['is_nlp_generated']) ? 0 : 1;
        $t['raw_input'] = metinAl($g, 'raw_input', 'Metin', 1000, '');
        $id = ekle('transactions', $t);
        etkiUygula($t + ['id' => $id], 1);
        $yeni = islemBul($id, $uid);
        islemBildirimi($yeni);
        return islemCevabi($yeni);
    });
}

// Aynı id korunur: eski etki geri alınır, satır güncellenir, yeni etki uygulanır.
function islemGuncelle($id, $g, $uid)
{
    return toplu(function () use ($id, $g, $uid) {
        $eski = islemBul($id, $uid);
        // Borç ödemesi kaydında kart bağlantısı formda görünmez; düzenlemede korunur
        if ($eski['credit_card_id'] && $eski['payment_method'] !== 'credit_card' && empty($g['credit_card_id'])) {
            $g['credit_card_id'] = $eski['credit_card_id'];
        }
        $yeni = islemKontrol($g, $uid);
        etkiUygula($eski, -1);
        guncelle('transactions', ['id' => $id, 'user_id' => $uid], $yeni + ['paid_statement' => 0.0, 'paid_current' => 0.0]);
        etkiUygula($yeni + ['id' => $id], 1);
        return islemCevabi(islemBul($id, $uid));
    });
}

function islemSil($id, $uid)
{
    return toplu(function () use ($id, $uid) {
        etkiUygula(islemBul($id, $uid), -1);
        return kaydiSil('transactions', $id, $uid, 'İşlem kaydı bulunamadı');
    });
}

// ---------------- BİLDİRİMLER ----------------

function islemBildirimi($t)
{
    $tutar = para($t['amount'], 2);
    if ($t['type'] === 'income') {
        $b = ['💰 Para Girişi Sağlandı', "+$tutar TL tutarındaki gelir ({$t['description']}) hesabınıza eklendi.", 'income'];
    } elseif ($t['credit_card_id'] && $t['payment_method'] !== 'credit_card') {
        $b = ['💳 Kredi Kartı Borcu Kapandı', "-$tutar TL tutarındaki borç ödemeniz {$t['card_name']} kartınıza yansıtıldı.", 'debt_payment'];
    } else {
        $b = ['💸 Harcama Kaydedildi', "-$tutar TL ({$t['description']}) harcamanız kaydedildi.", 'expense'];
    }
    ekle('notifications', ['user_id' => $t['user_id'], 'title' => $b[0], 'message' => $b[1], 'type' => $b[2]]);
}

function bildirimleriGetir($uid, $yalnizOkunmamis)
{
    $liste = $yalnizOkunmamis
        ? kayitlar('notifications', ['user_id' => $uid, 'is_read' => 0])
        : array_slice(array_reverse(kayitlar('notifications', ['user_id' => $uid])), 0, 30);
    foreach ($liste as &$b) {
        $b['is_read'] = (bool)$b['is_read'];
    }
    unset($b);
    if ($yalnizOkunmamis && $liste) {
        toplu(function () use ($liste) {
            foreach ($liste as $b) {
                guncelle('notifications', ['id' => $b['id']], ['is_read' => 1]);
            }
        });
    }
    return $liste;
}

// ---------------- DÜZENLİ ÖDEMELER ----------------

function duzenliGetir($uid)
{
    $liste = kayitlar('recurring_items', ['user_id' => $uid, 'is_active' => 1]);
    usort($liste, fn($a, $b) => $a['day_of_month'] <=> $b['day_of_month']);
    return $liste;
}

function duzenliEkle($g, $uid)
{
    $id = ekle('recurring_items', [
        'user_id' => $uid,
        'title' => metinAl($g, 'title', 'Başlık', 60),
        'type' => secimAl($g, 'type', 'Tür', ['income', 'expense']),
        'category' => metinAl($g, 'category', 'Kategori', 50),
        'amount' => sayiAl($g, 'amount', 'Tutar', 0, true),
        'day_of_month' => tamSayiAl($g, 'day_of_month', 'Ayın günü', 1, 31),
        'notes' => metinAl($g, 'notes', 'Not', 500, ''),
    ]);
    return bul('recurring_items', ['id' => $id]);
}

// ---------------- AYLIK KARŞILAŞTIRMA ----------------

// Kategori => gider toplamı. $ay "2026-12" gibidir; boşsa bütün aylar.
function kategoriToplamlari($uid, $ay = '')
{
    $t = [];
    foreach (kayitlar('transactions', ['user_id' => $uid, 'type' => 'expense']) as $k) {
        if (substr($k['date'], 0, strlen($ay)) === $ay) {
            $t[$k['category']] = round(($t[$k['category']] ?? 0.0) + $k['amount'], 2);
        }
    }
    ksort($t);
    return $t;
}

function aylikKarsilastirma($uid)
{
    $buAy = date('Y-m');
    $gecenAy = date('Y-m', strtotime('first day of last month'));
    $bu = kategoriToplamlari($uid, $buAy);
    $gecen = kategoriToplamlari($uid, $gecenAy);
    $adlar = array_keys($bu + $gecen);
    sort($adlar);
    $kategoriler = [];
    foreach ($adlar as $ad) {
        $b = $bu[$ad] ?? 0;
        $g = $gecen[$ad] ?? 0;
        $kategoriler[] = ['category' => $ad, 'this_month' => round($b, 2), 'last_month' => round($g, 2),
            'percent_change' => $g > 0 ? round(($b - $g) / $g * 100, 1) : 0, 'diff' => round($b - $g, 2)];
    }
    return ['this_month' => $buAy, 'last_month' => $gecenAy, 'this_month_total' => round(array_sum($bu), 2),
            'last_month_total' => round(array_sum($gecen), 2), 'categories' => $kategoriler];
}
