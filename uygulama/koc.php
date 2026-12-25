<?php
// Finans Koçu: soruda geçen kelimelere göre konuyu seçer, cevabı kullanıcının verisinden hesaplar.
// OPENAI_API_KEY tanımlanırsa cevabı yapay zekâ servisi üretir; tanımlı değilse bu kurallar çalışır.

function saglikPuani($uid, $sim = null)
{
    $nakit = netVarlik($uid)['total_liquid_cash_try'];
    $kartlar = kartlariGetir($uid);
    if ($nakit == 0 && !$kartlar) {
        return 100; // Henüz veri yok
    }
    $sim = $sim ?: simulasyonYap($uid);
    $puan = 70;
    if ($nakit > 30000) {
        $puan += 15;
    } elseif ($nakit > 10000) {
        $puan += 10;
    } elseif ($nakit < 2000 && $nakit > 0) {
        $puan -= 20;
    }
    if ($kartlar) {
        $doluluk = array_sum(array_column($kartlar, 'utilization_rate')) / count($kartlar);
        $puan += $doluluk < 25 ? 10 : ($doluluk > 70 ? -20 : ($doluluk > 50 ? -10 : 0));
    }
    $puan += ['SURPLUS_SAFE' => 10, 'LIQUIDITY_DANGER' => -10, 'DEFICIT_RISK' => -25][$sim['status']];
    return max(10, min(100, $puan));
}

function kocaSor($g, $uid)
{
    $soru = metinAl($g, 'message', 'Mesaj', 500);
    $v = ['nw' => netVarlik($uid), 'kartlar' => kartlariGetir($uid), 'krediler' => kredileriGetir($uid),
          'sim' => simulasyonYap($uid), 'aylik' => aylikKarsilastirma($uid)];
    $v['puan'] = saglikPuani($uid, $v['sim']);
    list($cevap, $ipuclari, $konu) = yapayZekaCevabi($soru, $v) ?: kocCevabi(kucukHarf($soru), $v);
    toplu(function () use ($uid, $soru, $cevap) {
        ekle('ai_chat_history', ['user_id' => $uid, 'role' => 'user', 'message' => $soru]);
        ekle('ai_chat_history', ['user_id' => $uid, 'role' => 'assistant', 'message' => $cevap]);
    });
    return ['reply' => $cevap, 'financial_health_score' => $v['puan'], 'actionable_tips' => $ipuclari, 'detected_intent' => $konu];
}

function kocGecmisi($uid)
{
    $son = array_slice(kayitlar('ai_chat_history', ['user_id' => $uid]), -30);
    return array_map(fn($m) => ['id' => $m['id'], 'role' => $m['role'], 'message' => $m['message'], 'created_at' => $m['created_at']], $son);
}

function yapayZekaCevabi($soru, $v)
{
    $anahtar = gizliAyar('OPENAI_API_KEY');
    if (!$anahtar) {
        return null;
    }
    $sim = array_diff_key($v['sim'], ['projection_curve' => 1, 'upcoming_payments' => 1]);
    $c = httpIstek('https://api.openai.com/v1/chat/completions', ['model' => 'gpt-4o-mini', 'temperature' => 0.7, 'messages' => [
        ['role' => 'system', 'content' => 'Sen Finans Koçun uygulamasının kişisel finans koçusun. Kullanıcının verilerini analiz edip samimi, somut, Türkçe öneriler ver. Kullanıcı verisi: '
            . json_encode(['net_worth' => $v['nw'], 'credit_cards' => $v['kartlar'], 'loans' => $v['krediler'], 'simulation' => $sim, 'monthly' => $v['aylik']], JSON_UNESCAPED_UNICODE)],
        ['role' => 'user', 'content' => $soru],
    ]], ["Authorization: Bearer $anahtar"], 20);
    $metin = $c['choices'][0]['message']['content'] ?? null;
    return is_string($metin) ? [guvenliMetin($metin), ['Bütçe hedeflerini düzenli takip et.', 'Haftalık harcama limitini aşma.'], 'llm_generative'] : null;
}

