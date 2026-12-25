<?php
// Kategori bütçeleri, abonelik avcısı, harcama psikolojisi ve kişisel enflasyon.

// ---------------- KATEGORİ BÜTÇELERİ ----------------

function butceleriGetir($uid)
{
    $harcanan = kategoriToplamlari($uid, date('Y-m'));
    $liste = kayitlar('category_budgets', ['user_id' => $uid]);
    usort($liste, fn($a, $b) => $b['monthly_limit'] <=> $a['monthly_limit']);
    foreach ($liste as &$b) {
        $h = $harcanan[$b['category']] ?? 0;
        // Aşağı yuvarlanır: limit gerçekten dolmadan %100 görünmez
        $yuzde = floor(round($h / $b['monthly_limit'] * 1000, 6)) / 10;
        $b += ['current_spent' => $h, 'percentage_spent' => $yuzde, 'remaining_budget' => round(max(0, $b['monthly_limit'] - $h), 2),
               'status' => $yuzde >= 100 ? 'exceeded' : ($yuzde >= 80 ? 'warning' : 'safe'), 'color' => '#10b981'];
    }
    return $liste;
}

// Aynı kategori için ikinci kez kaydedilirse limit güncellenir, kopya oluşmaz
function butceKaydet($g, $uid)
{
    $kategori = secimAl($g, 'category', 'Kategori', array_column(KATEGORILER, 'name'));
    $limit = sayiAl($g, 'monthly_limit', 'Bütçe limiti', 0, true);
    toplu(function () use ($uid, $kategori, $limit) {
        $anahtar = ['user_id' => $uid, 'category' => $kategori];
        if (bul('category_budgets', $anahtar)) {
            guncelle('category_budgets', $anahtar, ['monthly_limit' => $limit]);
        } else {
            ekle('category_budgets', $anahtar + ['monthly_limit' => $limit]);
        }
    });
    foreach (butceleriGetir($uid) as $b) {
        if ($b['category'] === $kategori) {
            return $b;
        }
    }
}

// ---------------- ABONELİK AVCISI ----------------

// anahtar kelime => [görünen ad, kategori, iptal zorluğu]
const ABONELIKLER = [
    'netflix' => ['Netflix', 'Eğlence & Medya', 'kolay'],
    'spotify' => ['Spotify', 'Eğlence & Müzik', 'kolay'],
    'youtube' => ['YouTube Premium', 'Eğlence & Medya', 'kolay'],
    'disney' => ['Disney+', 'Eğlence & Medya', 'kolay'],
    'prime' => ['Amazon Prime', 'Alışveriş & Medya', 'kolay'],
    'blutv' => ['BluTV', 'Eğlence & Medya', 'kolay'],
    'exxen' => ['Exxen', 'Eğlence & Medya', 'kolay'],
    'tod' => ['TOD / beIN Connect', 'Spor & Medya', 'orta'],
    'gain' => ['GAİN Medya', 'Eğlence & Medya', 'kolay'],
    'digiturk' => ['Digiturk', 'TV & Medya', 'zor'],
    'd-smart' => ['D-Smart', 'TV & İnternet', 'zor'],
    'icloud' => ['Apple iCloud', 'Bulut & Depolama', 'kolay'],
    'apple.com/bill' => ['Apple Aboneliği', 'Yazılım & Medya', 'kolay'],
    'google' => ['Google One / Play', 'Bulut & Depolama', 'kolay'],
    'chatgpt' => ['ChatGPT Plus (OpenAI)', 'Yapay Zeka & Araçlar', 'kolay'],
    'openai' => ['OpenAI API / ChatGPT', 'Yapay Zeka', 'kolay'],
    'github' => ['GitHub Copilot / Pro', 'Yazılım Geliştirme', 'kolay'],
    'midjourney' => ['Midjourney AI', 'Yapay Zeka & Tasarım', 'kolay'],
    'adobe' => ['Adobe Creative Cloud', 'Tasarım & Yazılım', 'orta'],
    'canva' => ['Canva Pro', 'Tasarım & İçerik', 'kolay'],
    'microsoft' => ['Microsoft 365', 'Ofis Yazılımları', 'kolay'],
    'turkcell' => ['Turkcell Fatura', 'Telekomünikasyon', 'orta'],
    'vodafone' => ['Vodafone Fatura', 'Telekomünikasyon', 'orta'],
    'türk telekom' => ['Türk Telekom', 'İnternet & Hat', 'orta'],
    'superonline' => ['Turkcell Superonline', 'Ev İnterneti', 'orta'],
    'kablonet' => ['Türksat Kablonet', 'Ev İnterneti', 'orta'],
    'macfit' => ['MACFit Spor Üyeliği', 'Spor & Sağlık', 'orta'],
    'fitness' => ['Spor Salonu Üyeliği', 'Spor & Sağlık', 'orta'],
    'aidat' => ['Bina / Site Aidatı', 'Barınma & Konut', 'zor'],
    'kira' => ['Ev Kirası', 'Barınma & Konut', 'zor'],
];

