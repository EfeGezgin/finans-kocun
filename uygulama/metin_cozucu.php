<?php
// "Kahveye 120 lira verdim" gibi cümlelerden gelir / gider bilgisi çıkarır.
// Harici servis kullanmaz: kelime listeleri ve kısa regex kurallarıyla çalışır.

const KATEGORI_KELIMELERI = [
    'Market & Gıda' => ['market', 'markette', 'migros', 'bim', 'a101', 'şok', 'carrefour', 'bakkal', 'manav', 'kasap', 'şarküteri', 'pazar', 'gıda', 'ekmek', 'kahvaltılık', 'süt', 'su'],
    'Yeme & İçme' => ['restoran', 'yemek', 'lokanta', 'burger', 'pizza', 'kebap', 'döner', 'köfte', 'kafe', 'kahve', 'starbucks', 'espresso', 'latte', 'tatlı', 'akşam yemeği', 'öğle yemeği', 'kahvaltı'],
    'Ulaşım & Yakıt' => ['benzin', 'mazot', 'yakıt', 'akaryakıt', 'opet', 'shell', 'bp', 'petrol', 'taksi', 'uber', 'martı', 'binbin', 'otobüs', 'metro', 'marmaray', 'otopark', 'hgs', 'ogs', 'bilet'],
    'Faturalar & Abonelikler' => ['fatura', 'elektrik', 'doğalgaz', 'su faturası', 'internet', 'turkcell', 'vodafone', 'türk telekom', 'superonline', 'netflix', 'spotify', 'youtube', 'icloud', 'aidat', 'abonelik'],
    'Kira & Konut' => ['kira', 'kirası', 'ev kirası', 'ev sahibi', 'tadilat', 'tesisat', 'boya', 'mobilya'],
    'Kredi & Finans' => ['kredi', 'taksit', 'kart borcu', 'ekstre', 'avans', 'komisyon', 'faiz'],
    'Sağlık & Bakım' => ['eczane', 'ilaç', 'hastane', 'doktor', 'muayene', 'dişçi', 'diş', 'sağlık', 'kuaför', 'berber', 'kozmetik', 'gratis', 'watsons'],
    'Giyim & Alışveriş' => ['giyim', 'kıyafet', 'ayakkabı', 'pantolon', 'gömlek', 'mont', 'zara', 'mango', 'lcw', 'koton', 'boyner', 'trendyol', 'hepsiburada', 'amazon', 'alışveriş'],
    'Eğlence & Sosyal' => ['sinema', 'tiyatro', 'konser', 'biletix', 'pub', 'bar', 'bira', 'alkol', 'oyun', 'steam', 'playstation', 'tatil', 'otel'],
    'Teknoloji & Elektronik' => ['telefon', 'bilgisayar', 'laptop', 'tablet', 'apple', 'vatan', 'teknosa', 'mediamarkt', 'kulaklık', 'şarj', 'monitor'],
];

const BORC_ODEME_IFADELERI = ['borcunu kapattım', 'borcumu kapattım', 'borcu kapattım', 'borç kapattım', 'borçlarımı kapattım', 'borcunu ödedim', 'borcumu ödedim', 'borcu ödedim', 'borç ödedim', 'borçlarımı ödedim', 'kartı kapattım', 'kartımı kapattım', 'kart borcu', 'kart borcum', 'kredi kartı borcu', 'ekstre borcunu ödedim', 'ekstre borcumu ödedim', 'ekstremi ödedim', 'ekstremi kapattım', 'ekstre borcunu kapattım', 'ekstre borcumu kapattım', 'ekstreyi ödedim', 'ekstreyi kapattım', 'kredi kartı borcunu', 'kredi kartı borcumu', 'kart borcumu', 'kart borcunu'];
const GELIR_KELIMELERI = ['gelir', 'gelirim', 'gelir sağladım', 'gelir elde', 'ek gelir', 'net gelir', 'maaş', 'maas', 'maaşım', 'hakediş', 'kazandım', 'kazandık', 'kazanç', 'para kazandım', 'para kazandık', 'para geldi', 'havale geldi', 'eft geldi', 'iade geldi', 'para girişi', 'hesabıma geçti', 'hesabıma yattı', 'hesaba yattı', 'bakiye yüklendi', 'tahsil', 'tahsilat', 'tahsil ettim', 'satış', 'sattım', 'satışı', 'satış yaptım', 'prim', 'ikramiye', 'avans', 'burs', 'harçlık', 'temettü'];
const GELIR_IFADELERI = ['ödeme aldım', 'ödememi aldım', 'paramı aldım', 'ücret aldım', 'ücretimi aldım', 'alacağımı aldım', 'avans aldım', 'harçlık aldım', 'burs aldım', 'prim aldım', 'ikramiye aldım'];
const GIDER_KELIMELERI = ['harcadım', 'harcadık', 'harcama', 'verdim', 'ödedim', 'ödeme yaptım', 'ödedik', 'masraf', 'gider', 'faturası', 'aidat', 'taksit'];