// [cevap, ipuçları, konu] döner. $s küçük harfe çevrilmiş sorudur.
function kocCevabi($s, $v)
{
    if ($v['nw']['total_liquid_cash_try'] == 0 && !$v['kartlar'] && !$v['krediler']) {
        return ["👋 **Merhaba! Ben Finans Koçun.**\n\nŞu an finansal tablonuz tertemiz görünüyor (Tüm veriler sıfırlandı).\n\n"
            . "🎯 **Hızlıca Başlamak İçin 3 Basit Adım:**\n"
            . "1. **Banka Hesabı Ekle**: Vadesiz mevduatınızı ve nakit paranızı girin.\n"
            . "2. **Kredi Kartı Tanımla**: Kart limitinizi, hesap kesim ve son ödeme günlerini kaydedin.\n"
            . "3. **Harcama Gir**: 'Gelir & Giderler' sekmesinden veya üstteki akıllı algılama kutusundan günlük harcamalarınızı ekleyin.\n\n"
            . 'Verilerinizi girdikçe harcama alışkanlıklarınızı analiz edecek, ay sonu nakit akışınızı simüle edecek ve size özel tasarruf tavsiyeleri üreteceğim!',
            ['Aktif banka hesaplarınızı ekleyin.', 'Kredi kartı ekstre ve son ödeme günlerinizi kaydedin.', 'Maaş ve kira gibi düzenli gelir/gider kurallarınızı oluşturun.'], 'empty_onboarding'];
    }
    if (iceriyor($s, ['borç', 'borc', 'kredi kartı', 'nasıl öderim', 'kapatmak', 'kapatırım', 'faiz', 'asgari', 'ekstre'])) {
        return borcCevabi($v);
    }
    if (iceriyor($s, ['ay sonu', 'param yetecek', 'yetir', 'kasa bakiyesi', 'kasada', 'çıkartabilir', 'darboğaz', 'bütçe açığı', 'günlük harca', 'ne kadar harca', 'kurtarır mı', 'nakit akışı'])) {
        return nakitCevabi($v['sim']);
    }
    if (iceriyor($s, ['tasarruf', 'birikim', 'para biriktir', 'kıs', 'nereden', 'bütçe', 'kenara koy', '50/30/20', 'tavsiye'])) {
        return tasarrufCevabi($v['aylik']['categories']);
    }
    if (iceriyor($s, ['önümüzdeki', 'gelecek', 'en büyük masraf', 'ödeme takvimi', 'hangi gün', 'yaklaşan'])) {
        return takvimCevabi($v);
    }
    if (iceriyor($s, ['yatırım', 'altın', 'döviz', 'borsa', 'paramı ne', 'acil durum'])) {
        return yatirimCevabi($v['nw']);
    }
    return genelCevap($v);
}

function borcCevabi($v)
{
    $kart = 0;
    foreach ($v['kartlar'] as $k) {
        $kart += $k['statement_debt'] + $k['current_debt'];
    }
    $kredi = array_sum(array_column($v['krediler'], 'remaining_principal'));
    $limit = array_sum(array_column($v['kartlar'], 'total_limit'));
    $doluluk = $limit > 0 ? $kart / $limit * 100 : 0;
    $sirali = $v['kartlar'];
    usort($sirali, function ($a, $b) { return ($b['statement_debt'] ?: $b['current_debt']) <=> ($a['statement_debt'] ?: $a['current_debt']); });
    $ilk = $sirali[0] ?? null;

    $c = "💳 **Kredi Kartı & Borç Kapatma Stratejisi Analizi:**\n\n"
        . 'Toplam borç yükünüz **' . para($kart + $kredi) . ' ₺** seviyesinde (Kredi Kartları: **' . para($kart) . ' ₺**, Krediler: **' . para($kredi) . " ₺**).\n"
        . 'Kart limit doluluğunuz: **%' . number_format($doluluk, 1, '.', '') . "**.\n\n";
    if ($doluluk > 60) {
        $c .= "⚠️ **Kritik Uyarı:** Kart limit doluluğunuz %50 eşiğini aşmış durumda. Bu durum kredi notunuzu baskılar ve yüksek faiz riski oluşturur.\n\n";
    }
    if ($ilk) {
        $c .= "🎯 **Öncelikli Hedef Kartınız:**\n• **{$ilk['bank_name']} {$ilk['card_name']}**: Ekstre borcu **" . para($ilk['statement_debt'] ?: $ilk['current_debt'])
            . " ₺** (Son ödeme: ayın {$ilk['due_day']}. günü).\n\n";
    }
    $c .= "🛠️ **Koçluk Önerisi - Hangi Yöntemle Kapatmalısınız?**\n"
        . "1. **Çığ Yöntemi (Matematiksel Olarak En Kârlı - Tavsiyem):**\n   Aylık %4.25 akdi faiz yükünden kurtulmak için en yüksek ekstre borcu olan kartın tamamını kapatın, diğer kartlara asgari ödeme yapın.\n"
        . "2. **Asgari Ödeme Tuzağına Düşmeyin:**\n   Sadece asgari tutarı (%20) öderseniz kalan %80'lik borca bileşik faiz biner ve borcun ömrü uzar.\n"
        . "3. **Taksitli Alışverişleri Durdurun:**\n   Mevcut kart doluluğu %30 altına inene kadar yeni taksitli harcama yapmayın.";
    return [$c, ['En yüksek ekstreye sahip ' . ($ilk['card_name'] ?? 'kartınızın') . ' borcunu son ödeme gününden önce kapatın.',
        'Asgari tutar yerine ekstre borcunun tamamını ödemeye odaklanın.', 'Yeni ayın hesap kesim gününe kadar kartla büyük harcama yapmayın.'], 'debt_reduction_strategy'];
}

