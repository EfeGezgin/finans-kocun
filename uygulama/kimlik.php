<?php
// Kayıt, giriş, çıkış ve oturum kontrolü. Giriş durumu yalnızca PHP session'da tutulur.

function oturumBaslat()
{
    $klasor = VERI_KLASORU . '/oturumlar';
    if (!is_dir($klasor)) {
        mkdir($klasor, 0700, true);
    }
    $sure = 30 * 24 * 3600; // 30 gün
    ini_set('session.gc_maxlifetime', (string)$sure);
    ini_set('session.use_strict_mode', '1');
    session_save_path($klasor);
    session_name('finanskocun');
    // httponly: çerezi JavaScript okuyamaz. samesite: başka siteden gelen istekle gönderilmez.
    session_set_cookie_params(['lifetime' => $sure, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

function kullaniciCevabi($u)
{
    $yonetici = (bool)$u['is_admin'];
    return ['id' => $u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'is_admin' => $yonetici,
            'plan' => $u['plan'] ?: ($yonetici ? 'vip' : 'free'), 'created_at' => $u['created_at']];
}

// Giriş yapan kullanıcı; giriş yoksa null
function aktifKullanici()
{
    $id = $_SESSION['kullanici_id'] ?? null;
    $u = $id ? bul('users', ['id' => $id]) : null;
    return $u ? kullaniciCevabi($u) : null;
}

function girisZorunlu()
{
    $u = aktifKullanici();
    if (!$u) {
        hata(401, 'Oturum süresi doldu veya yetkisiz erişim.');
    }
    return $u;
}

function yoneticiZorunlu()
{
    $u = girisZorunlu();
    if (!$u['is_admin']) {
        hata(403, 'Bu işlem için Sistem Yöneticisi (Admin) yetkisi gereklidir.');
    }
    return $u;
}

// Oturumu açar. "token" gerçek bir anahtar DEĞİLDİR: arayüze yalnızca "giriş yapıldı"
// bilgisini verir. Sunucu onu hiç okumaz, sadece session çerezine bakar.
function oturumAc($id)
{
    session_regenerate_id(true);
    $_SESSION['kullanici_id'] = $id;
    return ['token' => 'php-session', 'user' => aktifKullanici()];
}

function epostaAl($g)
{
    $e = is_string($g['email'] ?? null) ? mb_strtolower(trim($g['email'])) : '';
    if (!filter_var($e, FILTER_VALIDATE_EMAIL) || preg_match('/[<>"\'`\\\\]/', $e)) {
        hata(400, 'Geçerli bir e-posta adresi giriniz.');
    }
    return $e;
}

function sifreAl($g)
{
    $s = $g['password'] ?? '';
    if (!is_string($s) || $s === '') {
        hata(400, 'Şifre boş bırakılamaz.');
    }
    return $s;
}

function kullaniciOlustur($eposta, $sifre, $ad)
{
    if (bul('users', ['email' => $eposta])) {
        hata(400, 'Bu e-posta adresi zaten kayıtlı.');
    }
    $yonetici = $eposta === YONETICI_EPOSTA;
    return ekle('users', ['email' => $eposta, 'password_hash' => password_hash($sifre, PASSWORD_DEFAULT), 'full_name' => $ad,
        'is_admin' => $yonetici ? 1 : 0, 'plan' => $yonetici ? 'vip' : 'free']);
}

function kayitOl($g)
{
    $eposta = epostaAl($g);
    $sifre = sifreAl($g);
    if (mb_strlen($sifre) < 6) {
        hata(400, 'Şifre en az 6 karakter olmalıdır.');
    }
    $ad = metinAl($g, 'full_name', 'Ad Soyad', 60);
    return oturumAc(toplu(fn() => kullaniciOlustur($eposta, $sifre, $ad)));
}

// Önceki sürüm şifreleri SHA-256 ile saklıyordu. O değerler aktarılırken ayrıca password_hash'ten geçirildi;
// bu yüzden aktarılan hesapta önce girilen şifrenin SHA-256'sı alınır.
function girilenSifre($u, $sifre)
{
    return empty($u['eski_hash']) ? $sifre : hash('sha256', 'smartfin_salt_2026' . $sifre);
}

function girisYap($g)
{
    $eposta = epostaAl($g);
    $sifre = sifreAl($g);
    $u = bul('users', ['email' => $eposta]);
    if (!$u || !password_verify(girilenSifre($u, $sifre), $u['password_hash'])) {
        hata(400, 'E-posta veya şifre hatalı.');
    }
    if (!empty($u['eski_hash'])) { // İlk girişte hash yenilenir
        guncelle('users', ['id' => $u['id']], ['password_hash' => password_hash($sifre, PASSWORD_DEFAULT), 'eski_hash' => 0]);
    }
    return oturumAc($u['id']);
}

// "Misafir" girişi: her ziyaretçiye ayrı, örnek verili bir hesap açar
function misafirGirisi()
{
    $ek = bin2hex(random_bytes(4));
    return toplu(function () use ($ek) {
        $id = kullaniciOlustur("misafir_$ek@smartfinance.ai", bin2hex(random_bytes(16)), 'Misafir Test #' . strtoupper($ek));
        ekle('accounts', ['user_id' => $id, 'name' => 'Garanti Vadesiz TL', 'type' => 'bank_checking', 'balance' => 42500.0,
            'bank_name' => 'Garanti BBVA', 'bank_code' => 'garanti', 'color' => '#059669', 'icon' => 'landmark']);
        ekle('credit_cards', ['user_id' => $id, 'bank_name' => 'Yapı Kredi', 'bank_code' => 'yapikredi', 'card_name' => 'World Platinum', 'total_limit' => 50000.0,
            'current_debt' => 4800.0, 'statement_debt' => 7200.0, 'installment_debt' => 12000.0, 'cutoff_day' => 15, 'due_day' => 25, 'color' => '#2563eb']);
        return oturumAc($id);
    });
}

function cikisYap()
{
    $_SESSION = [];
    session_destroy();
    return ['success' => true, 'message' => 'Çıkış yapıldı'];
}

function planDegistir($g, $u)
{
    $plan = secimAl($g, 'plan', 'Paket', ['free', 'pro', 'vip']);
    guncelle('users', ['id' => $u['id']], ['plan' => $plan]);
    return aktifKullanici();
}

function verileriSifirla($u)
{
    toplu(function () use ($u) {
        foreach (['category_budgets', 'credit_card_statements', 'transactions', 'recurring_items', 'credit_cards', 'loans', 'accounts', 'ai_chat_history'] as $tablo) {
            sil($tablo, ['user_id' => $u['id']]);
        }
    });
    return ['success' => true, 'message' => 'Tüm rakamlar ve finansal veriler başarıyla sıfırlandı.'];
}