// "5.000", "1.250,50" ve "1250.50" yazımlarını sayıya çevirir
function turkceSayi($s)
{
    $nokta = strrpos($s, '.');
    $virgul = strrpos($s, ',');
    if ($nokta !== false && $virgul !== false) {
        $s = $virgul > $nokta ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
    } elseif ($nokta !== false || $virgul !== false) {
        $ayrac = $nokta !== false ? '.' : ',';
        $p = explode($ayrac, $s);
        $s = (count($p) > 2 || strlen($p[1]) === 3) ? implode('', $p) : implode('.', $p); // binlik mi, kuruş mu?
    }
    return is_numeric($s) ? (float)$s : 0.0;
}

function tutarBul($metin)
{
    $sayi = '(\d+(?:[.,]\d+)*)';
    if (preg_match("/$sayi\s*bin(?!\pL)(?:\s*(\d{1,3})(?!\d))?/u", $metin, $m)) { // 85 bin, 3 bin 500
        return turkceSayi($m[1]) * 1000 + (float)($m[2] ?? 0);
    }
    if (preg_match("/$sayi\s*milyon/u", $metin, $m)) {
        return turkceSayi($m[1]) * 1000000;
    }
    if (preg_match("/$sayi\s*(?:tl|lira|₺)/u", $metin, $m)) {
        return turkceSayi($m[1]);
    }
    return preg_match_all("/$sayi/u", $metin, $m) ? turkceSayi(end($m[1])) : 0.0; // Birim yoksa son sayı
}

// Kelime listesindekilerden kaçı metinde bir kelimenin BAŞINDA geçiyor?
function kelimeSay($metin, $kelimeler)
{
    $adet = 0;
    foreach ($kelimeler as $k) {
        // Kısa kelimeler ("su", "bp", "bar") yalnızca tek başına sayılır; "bardak" bar değildir
        $son = mb_strlen($k) <= 3 ? '(?!\pL)' : '';
        $adet += preg_match('/(?<!\pL)' . preg_quote($k, '/') . "$son/u", $metin);
    }
    return $adet;
}

// $uid verilirse kullanıcının kendi hesap ve kartlarından uygun olanı da önerir.
function metniCoz($cumle, $uid = null)
{
    $m = kucukHarf(trim($cumle));
    $tutar = tutarBul($m);

    $gun = iceriyor($m, ['önceki gün', 'evvelsi gün']) ? -2 : (preg_match('/(?<!\pL)dün(kü)?(?!\pL)/u', $m) ? -1 : (kelimeSay($m, ['yarın']) ? 1 : 0));
    $odendi = iceriyor($m, ['ödedim', 'kapattım', 'yatırdım']);
    $borcOdeme = iceriyor($m, BORC_ODEME_IFADELERI) || ($odendi && (iceriyor($m, 'borç') || kelimeSay($m, ['kart', 'kartı', 'kartımı', 'kredi'])));

    $gelirKelime = iceriyor($m, GELIR_KELIMELERI);
    $giderKelime = iceriyor($m, GIDER_KELIMELERI);
    $gelirMi = !$borcOdeme && (iceriyor($m, GELIR_IFADELERI) || ($gelirKelime && !$giderKelime)
        || ($gelirKelime && iceriyor($m, ['gelir', 'maaş', 'kazandım', 'sattım', 'tahsil', 'burs', 'prim', 'ikramiye'])));

    // Kategori ve kısa açıklama
    if ($borcOdeme) {
        $kategori = 'Kredi & Finans';
        $aciklama = 'Kredi Kartı Borç Ödemesi';
    } elseif ($gelirMi) {
        $kategori = 'Maaş & Gelir';
        $aciklama = ilkEslesen($m, ['Maaş Geliri' => ['maaş'], 'Prim / İkramiye Geliri' => ['prim', 'ikramiye', 'avans'], 'Freelance Proje Geliri' => ['freelance', 'proje'],
            'Satış Geliri' => ['satış', 'sattım'], 'Burs Geliri' => ['burs'], 'Harçlık' => ['harçlık'], 'Para İadesi' => ['iade'], 'Kira Geliri' => ['kira']]) ?: 'Gelir Girişi';
    } else {
        $kategori = 'Diğer';
        $enCok = 0;
        foreach (KATEGORI_KELIMELERI as $ad => $kelimeler) {
            $adet = kelimeSay($m, $kelimeler);
            if ($adet > $enCok) {
                $enCok = $adet;
                $kategori = $ad;
            }
        }
        $aciklama = ilkEslesen($m, ['Kahve' => ['kahve', 'starbucks', 'latte'], 'Market alışverişi' => ['market', 'migros', 'a101', 'bim'], 'Benzin' => ['benzin', 'yakıt', 'mazot'],
            'Yemek' => ['restoran', 'yemek', 'kebap', 'döner', 'burger', 'pizza'], 'Kira' => ['kira', 'kirası', 'kirayı'], 'Fatura' => ['fatura', 'elektrik', 'doğalgaz'],
            'Eczane / İlaç' => ['eczane', 'ilaç'], 'Taksi' => ['taksi', 'taksiye', 'uber']]) ?: kisaAciklama($m, $kategori);
    }

    $s = ['yontem' => 'cash', 'hesap' => null, 'kart' => null];
    $kartAdi = '';
    if ($uid) {
        $kartlar = kayitlar('credit_cards', ['user_id' => $uid]);
        $hesap = varsayilanHesap($uid);
        $s['hesap'] = $hesap['id'] ?? null;
        $s['yontem'] = $s['hesap'] ? 'account' : 'cash';

        $kart = null; // Cümlede adı geçen kart
        foreach ($kartlar as $k) {
            if (iceriyor($m, [kucukHarf($k['bank_name']), kucukHarf($k['card_name'])])) {
                $kart = $k;
                break;
            }
        }
        if ($borcOdeme) {
            if (!$kart && $kartlar) { // Ad geçmiyorsa ekstre borcu en yüksek kart
                usort($kartlar, function ($a, $b) { return [$b['statement_debt'], $b['current_debt']] <=> [$a['statement_debt'], $a['current_debt']]; });
                $kart = $kartlar[0];
            }
            if ($kart) {
                $kartAdi = $kart['bank_name'] . ' ' . $kart['card_name'];
                $aciklama = "$kartAdi Borç Ödemesi";
                $s['kart'] = $kart['id'];
                if ($tutar <= 0) { // "Kart borcumu kapattım" → tutar kartın borcudur
                    $tutar = $kart['statement_debt'] > 0 ? $kart['statement_debt'] : $kart['current_debt'];
                }
            }
        } elseif (!$gelirMi && ($kart || preg_match('/(?<!\pL)kart(ı|ım|la|ımla|ıyla|ından|ımdan)?(?!\pL)/u', $m))) {
            $s['yontem'] = 'credit_card';
            $s['kart'] = $kart['id'] ?? $kartlar[0]['id'] ?? null;
        }
    }

    return [
        'success' => $tutar > 0,
        'amount' => round($tutar, 2),
        'currency' => 'TRY',
        'category' => $kategori,
        'type' => $gelirMi ? 'income' : 'expense',
        'date' => bugun()->modify("$gun days")->format('Y-m-d'),
        'description' => $aciklama,
        'payment_method' => $s['yontem'],
        'suggested_account_id' => $s['hesap'],
        'suggested_credit_card_id' => $s['kart'],
        'confidence' => $tutar > 0 ? 0.98 : 0.40,
        'saved_transaction_id' => null,
        'explanation' => $borcOdeme
            ? ($kartAdi ?: 'Kredi kartı') . ' için ' . para($tutar, 2) . ' ₺ borç kapatma ödemesi tespit edildi.'
            : "Metinden '" . para($tutar, 2) . " ₺' tutar ve '$kategori' kategorisi tespit edildi.",
    ];
}

