<?php
// Kalıcı veri: veri/ klasöründeki JSON dosyaları. Her kayıt türünün kendi dosyası vardır, ör. veri/transactions.json:
//   { "son_id": 12, "kayitlar": [ { "id": 1, "user_id": 1, "amount": 620.0, ... }, ... ] }
// son_id verilen en büyük kimliktir; kayıt silinse bile aynı id bir daha kullanılmaz.
//
// Okuma: kayitlar(), bul()      Yazma: ekle(), guncelle(), sil() - hepsi toplu() içinde çalışır.

// Dosya => alanlar ve varsayılan değerleri (0.0 olanlar ondalıklı sayıdır)
const TABLOLAR = [
    'users' => ['email' => '', 'password_hash' => '', 'full_name' => '', 'is_admin' => 0, 'plan' => 'free', 'eski_hash' => 0, 'created_at' => null],
    'accounts' => ['user_id' => 0, 'name' => '', 'type' => '', 'currency' => 'TRY', 'balance' => 0.0, 'exchange_rate' => 1.0, 'is_active_cash' => 1,
        'bank_name' => null, 'bank_code' => null, 'account_number' => null, 'color' => null, 'icon' => null, 'updated_at' => null],
    'credit_cards' => ['user_id' => 0, 'bank_name' => '', 'bank_code' => null, 'card_name' => '', 'total_limit' => 0.0, 'current_debt' => 0.0,
        'statement_debt' => 0.0, 'installment_debt' => 0.0, 'cutoff_day' => 1, 'due_day' => 1, 'min_payment_rate' => 0.20, 'interest_rate' => 4.25,
        'color' => null, 'created_at' => null],
    'credit_card_statements' => ['credit_card_id' => 0, 'user_id' => 0, 'period' => '', 'statement_date' => null, 'due_date' => null, 'statement_amount' => 0.0,
        'min_payment_amount' => 0.0, 'paid_amount' => 0.0, 'remaining_debt' => 0.0, 'interest_rate' => 0.0, 'status' => null, 'notes' => null, 'created_at' => null],
    'loans' => ['user_id' => 0, 'bank_name' => '', 'bank_code' => null, 'loan_title' => '', 'total_amount' => 0.0, 'monthly_installment' => 0.0,
        'remaining_installments' => 0, 'total_installments' => 0, 'due_day' => 1, 'interest_rate' => 0.0, 'color' => null, 'created_at' => null],
    'recurring_items' => ['user_id' => 0, 'title' => '', 'type' => '', 'category' => '', 'amount' => 0.0, 'day_of_month' => 1, 'account_id' => null,
        'is_active' => 1, 'notes' => null],
    'transactions' => ['user_id' => 0, 'date' => '', 'type' => '', 'category' => '', 'amount' => 0.0, 'description' => '', 'payment_method' => 'cash',
        'account_id' => null, 'credit_card_id' => null, 'is_nlp_generated' => 0, 'raw_input' => null, 'emotion_tag' => 'essential',
        'paid_statement' => 0.0, 'paid_current' => 0.0, 'created_at' => null],
    'category_budgets' => ['user_id' => 0, 'category' => '', 'monthly_limit' => 0.0, 'created_at' => null],
    'ai_chat_history' => ['user_id' => 0, 'role' => '', 'message' => '', 'created_at' => null],
    'notifications' => ['user_id' => 0, 'title' => '', 'message' => '', 'type' => 'info', 'is_read' => 0, 'created_at' => null],
];

// Dosya okunamadığında veya yazılamadığında fırlatılır; api/index.php anlaşılır bir hata mesajına çevirir.
class VeriHatasi extends Exception
{
}

// Bu istekte okunan dosyalar, değişen dosyalar ve kilit
$DEPO = ['tablolar' => [], 'degisen' => [], 'kilit' => null];

// ---------------- DOSYA OKUMA / YAZMA ----------------

function dosyaYolu($tablo)
{
    return VERI_KLASORU . "/$tablo.json";
}

// Aynı anda gelen istekler birbirinin verisini ezmesin diye kilit kullanılır.
// LOCK_SH: birlikte okunabilir. LOCK_EX: yazan bitene kadar herkes bekler.
function kilitAl($tur)
{
    $k = @fopen(VERI_KLASORU . '/kilit.lock', 'c');
    if (!$k || !flock($k, $tur)) {
        throw new VeriHatasi('veri klasörü kilitlenemedi');
    }
    return $k;
}