function abonelikEslestir($metin)
{
    // "NETFLIX" yazılsa da bulunsun diye ı/i farkı yok sayılır
    $metin = str_replace('ı', 'i', kucukHarf($metin));
    foreach (ABONELIKLER as $kelime => $bilgi) {
        // Kelime başında aranır: "kira" ararken "akiraz" eşleşmez
        if (preg_match('/(?<!\pL)' . preg_quote(str_replace('ı', 'i', $kelime), '/') . '/u', $metin)) {
            return $bilgi;
        }
    }
    return null;
}

function abonelikleriBul($uid)
{
    $bulunan = [];
    foreach (kayitlar('recurring_items', ['user_id' => $uid, 'type' => 'expense', 'is_active' => 1]) as $d) {
        $b = abonelikEslestir($d['title']) ?: [$d['title'], $d['category'], 'orta'];
        $bulunan[$b[0]] = ['id' => "rec_{$d['id']}", 'title' => $b[0], 'category' => $b[1], 'amount' => $d['amount'], 'last_paid_date' => sonrakiOdeme($d['day_of_month'])->modify('-1 month')->format('Y-m-d'),
            'next_due_date' => sonrakiOdeme($d['day_of_month'])->format('Y-m-d'), 'confidence' => 0.95, 'source' => 'Düzenli Kural', 'cancellation_difficulty' => $b[2]];
    }
    $gruplar = [];
    foreach (yeniUstte(kayitlar('transactions', ['user_id' => $uid, 'type' => 'expense'])) as $t) {
        $b = abonelikEslestir($t['description']);
        if ($b && !isset($bulunan[$b[0]])) {
            $gruplar[$b[0]]['bilgi'] = $b;
            $gruplar[$b[0]]['kayitlar'][] = $t;
        }
    }
    foreach ($gruplar as $ad => $g) {
        $son = $g['kayitlar'][0];
        $sonraki = (new DateTimeImmutable($son['date']))->modify('+30 days');
        $bulunan[$ad] = ['id' => "tx_{$son['id']}", 'title' => $ad, 'category' => $g['bilgi'][1],
            'amount' => round(array_sum(array_column($g['kayitlar'], 'amount')) / count($g['kayitlar']), 2), 'last_paid_date' => $son['date'],
            'next_due_date' => ($sonraki < bugun() ? bugun()->modify('+12 days') : $sonraki)->format('Y-m-d'),
            'confidence' => count($g['kayitlar']) > 1 ? 0.88 : 0.75, 'source' => 'İşlem Geçmişi Analizi', 'cancellation_difficulty' => $g['bilgi'][2]];
    }
    $liste = array_values($bulunan);
    usort($liste, function ($a, $b) { return $b['amount'] <=> $a['amount']; });
    foreach ($liste as &$a) {
        $a += ['billing_cycle' => 'monthly', 'frequency_months' => 1, 'status' => 'active', 'annual_cost' => round($a['amount'] * 12, 2)];
    }
    unset($a);

    $aylik = array_sum(array_column($liste, 'amount'));
    $ipuclari = [];
    $yayin = array_column(array_filter($liste, function ($a) { return iceriyor($a['category'], ['Medya', 'Eğlence']); }), 'amount');
    if (count($yayin) >= 2) {
        $ipuclari[] = '📺 ' . count($yayin) . ' adet dijital yayın aboneliğiniz var (aylık ' . para(array_sum($yayin), 2) . ' ₺). Kullanmadığınız 1 tanesini dondurarak yılda '
            . para(min($yayin) * 12, 2) . ' ₺ tasarruf edebilirsiniz.';
    }
    $ipuclari[] = $liste
        ? '💡 Tespit edilen tüm aboneliklerin yıllık toplam maliyeti ' . para($aylik * 12, 2) . " ₺'dir. Kredi kartı ekstrelerinizdeki gizli harcama kaçaklarını önlemek için düzenli kontrol edin."
        : '🔍 Henüz düzenli bir abonelik ödemesi tespit edilmedi. Netflix, Spotify veya faturalarınızı eklediğinizde otomatik taranacaktır.';
    return ['total_monthly_cost' => round($aylik, 2), 'total_annual_cost' => round($aylik * 12, 2), 'subscription_count' => count($liste),
            'subscriptions' => $liste, 'smart_tips' => $ipuclari];
}