function nakitCevabi($sim)
{
    $son = para($sim['projected_end_of_month_balance']);
    $limit = para($sim['recommended_max_daily_spend']);
    $dipGun = $sim['critical_dip_day'];
    $gun = $sim['remaining_days_in_month'];
    if ($sim['status'] === 'SURPLUS_SAFE') {
        return ["🟢 **Mükemmel Durumdasınız! Ay Sonunu Güvenle Artıda Kapatıyorsunuz.**\n\nNakit akışı simülasyonunuza göre ay sonu tahmini kasa bakiyeniz: **+$son ₺**.\n\n"
            . "• Kalan Gün Sayısı: **$gun gün**\n• Güvenli Günlük Harcama Üst Sınırınız: **$limit ₺ / gün**\n• Mevcut Ortalama Günlük Harcamanız: **" . para($sim['average_daily_spend']) . " ₺ / gün**\n\n"
            . "💡 **Finansal Koç Tavsiyesi:**\nAy sonu öngörülen **$son ₺** fazlalığı vadesiz hesapta boşta tutmak yerine para piyasası fonuna veya altın hesabına aktararak enflasyona karşı koruyun.",
            ["Günlük harcamalarınızı $limit ₺ tavanının altında tutmaya devam edin.", "Ay sonu fazlalığı olan $son ₺ ile acil durum fonu oluşturun."], 'cash_flow_simulation'];
    }
    if ($sim['status'] === 'LIQUIDITY_DANGER') {
        return ["🟡 **Önemli Uyarı: Ay Sonunu Artıda Kapatıyorsunuz Ancak Ara Dönemde Likidite Darboğazı Var!**\n\n"
            . "Ay sonu toplam bakiyeniz **+$son ₺** görünse de, kredi ve kart ödemelerinizin yoğunlaştığı **$dipGun** tarihinde kasadaki aktif nakdiniz **" . para($sim['critical_dip_amount']) . " ₺** seviyesine kadar geriliyor!\n\n"
            . "⚠️ **Olası Risk:**\n$dipGun civarında beklenmeyen 1.000-2.000 TL'lik bir masraf çıkarsa eksi hesaba (KMH/Avans Hesap) girmek ve faiz ödemek zorunda kalabilirsiniz.\n\n"
            . "💡 **Eylem Planı:**\n$dipGun tarihine kadar keyfi harcamaları sıfırlayın ve fatura/kart ödemelerinden önce hesabınızda en az 3.000 ₺ likidite tamponu bırakın.",
            ["$dipGun tarihinden önceki günlerde harcama yapmaktan kaçının.", 'Yaklaşan kart ödemeleri için vadesiz hesabınızda ek nakit tutun.'], 'cash_flow_simulation'];
    }
    return ["🔴 **Bütçe Açığı Alarmı: Mevcut Harcama Hızıyla Ay Sonunda Kasa Eksiye Düşüyor!**\n\n"
        . 'Simülasyon motorumuz, mevcut harcama temposu devam ederse ay sonunu **-' . para(abs($sim['projected_end_of_month_balance'])) . " ₺** bütçe açığıyla kapatacağınızı öngörüyor.\n\n"
        . "📉 **Durum Tespiti:**\nAy sonuna kadar ödenecek toplam kart ve kredi borçları nakit girişlerinizin üzerinde kalıyor.\n\n🛠️ **Acil Kurtarma Tavsiyeleri:**\n"
        . "1. Kalan $gun gün boyunca günlük harcamanızı kesinlikle **$limit ₺** seviyesine indirin.\n"
        . "2. Zorunlu olmayan dışarıda yemek, giyim ve eğlence harcamalarını yeni aya kadar dondurun.\n"
        . '3. Varsa yatırım veya döviz hesaplarınızdan bir miktar nakit takviyesi yapmayı değerlendirin.',
        ["Günlük harcama limitinizi derhal $limit ₺ seviyesine düşürün.", 'Yeni aya kadar kredi kartı ile harcama yapmayı bırakın.'], 'cash_flow_simulation'];
}