// JSON dosyasını okur. Dosya yoksa veya bozuksa boş liste DÖNMEZ, hata verir; böylece mevcut verinin üzerine yazılmaz.
function jsonOku($tablo)
{
    $metin = @file_get_contents(dosyaYolu($tablo));
    $veri = $metin === false ? null : json_decode($metin, true);
    if (!is_array($veri) || !is_int($veri['son_id'] ?? null) || !is_array($veri['kayitlar'] ?? null)) {
        throw new VeriHatasi("$tablo.json okunamadı veya bozuk");
    }
    return $veri;
}

// Önce geçici dosyaya yazar, sonra adını değiştirir: yarım kalan yazma asıl dosyayı bozmaz.
function dosyaYaz($tablo, $metin)
{
    $gecici = dosyaYolu($tablo) . '.tmp';
    if (@file_put_contents($gecici, $metin) !== strlen($metin)) {
        throw new VeriHatasi("$tablo.json yazılamadı");
    }
    for ($i = 0; !@rename($gecici, dosyaYolu($tablo)); $i++) {
        if ($i === 20) { // Windows'ta virüs tarayıcısı dosyayı kısa süre tutabilir
            throw new VeriHatasi("$tablo.json yazılamadı");
        }
        usleep(50000);
    }
}

function jsonMetni($veri)
{
    return json_encode($veri, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_PRESERVE_ZERO_FRACTION | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
}

// Dosyanın içeriği (istek boyunca bellekte tutulur)
function &tablo($tablo)
{
    global $DEPO;
    if (!isset($DEPO['tablolar'][$tablo])) {
        $kilit = $DEPO['kilit'] ? null : kilitAl(LOCK_SH);
        $DEPO['tablolar'][$tablo] = jsonOku($tablo);
        if ($kilit) {
            fclose($kilit); // Kilit de bırakılır
        }
    }
    return $DEPO['tablolar'][$tablo];
}

// İçindeki bütün yazmaları tek işlem yapar: biri hata verirse hiçbiri kaydedilmez.
// Değişiklikler önce bellekte yapılır, en sonda dosyalara yazılır.
function toplu($islem)
{
    global $DEPO;
    if ($DEPO['kilit']) {
        return $islem(); // Zaten bir toplu işlemin içindeyiz
    }
    $DEPO['kilit'] = kilitAl(LOCK_EX);
    $DEPO['tablolar'] = $DEPO['degisen'] = []; // Kilit alındıktan sonra dosyalar yeniden okunur
    $eski = [];
    try {
        $sonuc = $islem();
        $metinler = [];
        foreach (array_keys($DEPO['degisen']) as $t) {
            $metinler[$t] = jsonMetni($DEPO['tablolar'][$t]);
        }
        foreach ($metinler as $t => $metin) {
            $onceki = is_file(dosyaYolu($t)) ? file_get_contents(dosyaYolu($t)) : null;
            dosyaYaz($t, $metin);
            $eski[$t] = $onceki;
        }
        return $sonuc;
    } catch (Throwable $e) {
        foreach ($eski as $t => $metin) { // Yazılmış dosyaları eski haline getir
            $metin === null ? @unlink(dosyaYolu($t)) : dosyaYaz($t, $metin);
        }
        $DEPO['tablolar'] = [];
        throw $e;
    } finally {
        fclose($DEPO['kilit']);
        $DEPO['kilit'] = null;
        $DEPO['degisen'] = [];
    }
}

// ---------------- KAYIT İŞLEMLERİ ----------------

function uyuyorMu($kayit, $kosul)
{
    foreach ($kosul as $alan => $deger) {
        if ($kayit[$alan] !== $deger) {
            return false;
        }
    }
    return true;
}

// Koşula uyan kayıtlar, ör. kayitlar('accounts', ['user_id' => 1])
function kayitlar($tablo, $kosul = [])
{
    return array_values(array_filter(tablo($tablo)['kayitlar'], fn($k) => uyuyorMu($k, $kosul)));
}

// Koşula uyan ilk kayıt; bulunamazsa null
function bul($tablo, $kosul)
{
    return kayitlar($tablo, $kosul)[0] ?? null;
}

// Yeni kayıt ekler ve id'sini döner. Verilmeyen alanlara TABLOLAR'daki varsayılan değer yazılır.
function ekle($tablo, $satir)
{
    return toplu(function () use ($tablo, $satir) {
        global $DEPO;
        $t = &tablo($tablo);
        $kayit = ['id' => ++$t['son_id']];
        foreach (TABLOLAR[$tablo] as $alan => $varsayilan) {
            $deger = $satir[$alan] ?? $varsayilan;
            $kayit[$alan] = is_float($varsayilan) ? (float)$deger : $deger;
        }
        if (array_key_exists('created_at', $kayit)) {
            $kayit['created_at'] = date('Y-m-d H:i:s');
        }
        $t['kayitlar'][] = $kayit;
        $DEPO['degisen'][$tablo] = true;
        return $kayit['id'];
    });
}

// Koşula uyan kayıtların verilen alanlarını değiştirir, kaç kayıt değiştiğini döner.
function guncelle($tablo, $kosul, $yeni)
{
    return toplu(function () use ($tablo, $kosul, $yeni) {
        global $DEPO;
        $t = &tablo($tablo);
        $adet = 0;
        foreach ($t['kayitlar'] as &$k) {
            if (uyuyorMu($k, $kosul)) {
                $k = array_merge($k, $yeni);
                $adet++;
            }
        }
        unset($k);
        if ($adet) {
            $DEPO['degisen'][$tablo] = true;
        }
        return $adet;
    });
}

// Koşula uyan kayıtları siler, kaç kayıt silindiğini döner. Diğer kayıtlar ve id'leri değişmez.
function sil($tablo, $kosul)
{
    return toplu(function () use ($tablo, $kosul) {
        global $DEPO;
        $t = &tablo($tablo);
        $onceki = count($t['kayitlar']);
        $t['kayitlar'] = array_values(array_filter($t['kayitlar'], fn($k) => !uyuyorMu($k, $kosul)));
        $adet = $onceki - count($t['kayitlar']);
        if ($adet) {
            $DEPO['degisen'][$tablo] = true;
        }
        return $adet;
    });
}

// Kullanıcıya ait kaydı siler; kayıt yoksa veya başkasınınsa 404 döner.
function kaydiSil($tablo, $id, $kullaniciId, $mesaj)
{
    return toplu(function () use ($tablo, $id, $kullaniciId, $mesaj) {
        if (sil($tablo, ['id' => $id, 'user_id' => $kullaniciId]) === 0) {
            hata(404, $mesaj);
        }
        // Silinen hesaba veya karta bağlı işlemler kalır, yalnızca bağlantıları kaldırılır
        if ($tablo === 'accounts') {
            guncelle('transactions', ['account_id' => $id], ['account_id' => null]);
        } elseif ($tablo === 'credit_cards') {
            guncelle('transactions', ['credit_card_id' => $id], ['credit_card_id' => null]);
            sil('credit_card_statements', ['credit_card_id' => $id]);
        }
        return ['success' => true, 'deleted_id' => $id];
    });
}

// ---------------- İLK KURULUM ----------------

function veriVarMi()
{
    foreach (array_keys(TABLOLAR) as $t) {
        if (is_file(dosyaYolu($t))) {
            return true;
        }
    }
    return false;
}

// Önceki sürümden aktarılan kayıtları ekler: { "users": [ ... ], "accounts": [ ... ] }. id'leri 1000'den başlar,
// böylece deneme hesabının kayıtlarıyla çakışmaz.
function aktar($dosya)
{
    global $DEPO;
    $gelen = json_decode((string)@file_get_contents($dosya), true);
    if (!is_array($gelen)) {
        throw new VeriHatasi('aktarım dosyası okunamadı');
    }
    foreach (TABLOLAR as $ad => $alanlar) {
        $t = &tablo($ad);
        foreach ($gelen[$ad] ?? [] as $kayit) {
            $t['kayitlar'][] = ['id' => $kayit['id']] + array_replace($alanlar, array_intersect_key($kayit, $alanlar));
            $t['son_id'] = max($t['son_id'], $kayit['id']);
        }
        $DEPO['degisen'][$ad] = true;
        unset($t);
    }
}

// Hiç veri dosyası yoksa (yalnızca ilk açılışta) dosyaları ve deneme hesabını oluşturur.
function ilkKurulum()
{
    if (veriVarMi()) {
        return;
    }
    toplu(function () {
        global $DEPO;
        if (veriVarMi()) {
            return; // Kilidi beklerken başka bir istek kurmuş
        }
        foreach (array_keys(TABLOLAR) as $t) {
            $DEPO['tablolar'][$t] = ['son_id' => 0, 'kayitlar' => []];
            $DEPO['degisen'][$t] = true;
        }
        require_once __DIR__ . '/ornek_veri.php';
        denemeHesabiKur();
        if (AKTARIM_DOSYASI !== '') {
            aktar(AKTARIM_DOSYASI);
        }
    });
}