// ---------------- HARCAMA PSİKOLOJİSİ ----------------

const DUYGU_BILGISI = [
    'essential' => ['Zorunlu İhtiyaç', '#10b981', 'shield-check'],
    'impulsive' => ['Dürtüsel / Stres', '#f43f5e', 'zap'],
    'reward' => ['Kendime Ödül', '#8b5cf6', 'gift'],
    'social' => ['Sosyal / Çevre', '#f59e0b', 'users'],
    'investment' => ['Gelişim / Yatırım', '#06b6d4', 'trending-up'],
];

function harcamaPsikolojisi($uid)
{
    $satirlar = []; // etiket => [adet, toplam]
    foreach (kayitlar('transactions', ['user_id' => $uid, 'type' => 'expense']) as $t) {
        $s = $satirlar[$t['emotion_tag']] ?? ['adet' => 0, 'toplam' => 0.0];
        $satirlar[$t['emotion_tag']] = ['adet' => $s['adet'] + 1, 'toplam' => $s['toplam'] + $t['amount']];
    }
    $genel = array_sum(array_column($satirlar, 'toplam'));
    $oran = $dagilim = [];
    foreach (DUYGU_BILGISI as $kod => $b) {
        $toplam = $satirlar[$kod]['toplam'] ?? 0;
        $oran[$kod] = $genel > 0 ? round($toplam / $genel * 100, 1) : 0;
        $dagilim[] = ['tag' => $kod, 'tag_label' => $b[0], 'color' => $b[1], 'icon' => $b[2], 'total_amount' => round($toplam, 2),
            'transaction_count' => $satirlar[$kod]['adet'] ?? 0, 'percentage_of_total' => $oran[$kod]];
    }
    $puan = 100;
    $puan -= $oran['impulsive'] > 10 ? (int)(($oran['impulsive'] - 10) * 1.8) : 0;
    $puan -= $oran['social'] > 25 ? (int)(($oran['social'] - 25) * 0.8) : 0;
    $puan -= $oran['reward'] > 30 ? (int)($oran['reward'] - 30) : 0;
    $puan += $oran['investment'] >= 5 ? (int)($oran['investment'] * 0.4) : 0;
    $puan = max(20, min(100, $puan));
    if ($puan >= 85) {
        $yorum = '🧘 Yüksek Finansal Farkındalık (Bilinçli Tüketici)';
    } elseif ($puan >= 70) {
        $yorum = '⚖️ Dengeli Harcama Psikolojisi';
    } elseif ($puan >= 50) {
        $yorum = '⚠️ Dikkat: Dürtüsel Harcama Riski Yükseliyor';
    } else {
        $yorum = '🚨 Finansal Stres & Duygusal Harcama Baskısı';
    }
    $y = function ($kod) use ($oran) { return number_format($oran[$kod], 1, '.', ''); };
    $icgoru = [];
    if ($oran['impulsive'] >= 15) {
        $icgoru[] = "⚡ Harcamalarınızın %{$y('impulsive')}'i 'Dürtüsel / Stres' etiketiyle yapılmış. Sepete ürün eklediğinizde satın almadan önce '24 Saat Bekleme Kuralı' uygulamak harcamalarınızı ciddi oranda dizginler.";
    }
    if ($oran['reward'] >= 20) {
        $icgoru[] = "🎁 Kendinizi ödüllendirme harcamalarınız (%{$y('reward')}) sağlıklı bir seviyede. Ancak küçük ödüllerin birikerek nakit akışını daraltmamasına dikkat edin.";
    }
    if ($oran['investment'] > 0) {
        $icgoru[] = "🚀 Harcamalarınızın %{$y('investment')}'i geleceğe ve kişisel gelişiminize yönelik. Bu kalemler bir gider değil, uzun vadeli birer getiri yatırımıdır.";
    }
    if (!$icgoru) {
        $icgoru[] = '🧠 Harcamalarınız ağırlıklı olarak temel zorunlu ihtiyaçlardan oluşuyor. Bütçenizin kontrolü tamamen elinizde görünüyor.';
    }
    return ['total_analyzed_spent' => round($genel, 2), 'impulsive_ratio' => $oran['impulsive'], 'essential_ratio' => $oran['essential'], 'reward_ratio' => $oran['reward'],
        'social_ratio' => $oran['social'], 'investment_ratio' => $oran['investment'], 'psychological_health_score' => $puan, 'health_verdict' => $yorum,
        'behavioral_insights' => $icgoru, 'breakdown' => $dagilim];
}