function tasarrufCevabi($kategoriler)
{
    $k = array_values(array_filter($kategoriler, function ($k) { return $k['this_month'] > 0; }));
    usort($k, function ($a, $b) { return $b['this_month'] <=> $a['this_month']; });
    $c = "💰 **Kişiselleştirilmiş Tasarruf & Bütçe İyileştirme Raporu:**\n\nHarcama verilerinizi analiz ettiğimde en hızlı ve acısız tasarruf sağlayabileceğiniz alanlar:\n\n";
    if (isset($k[0])) {
        $c .= "1. 📌 **En Büyük Harcama Kaleminiz: {$k[0]['category']} (" . para($k[0]['this_month']) . " ₺)**\n   Bu kalemde yalnızca **%20'lik** bir optimizasyon yaparak ayda **+"
            . para($k[0]['this_month'] * 0.20) . " ₺** net birikim oluşturabilirsiniz.\n";
    }
    if (isset($k[1])) {
        $c .= "2. 📌 **İkinci Sırada: {$k[1]['category']} (" . para($k[1]['this_month']) . " ₺)**\n";
    }
    $c .= "\n📐 **Altın Standart: 50/30/20 Bütçe Kuralını Uygulayın:**\n• **%50 Zorunlu İhtiyaçlar:** Kira, faturalar, asgari borçlar ve mutfak alışverişi.\n"
        . "• **%30 Sosyal Yaşam & İstekler:** Kafe, restoran, hobiler ve tatil harcamaları.\n• **%20 Gelecek & Birikim:** Kartopu/Çığ yöntemiyle borç eritme ve acil durum fonu.\n\n"
        . "💡 **Uygulama İpucu:** Maaş veya gelir yatar yatmaz önce %20'lik payı ayırıp farklı bir hesaba aktarın, kalan parayla ayı yönetin ('Önce Kendine Öde' prensibi).";
    return [$c, [($k[0]['category'] ?? 'Temel harcamalarınızda') . ' %20 tasarruf hedefi koyun.', 'Geliriniz yatar yatmaz önce birikim payını ayrı bir hesaba çekin.',
        'Haftalık harcama bütçenizi pazar akşamından planlayın.'], 'savings_strategy'];
}

function takvimCevabi($v)
{
    $liste = [];
    foreach ($v['kartlar'] as $k) {
        $tutar = $k['statement_debt'] ?: $k['current_debt'];
        if ($tutar > 0) {
            $liste[] = ["💳 {$k['bank_name']} {$k['card_name']}", $tutar, $k['due_day'], $k['days_until_due']];
        }
    }
    foreach ($v['krediler'] as $k) {
        $liste[] = ["🏦 {$k['bank_name']} {$k['loan_title']}", $k['monthly_installment'], $k['due_day'], $k['days_until_due']];
    }
    usort($liste, function ($a, $b) { return $a[3] <=> $b[3]; });
    $c = "📅 **Yaklaşan Kritik Ödeme Takviminiz:**\n\n";
    if (!$liste) {
        $c .= "Kayıtlı bekleyen kart ekstresi veya kredi taksiti bulunmuyor. Nakit akışınız oldukça rahat!\n";
    } else {
        foreach (array_slice($liste, 0, 5) as list($ad, $tutar, $gun, $kalan)) {
            $c .= ($kalan <= 3 ? '🚨' : ($kalan <= 7 ? '⏰' : '🗓️')) . " **$ad**: **" . para($tutar) . " ₺** (Her ayın $gun. günü — **$kalan gün kaldı**)\n";
        }
        $c .= "\n💡 **Koçluk Tavsiyesi:**\nEn yakın ödemeniz olan **{$liste[0][0]}** için vadesiz hesabınızda yeterli bakiye bulunduğundan emin olun; gecikme faizi ve kredi notu kaybının önüne geçin.";
    }
    return [$c, ['En yakın ödeme: ' . ($liste[0][0] ?? 'Yok'), 'Otomatik ödeme talimatlarınızı vadesiz hesap bakiyenizle eşleştirin.'], 'upcoming_calendar'];
}

