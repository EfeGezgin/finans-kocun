<?php
// XAMPP kurulumunun uygulama için uygun olup olmadığını gösterir. Gizli bilgi göstermez.
header('Content-Type: text/plain; charset=utf-8');
echo 'PHP sürümü: ' . PHP_VERSION . "\n";
foreach (['json', 'mbstring', 'curl', 'openssl', 'gd', 'fileinfo'] as $eklenti) {
    echo str_pad($eklenti, 12) . (extension_loaded($eklenti) ? 'var' : 'YOK') . "\n";
}
echo str_pad('veri/ yazma', 12) . (is_writable(__DIR__ . '/veri') ? 'var' : 'YOK') . "\n";
if (function_exists('apache_get_modules')) {
    echo str_pad('mod_rewrite', 12) . (in_array('mod_rewrite', apache_get_modules(), true) ? 'var' : 'YOK') . "\n";
}