function ilkEslesen($metin, $liste)
{
    foreach ($liste as $sonuc => $kelimeler) {
        if (kelimeSay($metin, $kelimeler)) {
            return $sonuc;
        }
    }
    return null;
}

// Tutar ve "verdim, aldım" gibi kelimeler çıkarılınca kalan metin
function kisaAciklama($metin, $kategori)
{
    $kalan = preg_replace('/\d+(?:[.,]\d+)*/u', '', $metin);
    $kalan = array_diff(preg_split('/\s+/u', $kalan, -1, PREG_SPLIT_NO_EMPTY), ['tl', 'lira', '₺', 'bin', 'harcadım', 'verdim', 'ödedim', 'aldım', 'aldık', 'yattı', 'gitti', 'bugün', 'dün']);
    $a = guvenliMetin(implode(' ', $kalan));
    if ($a === '') {
        return "$kategori Harcaması";
    }
    $ilk = mb_substr($a, 0, 1);
    $a = ($ilk === 'i' ? 'İ' : mb_strtoupper($ilk)) . mb_substr($a, 1);
    return mb_strlen($a) > 30 ? mb_substr($a, 0, 27) . '...' : $a;
}

function metniCozVeKaydet($g, $uid)
{
    $metin = metinAl($g, 'text', 'Metin', 300);
    $s = metniCoz($metin, $uid);
    if (!empty($g['auto_save']) && $s['success'] && $uid) {
        $s['saved_transaction_id'] = cozulenKaydet($s, $metin, $uid)['id'];
    }
    return $s;
}

// Çözülen cümleyi işlem olarak kaydeder
function cozulenKaydet($s, $ham, $uid)
{
    return islemEkle(['date' => $s['date'], 'type' => $s['type'], 'category' => $s['category'], 'amount' => $s['amount'], 'description' => $s['description'],
        'payment_method' => $s['payment_method'], 'account_id' => $s['suggested_account_id'] ?? null, 'credit_card_id' => $s['suggested_credit_card_id'] ?? null,
        'is_nlp_generated' => 1, 'raw_input' => $ham], $uid);
}