function yatirimCevabi($nw)
{
    $nakit = $nw['total_liquid_cash_try'];
    $borc = $nw['total_liabilities_try'];
    $c = "📈 **Yatırım & Varlık Büyütme Değerlendirmesi:**\n\n• **Mevcut Likit Nakdiniz:** " . para($nakit) . " ₺\n• **Toplam Borç Yükünüz:** " . para($borc) . " ₺\n\n";
    if ($borc > $nakit && $borc > 10000) {
        $c .= "⚠️ **1 Numaralı Yatırım Kuralı: Önce Yüksek Faizli Borçları Kapatın!**\nKredi kartlarında uygulanan aylık %4.25 faiz, yıllık bileşikte **%64 civarında** bir maliyet demektir. "
            . "Bu oranı garanti eden bir yatırım bulmak zordur; bu yüzden kart borcunu kapatmak çoğu zaman yeni yatırımdan önce gelir.\n\n";
    } else {
        $c .= "🛡️ **Adım 1: Acil Durum Fonu (3-6 Aylık Tampon)**\nHerhangi bir yatırımdan önce, en az 3 aylık temel giderlerinizi kolayca ulaşabileceğiniz bir hesapta hazır tutmalısınız.\n\n";
    }
    $c .= "💡 **Adım 2: Çeşitlendirme (Sepet Modeli)**\nBorçlarınız kontrol altındaysa ve acil durum tamponunuz tamamsa, birikimi tek bir araca bağlamak yerine altın, fon ve döviz gibi farklı araçlara bölmek riski dağıtır. "
        . 'Yatırımların değeri düşebilir; bu metin genel bilgidir, yatırım tavsiyesi değildir.';
    return [$c, ['Kredi kartı borcu varken riskli yatırımlara girmeyin.', '3 aylık zorunlu harcamalarınızı likit acil durum fonunda saklayın.', 'Yatırım kararından önce riskinizi değerlendirin.'], 'investment_advice'];
}

function genelCevap($v)
{
    $nakit = $v['nw']['total_liquid_cash_try'];
    $borc = $v['nw']['total_liabilities_try'];
    $net = $v['nw']['total_net_worth_try'];
    $son = $v['sim']['projected_end_of_month_balance'];
    $durum = ['SURPLUS_SAFE' => 'Güvenli Bölgede (Artıda)', 'LIQUIDITY_DANGER' => 'Ara Dönem Likidite Riski', 'DEFICIT_RISK' => 'Bütçe Açığı Riski'][$v['sim']['status']];
    $c = "👋 **Finans Koçun Değerlendirmesi:**\n\nFinansal durumunuzun genel röntgeni ve koçluk yorumu:\n\n📊 **Temel Finansal Göstergeleriniz:**\n"
        . '• **Net Değer (Net Worth):** ' . para($net) . " ₺\n• **Kasadaki Aktif Nakit:** " . para($nakit) . " ₺\n• **Toplam Borç (Kart + Kredi):** " . para($borc) . " ₺\n"
        . "• **Nakit Akışı Durumu:** $durum (Ay sonu: " . ($son >= 0 ? '+' : '') . para($son) . " ₺)\n• **Finansal Sağlık Puanı:** **{$v['puan']} / 100**\n\n🔍 **Finans Koçunun Değerlendirmesi:**\n";
    if ($net >= 0 && $nakit > $borc) {
        $c .= "Finansal profiliniz son derece sağlam ve likit. Varlıklarınız borçlarınızı fazlasıyla karşılıyor. Önceliğiniz nakit akışını disiplinli tutmak ve artan nakdi uzun vadeli birikim enstrümanlarına yönlendirmek olmalıdır.\n\n";
    } elseif ($borc > $nakit) {
        $c .= "Borç yükünüz aktif nakdinizin üzerinde seyrediyor. Özellikle kredi kartı ekstre son ödeme günlerini yakından takip etmeli ve ekstre borcunun tamamını kapatacak şekilde nakit planlaması yapmalısınız.\n\n";
    } else {
        $c .= "Nakit ve borç dengeniz dengede görünüyor. Beklenmedik ani harcamalara karşı güvenlik marjınızı artırmanızı öneririm.\n\n";
    }
    $c .= "💡 **Size Özel 3 Eylem Tavsiyesi:**\n1. Kredi kartı ekstrelerinizin son ödeme günlerini 'Kartlar & Krediler' sekmesinden kontrol edin.\n"
        . "2. Ay sonuna kadar günlük güvenli harcama limitinizi aşmamaya özen gösterin.\n"
        . "3. Bana dilediğiniz zaman *'Kart borçlarımı nasıl kapatırım?'*, *'Nasıl tasarruf ederim?'* veya *'Ay sonu durumum nasıl?'* gibi spesifik sorular sorabilirsiniz!";
    return [$c, ["Kredi kartı limit doluluğunuzu %30'un altında tutun.", 'Ay sonu simülasyonunu haftada en az bir kez kontrol edin.', 'Günlük harcamalarınızı anında kaydederek nakit projeksiyonunuzu güncel tutun.'], 'general_overview'];
}