// ---------------- KİŞİSEL ENFLASYON ----------------
// Kategorilerin yıllık artış oranları ve resmi TÜFE burada SABİT örnek değerlerdir;
// internetten çekilmez. Güncel oranlar için bu iki sabit elle değiştirilir.

const RESMI_TUFE = 48.6;
const KATEGORI_ENFLASYONU = [
    'Market & Gıda' => 65.4, 'Yeme & İçme' => 62.1, 'Kira & Konut' => 74.5, 'Faturalar & Abonelikler' => 58.0, 'Ulaşım & Yakıt' => 56.8,
    'Sağlık & Bakım' => 52.4, 'Eğlence & Sosyal' => 45.2, 'Giyim & Alışveriş' => 34.0, 'Teknoloji & Elektronik' => 42.0,
];

function kisiselEnflasyon($uid)
{
    $harcama = kategoriToplamlari($uid);
    if (!$harcama) { // Kayıt yoksa örnek bir sepet
        $harcama = ['Market & Gıda' => 4000, 'Kira & Konut' => 12000, 'Faturalar & Abonelikler' => 2000, 'Ulaşım & Yakıt' => 2500];
    }
    $toplam = array_sum($harcama);
    $detay = [];
    foreach ($harcama as $k => $tutar) {
        $oran = KATEGORI_ENFLASYONU[$k] ?? RESMI_TUFE;
        $detay[] = ['category' => $k, 'weight' => round($tutar / $toplam * 100, 1), 'spending_current_month' => round($tutar, 2), 'spending_prior_month' => round($tutar * 0.94, 2),
            'category_inflation_rate' => $oran, 'impact_points' => round($tutar / $toplam * $oran, 2)];
    }
    usort($detay, function ($a, $b) { return $b['impact_points'] <=> $a['impact_points']; });
    $kisisel = round(array_sum(array_column($detay, 'impact_points')), 1);
    $fark = round($kisisel - RESMI_TUFE, 1);
    $ilk = $detay[0];
    $ipuclari = ["🛒 En yüksek bütçe payınız '%{$ilk['weight']}' ile '{$ilk['category']}' kategorisinde. Bu kalemde fiyatlar ortalama %{$ilk['category_inflation_rate']} arttığından kişisel enflasyonunuzu en çok burası yukarı çekiyor."];
    if ($fark > 5) {
        $ipuclari[] = "📈 Kişisel enflasyonunuz (%$kisisel), resmi TÜFE endeksinden (%" . RESMI_TUFE . ") %$fark puan daha yüksek seyrediyor. Gıda ve kira ağırlıklı harcama sepetiniz alım gücünüzü daha hızlı eritiyor.";
    }
    $ipuclari[] = '💡 Enflasyondan korunma taktiği: Düzenli nakit birikimlerinizi vadeli mevduat, altın veya para piyasası fonlarında değerlendirerek getiri farkını telafi edebilirsiniz.';
    return ['personal_inflation_annual_rate' => $kisisel, 'official_cpi_rate' => RESMI_TUFE, 'inflation_difference' => $fark, 'purchasing_power_loss' => round(-$kisisel * 0.14, 1),
        'primary_inflation_drivers' => array_map(function ($d) { return "{$d['category']} (%{$d['category_inflation_rate']} yıllık artış)"; }, array_slice($detay, 0, 2)),
        'category_details' => $detay, 'hedge_tips' => $ipuclari];
}
