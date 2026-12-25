<?php
// Arayüzden gelen bütün /api/... istekleri buraya düşer:
//   1) oturum açılır  2) adres aşağıdaki tabloda aranır  3) yetki kontrol edilir
//   4) ilgili fonksiyon çalışır  5) sonuç JSON olarak döner

foreach (['ayarlar', 'yardimci', 'veri', 'kimlik', 'hesaplar', 'kartlar', 'islemler', 'simulasyon', 'analiz',
          'metin_cozucu', 'koc', 'yonetim', 'cihaz'] as $modul) {
    require_once dirname(__DIR__) . "/uygulama/$modul.php";
}

// Uygulamanın htdocs altındaki yolu, ör. "/finans-kocun/"
define('KOK_YOL', rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'], 2)), '/') . '/');

// Yetki: 'acik' herkes, 'giris' giriş yapmış kullanıcı, 'yonetici' yalnızca admin.
// Fonksiyona sırayla: $g (gönderilen veri), $u (kullanıcı), $id (adresteki numara) verilir.
$adresler = [
    ['GET', 'health', 'acik', fn() => ['status' => 'ok', 'app' => 'Finans Koçun', 'version' => '2.0.0-php']],

    ['POST', 'auth/register', 'acik', fn($g) => kayitOl($g)],
    ['POST', 'auth/login', 'acik', fn($g) => girisYap($g)],
    ['POST', 'auth/demo', 'acik', fn() => misafirGirisi()],
    ['POST', 'auth/logout', 'acik', fn() => cikisYap()],
    ['GET', 'auth/me', 'giris', fn($g, $u) => $u],
    ['POST', 'auth/upgrade-plan', 'giris', fn($g, $u) => planDegistir($g, $u)],
    ['POST', 'auth/reset-data', 'giris', fn($g, $u) => verileriSifirla($u)],

    ['GET', 'banks', 'acik', fn() => BANKALAR],
    ['GET', 'accounts', 'giris', fn($g, $u) => hesaplariGetir($u['id'])],
    ['POST', 'accounts', 'giris', fn($g, $u) => hesapEkle($g, $u['id'])],
    ['GET', 'accounts/net-worth', 'giris', fn($g, $u) => netVarlik($u['id'])],
    ['PUT', 'accounts/ID/balance', 'giris', fn($g, $u, $id) => bakiyeGuncelle($id, $g, $u['id'])],
    ['DELETE', 'accounts/ID', 'giris', fn($g, $u, $id) => kaydiSil('accounts', $id, $u['id'], 'Hesap bulunamadı')],

    ['GET', 'credits/cards', 'giris', fn($g, $u) => kartlariGetir($u['id'])],
    ['POST', 'credits/cards', 'giris', fn($g, $u) => kartEkle($g, $u['id'])],
    ['GET', 'credits/cards/analytics', 'giris', fn($g, $u) => kartOzeti($u['id'])],
    ['PUT', 'credits/cards/ID/limits-and-debts', 'giris', fn($g, $u, $id) => kartGuncelle($id, $g, $u['id'])],
    // Toplam kart borcunu tek değerle günceller
    ['PUT', 'credits/cards/ID/debt', 'giris', fn($g, $u, $id) => kartGuncelle($id, ['statement_debt' => $g['new_debt'] ?? '', 'current_debt' => 0], $u['id'])],
    ['DELETE', 'credits/cards/ID', 'giris', fn($g, $u, $id) => kaydiSil('credit_cards', $id, $u['id'], 'Kredi kartı bulunamadı')],
    ['GET', 'credits/cards/ID/statements', 'giris', fn($g, $u, $id) => ekstreleriGetir($id, $u['id'])],
    ['POST', 'credits/cards/ID/statements', 'giris', fn($g, $u, $id) => ekstreEkle($id, $g, $u['id'])],
    ['DELETE', 'credits/statements/ID', 'giris', fn($g, $u, $id) => kaydiSil('credit_card_statements', $id, $u['id'], 'Ekstre kaydı bulunamadı')],
    ['GET', 'credits/loans', 'giris', fn($g, $u) => kredileriGetir($u['id'])],
    ['POST', 'credits/loans', 'giris', fn($g, $u) => krediEkle($g, $u['id'])],
    ['DELETE', 'credits/loans/ID', 'giris', fn($g, $u, $id) => kaydiSil('loans', $id, $u['id'], 'Kredi taksiti bulunamadı')],

    ['GET', 'transactions', 'giris', fn($g, $u) => islemleriGetir($u['id'], $g)],
    ['POST', 'transactions', 'giris', fn($g, $u) => islemEkle($g, $u['id'])],
    ['PUT', 'transactions/ID', 'giris', fn($g, $u, $id) => islemGuncelle($id, $g, $u['id'])],
    ['DELETE', 'transactions/ID', 'giris', fn($g, $u, $id) => islemSil($id, $u['id'])],
    ['GET', 'transactions/categories', 'acik', fn() => KATEGORILER],
    ['GET', 'transactions/recurring', 'giris', fn($g, $u) => duzenliGetir($u['id'])],
    ['POST', 'transactions/recurring', 'giris', fn($g, $u) => duzenliEkle($g, $u['id'])],
    ['DELETE', 'transactions/recurring/ID', 'giris', fn($g, $u, $id) => kaydiSil('recurring_items', $id, $u['id'], 'Düzenli işlem kuralı bulunamadı')],
    ['GET', 'transactions/monthly-comparison', 'giris', fn($g, $u) => aylikKarsilastirma($u['id'])],
    ['POST', 'transactions/nlp-parse', 'giris', fn($g, $u) => metniCozVeKaydet($g, $u['id'])],

    ['GET', 'budgets', 'giris', fn($g, $u) => butceleriGetir($u['id'])],
    ['POST', 'budgets', 'giris', fn($g, $u) => butceKaydet($g, $u['id'])],
    ['DELETE', 'budgets/ID', 'giris', fn($g, $u, $id) => kaydiSil('category_budgets', $id, $u['id'], 'Bütçe limiti bulunamadı.')],

    ['GET', 'simulation', 'giris', fn($g, $u) => simulasyonYap($u['id'], $g)],
    ['POST', 'analytics/what-if', 'giris', fn($g, $u) => senaryoYap($g, $u['id'])],
    ['GET', 'analytics/psychology', 'giris', fn($g, $u) => harcamaPsikolojisi($u['id'])],
    ['GET', 'analytics/personal-inflation', 'giris', fn($g, $u) => kisiselEnflasyon($u['id'])],
    ['GET', 'subscriptions/detected', 'giris', fn($g, $u) => abonelikleriBul($u['id'])],
    ['POST', 'ai/chat', 'giris', fn($g, $u) => kocaSor($g, $u['id'])],
    ['GET', 'ai/history', 'giris', fn($g, $u) => kocGecmisi($u['id'])],
    ['GET', 'ai/score', 'giris', fn($g, $u) => ['financial_health_score' => saglikPuani($u['id'])]],

    ['GET', 'notifications', 'giris', fn($g, $u) => bildirimleriGetir($u['id'], false)],
    ['GET', 'notifications/unread', 'giris', fn($g, $u) => bildirimleriGetir($u['id'], true)],
    ['POST', 'notifications/mark-read', 'giris', function ($g, $u) {
        guncelle('notifications', ['user_id' => $u['id'], 'is_read' => 0], ['is_read' => 1]);
        return ['success' => true, 'message' => 'Tüm bildirimler okundu olarak işaretlendi.'];
    }],
    ['POST', 'notifications/test', 'giris', function ($g, $u) {
        ekle('notifications', ['user_id' => $u['id'], 'title' => '🔔 Bildirim Testi', 'message' => 'Finans Koçun mobil bildirim sistemi başarıyla çalışıyor!']);
        return ['success' => true, 'message' => 'Test bildirimi oluşturuldu.'];
    }],

    ['GET', 'admin/overview', 'yonetici', fn() => yonetimOzeti()],
    ['GET', 'admin/users', 'yonetici', fn() => kullanicilariListele()],
    ['GET', 'admin/users/ID', 'yonetici', fn($g, $u, $id) => kullaniciDetayi($id)],
    ['DELETE', 'admin/users/ID', 'yonetici', fn($g, $u, $id) => kullaniciSil($id, $u)],

    ['GET', 'mobile/live-url', 'acik', fn() => ['url' => mobilAdres()]],
    ['GET', 'mobile/qr-code', 'acik', fn() => qrGoster()],
    ['GET', 'mobile/apple-profile', 'acik', fn() => iphoneProfili()],
    ['POST', 'desktop/create-shortcut', 'giris', fn() => kisayolOlustur()],
    ['GET', 'desktop/download-launcher', 'acik', fn() => baslaticiIndir()],
];

function cevapla($kod, $veri)
{
    http_response_code($kod);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    exit(json_encode($veri, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
}

try {
    ilkKurulum();
    oturumBaslat();
    $metod = $_SERVER['REQUEST_METHOD'];
    $yol = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
    $yol = $yol === KOK_YOL . 'FinansKocun.mobileconfig' ? 'mobile/apple-profile' : trim(substr($yol, strlen(KOK_YOL . 'api')), '/');

    // Gönderilen veri: adresteki parametreler + JSON gövde
    $veri = $_GET;
    $govde = file_get_contents('php://input');
    if ($govde !== '' && $govde !== false && !$_POST) {
        $json = json_decode($govde, true);
        if (!is_array($json)) {
            hata(400, 'Gönderilen veri geçerli bir JSON değil.');
        }
        $veri = $json + $veri;
    }
    $veri += $_POST;

    $yolVar = false;
    foreach ($adresler as list($m, $kalip, $yetki, $islem)) {
        if (!preg_match('#^' . str_replace('ID', '(\d+)', $kalip) . '$#D', $yol, $e)) {
            continue;
        }
        $yolVar = true;
        if ($m !== $metod) {
            continue;
        }
        $kullanici = $yetki === 'acik' ? null : ($yetki === 'yonetici' ? yoneticiZorunlu() : girisZorunlu());
        // Oturum dosyasının kilidi bırakılır; arayüz aynı anda birçok istek gönderir
        if (strpos($kalip, 'auth/') !== 0) {
            session_write_close();
        }
        cevapla(200, $islem($veri, $kullanici, isset($e[1]) ? (int)$e[1] : null));
    }
    hata($yolVar ? 405 : 404, $yolVar ? 'Bu adres için geçersiz istek türü.' : 'Adres bulunamadı.');
} catch (ApiHatasi $e) {
    cevapla($e->getCode(), ['detail' => $e->getMessage()]);
} catch (VeriHatasi $e) {
    error_log('Finans Koçun veri hatası: ' . $e->getMessage());
    cevapla(500, ['detail' => 'Veri dosyası okunamadı veya yazılamadı. Verileriniz değiştirilmedi.']);
} catch (Throwable $e) {
    error_log('Finans Koçun hatası: ' . $e);
    cevapla(500, ['detail' => 'Beklenmeyen bir hata oluştu.']);
}
