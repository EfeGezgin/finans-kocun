<?php
// Telefona ve masaüstüne kurulum: yerel ağ adresi, QR kod, iPhone profili, Windows kısayolu.

// Telefonun aynı Wi-Fi üzerinden açabileceği adres
function mobilAdres()
{
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host, $m)) {
        $ip = gethostbyname(gethostname());
        if (filter_var($ip, FILTER_VALIDATE_IP) && strpos($ip, '127.') !== 0) {
            $host = $ip . ($m[2] ?? '');
        }
    }
    return (empty($_SERVER['HTTPS']) ? 'http' : 'https') . "://$host" . KOK_YOL;
}

function tamAdres()
{
    return (empty($_SERVER['HTTPS']) ? 'http' : 'https') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . KOK_YOL;
}

function qrGoster()
{
    require_once __DIR__ . '/qr.php';
    $metin = is_string($_GET['text'] ?? null) ? $_GET['text'] : mobilAdres();
    $svg = qrSvg($metin);
    if ($svg === null) {
        hata(400, 'Adres QR kod için çok uzun.');
    }
    header('Content-Type: image/svg+xml');
    exit($svg);
}

function iphoneProfili()
{
    $simge = base64_encode(file_get_contents(dirname(__DIR__) . '/static/icon-512.png'));
    $adres = htmlspecialchars(mobilAdres(), ENT_XML1);
    header('Content-Type: application/x-apple-aspen-config');
    header('Content-Disposition: attachment; filename="Finans_Kocun.mobileconfig"');
    exit('<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE plist PUBLIC "-//Apple//DTD PLIST 1.0//EN" "http://www.apple.com/DTDs/PropertyList-1.0.dtd">
<plist version="1.0"><dict>
<key>PayloadContent</key><array><dict>
<key>FullScreen</key><true/><key>Icon</key><data>' . $simge . '</data><key>IsRemovable</key><true/><key>Label</key><string>Finans Koçun</string>
<key>PayloadDescription</key><string>Finans Koçun Akıllı Finans Asistanı</string><key>PayloadDisplayName</key><string>Finans Koçun</string>
<key>PayloadIdentifier</key><string>com.finanskocun.webclip</string><key>PayloadType</key><string>com.apple.webClip.managed</string>
<key>PayloadUUID</key><string>8A7B6C5D-4E3F-2A1B-0C9D-8E7F6A5B4C3D</string><key>PayloadVersion</key><integer>1</integer>
<key>Precomposed</key><true/><key>URL</key><string>' . $adres . '</string></dict></array>
<key>PayloadDisplayName</key><string>Finans Koçun Uygulaması</string><key>PayloadIdentifier</key><string>com.finanskocun.profile</string>
<key>PayloadOrganization</key><string>Finans Koçun</string><key>PayloadRemovalDisallowed</key><false/><key>PayloadType</key><string>Configuration</string>
<key>PayloadUUID</key><string>1A2B3C4D-5E6F-7A8B-9C0D-1E2F3A4B5C6D</string><key>PayloadVersion</key><integer>1</integer>
</dict></plist>');
}

// Masaüstüne internet kısayolu yazar. Yalnızca sunucunun çalıştığı bilgisayardan istenebilir.
function kisayolOlustur()
{
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
        return ['success' => false, 'message' => 'Kısayol yalnızca uygulamanın kurulu olduğu bilgisayarda oluşturulabilir.'];
    }
    $ev = getenv('USERPROFILE') ?: '';
    foreach (["$ev/OneDrive/Masaüstü", "$ev/OneDrive/Desktop", "$ev/Desktop"] as $klasor) {
        if ($ev !== '' && is_dir($klasor)) {
            $simge = str_replace('/', '\\', dirname(__DIR__) . '/static/favicon.ico');
            $yazildi = @file_put_contents("$klasor/Finans Kocun.url", "[InternetShortcut]\r\nURL=" . tamAdres() . "\r\nIconFile=$simge\r\nIconIndex=0\r\n");
            return $yazildi ? ['success' => true, 'message' => 'Finans Koçun masaüstü kısayolu başarıyla oluşturuldu!'] : ['success' => false, 'message' => 'Masaüstüne yazılamadı.'];
        }
    }
    return ['success' => false, 'message' => 'Masaüstü klasörü bulunamadı.'];
}

function baslaticiIndir()
{
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="Finans_Kocun_Baslat.bat"');
    exit("@echo off\r\nif exist C:\\xampp\\apache_start.bat start \"\" /min C:\\xampp\\apache_start.bat\r\ntimeout /t 3 >nul\r\nstart \"\" \"" . tamAdres() . "\"\r\n");
}
