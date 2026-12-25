<?php
// 30 günlük nakit akış simülasyonu ve "Ne olur eğer?" senaryosu. Hiçbir şey kaydetmez.

const GUVENLIK_TAMPONU = 3000.0;

// Son 30 günün günlük ortalaması (kira ve kredi hariç; onlar takvimde ayrıca var)
function gunlukOrtalama($uid)
{
    $ilk = bugun()->modify('-30 days')->format('Y-m-d');
    $toplam = 0.0;
    foreach (kayitlar('transactions', ['user_id' => $uid, 'type' => 'expense']) as $t) {
        if (!in_array($t['category'], ['Kira & Konut', 'Kredi & Finans'], true) && $t['date'] >= $ilk && $t['date'] <= date('Y-m-d')) {
            $toplam += $t['amount'];
        }
    }
    return round($toplam / 30, 2);
}

// "Ayın 31'i" kısa aylarda ayın son günü sayılır
function gunuGeldiMi($gun, DateTimeInterface $t)
{
    return min($gun, (int)$t->format('t')) === (int)$t->format('j');
}

// Ayın gününün bugün dahil ilk denk geldiği tarih
function sonrakiOdeme($gun)
{
    $t = bugun();
    while (!gunuGeldiMi($gun, $t)) {
        $t = $t->modify('+1 day');
    }
    return $t;
}

function kartOdemesi($k)
{
    return ($k['statement_debt'] > 0 ? $k['statement_debt'] : $k['current_debt']) + $k['unpaid_past_statements_total'];
}

function simulasyonYap($uid, $g = [])
{
    $gunluk = isset($g['custom_daily_spend']) ? sayiAl($g, 'custom_daily_spend', 'Günlük harcama') : gunlukOrtalama($uid);
    $ekGider = sayiAl($g, 'extra_expense', 'Ek gider', 0, false, 0.0);
    $ekGelir = sayiAl($g, 'extra_income', 'Ek gelir', 0, false, 0.0);

    $bugun = bugun();
    $aySonu = $bugun->modify('last day of this month');
    $kalanGun = max(1, $bugun->diff($aySonu)->days);
    $nakit = netVarlik($uid)['total_liquid_cash_try'] + $ekGelir - $ekGider;
    $kartlar = kartlariGetir($uid);
    $krediler = array_filter(kredileriGetir($uid), function ($k) { return $k['remaining_installments'] > 0; });
    $duzenli = duzenliGetir($uid);
    $veriVar = $nakit != 0 || $kartlar || $krediler || $duzenli;

    $kasa = $nakit;
    $egri = $uyarilar = $odenenKart = $odenenTaksit = [];
    $toplam = ['gelir' => 0, 'fatura' => 0, 'kart' => 0, 'kredi' => 0, 'gunluk' => 0];
    $dip = $dipGun = $aySonuKasa = null;

    for ($i = 0; $i <= 30; $i++) {
        $gun = $bugun->modify("+$i days");
        $buAy = $gun <= $aySonu;
        $olaylar = [];
        $o = ['gelir' => 0, 'fatura' => 0, 'kart' => 0, 'kredi' => 0, 'gunluk' => $i > 0 ? $gunluk : 0];

        if ($i > 0) { // Bugünün bakiyesi zaten hesapta görünüyor
            foreach ($duzenli as $d) {
                if (gunuGeldiMi($d['day_of_month'], $gun)) {
                    $gelirMi = $d['type'] === 'income';
                    $o[$gelirMi ? 'gelir' : 'fatura'] += $d['amount'];
                    $olaylar[] = ($gelirMi ? 'Gelir: ' : 'Gider: ') . $d['title'] . ' (' . ($gelirMi ? '+' : '-') . para($d['amount']) . ' ₺)';
                }
            }
            foreach ($kartlar as $k) {
                $tutar = kartOdemesi($k);
                if ($tutar > 0 && !isset($odenenKart[$k['id']]) && gunuGeldiMi($k['due_day'], $gun)) {
                    $odenenKart[$k['id']] = true; // Aynı borç 30 günde iki kez ödenmez
                    $o['kart'] += $tutar;
                    $olaylar[] = ($k['unpaid_past_statements_total'] > 0 ? 'Kart Ödemesi (Ekstre + Devreden)' : 'Kredi Kartı Ekstresi')
                        . ": {$k['bank_name']} {$k['card_name']} (-" . para($tutar) . ' ₺)';
                }
            }
            foreach ($krediler as $k) {
                if (gunuGeldiMi($k['due_day'], $gun) && ($odenenTaksit[$k['id']] ?? 0) < $k['remaining_installments']) {
                    $odenenTaksit[$k['id']] = ($odenenTaksit[$k['id']] ?? 0) + 1;
                    $o['kredi'] += $k['monthly_installment'];
                    $olaylar[] = "Kredi Taksiti: {$k['bank_name']} {$k['loan_title']} (-" . para($k['monthly_installment']) . ' ₺)';
                }
            }
        }
        $kasa += $o['gelir'] - $o['fatura'] - $o['kart'] - $o['kredi'] - $o['gunluk'];

        if ($buAy) {
            foreach ($toplam as $ad => $t) {
                $toplam[$ad] += $o[$ad];
            }
            $aySonuKasa = $kasa;
            if ($dip === null || $kasa < $dip) {
                $dip = $kasa;
                $dipGun = $gun->format('d.m.Y');
            }
        }

        $kritik = false;
        if ($veriVar && $kasa < 0) {
            $kritik = true;
            $uyarilar[] = ['date' => $gun->format('d.m.Y'), 'severity' => 'danger', 'title' => 'Bütçe Açığı Uyarısı!',
                'message' => $gun->format('j') . ' ' . AYLAR[(int)$gun->format('n')] . ' itibarıyla kasanız eksiye (' . para($kasa) . ' ₺) düşüyor!',
                'amount_at_risk' => abs($kasa), 'projected_balance' => round($kasa, 2)];
        } elseif ($veriVar && $kasa < GUVENLIK_TAMPONU && ($o['kart'] > 0 || $o['kredi'] > 0 || $o['fatura'] > 0)) {
            $kritik = true;
            $uyarilar[] = ['date' => $gun->format('d.m.Y'), 'severity' => 'warning', 'title' => 'Kritik Likidite Darboğazı',
                'message' => $gun->format('d.m') . ' tarihindeki ' . ($olaylar[0] ?? 'Ödemeler') . ' sonrasında kasanda sadece ' . para($kasa) . ' ₺ kalacak, dikkat et!',
                'amount_at_risk' => round(GUVENLIK_TAMPONU - $kasa, 2), 'projected_balance' => round($kasa, 2)];
        }

        $egri[] = ['date' => $gun->format('Y-m-d'), 'day' => (int)$gun->format('j'), 'projected_balance' => round($kasa, 2),
            'scheduled_income' => round($o['gelir'], 2), 'scheduled_expense' => round($o['fatura'], 2), 'daily_spend_estimate' => round($o['gunluk'], 2),
            'credit_card_payment' => round($o['kart'], 2), 'loan_payment' => round($o['kredi'], 2), 'events' => $olaylar, 'is_critical' => $kritik];
    }

    $zorunlu = $toplam['fatura'] + $toplam['kart'] + $toplam['kredi'];
    $onerilen = max(0, ($nakit + $toplam['gelir'] - $zorunlu - GUVENLIK_TAMPONU) / $kalanGun);

    if (!$veriVar) {
        $durum = ['SURPLUS_SAFE', 'Hesaplarınızı ve Kartlarınızı Ekleyerek Başlayın',
            'Henüz aktif banka hesabı veya harcama girilmedi. Varlıklarınızı ve kartlarınızı ekledikçe 30 günlük nakit akışı burada simüle edilecektir.'];
    } elseif ($aySonuKasa < 0) {
        $durum = ['DEFICIT_RISK', '⚠️ Dikkat: Ay sonunu ' . para(abs($aySonuKasa)) . ' ₺ açıkla kapatma riski var!',
            'Mevcut nakit akışınla ve günlük ortalama ' . para($gunluk) . ' ₺ harcamayla ay sonunu çıkartamayabilirsin. '
            . 'Ay sonunu denk getirmek için günlük harcamanı en fazla ' . para($onerilen) . ' ₺ seviyesine çekmelisin.'];
    } elseif ($dip < GUVENLIK_TAMPONU) {
        $durum = ['LIQUIDITY_DANGER', '⚡ Ay sonunu +' . para($aySonuKasa) . ' ₺ ile kapatıyorsun fakat ara günlerde nakit sıkışıklığı var!',
            "Genel bütçen artıda görünse de $dipGun tarihinde kart/kredi ödemeleri nedeniyle kasan " . para($dip) . ' ₺ seviyesine kadar geriliyor. Ara dönem likidite yönetimine dikkat etmelisin.'];
    } else {
        $durum = ['SURPLUS_SAFE', '✅ Tebrikler! Ay sonunu +' . para($aySonuKasa) . ' ₺ artı ile kapatıyorsun.',
            "Mevcut nakit akışın ve harcama hızın oldukça sağlıklı. Kalan $kalanGun günde günlük ortalama " . para($gunluk) . ' ₺ harcasan bile kasan güvende kalacaktır.'];
    }

    return [
        'current_liquid_cash' => round($nakit, 2),
        'projected_end_of_month_balance' => round($aySonuKasa, 2),
        'net_change_forecast' => round($aySonuKasa - $nakit, 2),
        'status' => $durum[0], 'status_headline' => $durum[1], 'status_summary' => $durum[2],
        'remaining_days_in_month' => $kalanGun,
        'average_daily_spend' => round($gunluk, 2),
        'recommended_max_daily_spend' => round($onerilen, 2),
        'total_upcoming_inflows' => round($toplam['gelir'], 2),
        'total_upcoming_fixed_bills' => round($toplam['fatura'], 2),
        'total_upcoming_credit_payments' => round($toplam['kart'], 2),
        'total_upcoming_loan_payments' => round($toplam['kredi'], 2),
        'total_upcoming_daily_spend' => round($toplam['gunluk'], 2),
        'critical_dip_day' => $veriVar ? $dipGun : null,
        'critical_dip_amount' => $veriVar ? round($dip, 2) : null,
        'alerts' => $uyarilar,
        'projection_curve' => $egri,
        'upcoming_payments' => odemeTakvimi($nakit, $kartlar, $krediler, $duzenli),
    ];
}

// Yaklaşan ödemeler: tarih sırasıyla her birinin kasadan karşılanıp karşılanmadığı
function odemeTakvimi($kasa, $kartlar, $krediler, $duzenli)
{
    $adaylar = [];
    $aday = function ($id, $baslik, $kurum, $tip, $etiket, $kategori, $gun, $tutar, $asgari = null) use (&$adaylar) {
        $t = sonrakiOdeme($gun);
        $adaylar[] = ['id' => $id, 'title' => $baslik, 'institution' => $kurum, 'payment_type' => $tip, 'payment_type_label' => $etiket,
            'category' => $kategori, 'due_date' => $t->format('Y-m-d'), 'due_date_str' => tarihYaz($t), 'day' => (int)$t->format('j'),
            'days_left' => bugun()->diff($t)->days, 'amount' => round($tutar, 2), 'min_amount' => $asgari];
    };
    foreach ($kartlar as $k) {
        $tutar = kartOdemesi($k);
        if ($tutar > 0) {
            $aday("cc_{$k['id']}", "{$k['bank_name']} {$k['card_name']} Kredi Kartı", $k['bank_name'], 'credit_card', 'Kredi Kartı Ekstresi',
                'Kredi Kartı', $k['due_day'], $tutar, round($tutar * $k['min_payment_rate'], 2));
        }
    }
    foreach ($krediler as $k) {
        $aday("loan_{$k['id']}", "{$k['bank_name']} {$k['loan_title']} ({$k['remaining_installments']} Taksit Kaldı)", $k['bank_name'], 'loan',
            'Kredi Taksiti', 'Kredi & Finans', $k['due_day'], $k['monthly_installment']);
    }
    foreach ($duzenli as $d) {
        $gelirMi = $d['type'] === 'income';
        $aday("rec_{$d['id']}", $d['title'], $d['category'], $gelirMi ? 'recurring_income' : 'recurring_expense',
            $gelirMi ? 'Beklenen Gelir' : 'Sabit Fatura / Kira', $d['category'], $d['day_of_month'], $d['amount']);
    }
    // Aynı gün gelir varsa önce gelir işlenir
    usort($adaylar, function ($a, $b) {
        return [$a['due_date'], $a['payment_type'] !== 'recurring_income'] <=> [$b['due_date'], $b['payment_type'] !== 'recurring_income'];
    });

    foreach ($adaylar as &$a) {
        $a['balance_before_payment'] = round($kasa, 2);
        $a['coverage_deficit'] = 0;
        if ($a['payment_type'] === 'recurring_income') {
            $kasa += $a['amount'];
            $a['coverage_status'] = 'sufficient';
            $a['advice_note'] = 'Bu gelir hesabınıza girdiğinde kasanızı ferahlatacak ve sonraki borçlar için güvence sağlayacaktır.';
        } else {
            $kasa -= $a['amount'];
            if ($kasa >= GUVENLIK_TAMPONU) {
                $a['coverage_status'] = 'sufficient';
                $a['advice_note'] = 'Mevcut vadesiz hesap bakiyeniz bu ödemeyi eksiksiz karşılıyor, kasanız güvende.';
            } elseif ($kasa >= 0) {
                $a['coverage_status'] = 'warning';
                $a['advice_note'] = 'Bu ödemeden sonra kasada yalnızca ' . para($kasa) . ' ₺ kalıyor. Beklenmedik acil harcamalara dikkat edin.';
            } else {
                $a['coverage_status'] = 'deficit';
                $a['coverage_deficit'] = round(-$kasa, 2);
                $a['advice_note'] = 'Kasada ' . para(-$kasa) . ' ₺ açık görünüyor! ' . [
                    'credit_card' => 'Gecikmeye girmemek için en az asgari tutarı (' . para($a['min_amount'] ?? 0) . ' ₺) ödeyebilir veya hesaba nakit aktarabilirsiniz.',
                    'loan' => 'Kredi taksit gecikmesi kredi notunu olumsuz etkiler, vadesinden önce hesaba nakit takviye yapılması önerilir.',
                    'recurring_expense' => 'Ödemeyi aksatmamak için diğer harcamalarınızı ertelemeniz önerilir.',
                ][$a['payment_type']];
            }
        }
        $a['balance_after_payment'] = round($kasa, 2);
    }
    return $adaylar;
}

// "Bu harcamayı yaparsam ne olur?" — ilk taksit bugün ödenmiş gibi eğriyi kaydırır
function senaryoYap($g, $uid)
{
    $baslik = metinAl($g, 'scenario_title', 'Senaryo adı', 100);
    $tip = secimAl($g, 'scenario_type', 'Senaryo türü', ['expense', 'income'], 'expense');
    $tutar = sayiAl($g, 'amount', 'Tutar', 0, true);
    $taksit = tamSayiAl($g, 'installment_count', 'Taksit sayısı', 1, 60, 1);
    $gider = $tip === 'expense';
    $aylik = round($tutar / $taksit, 2);

    $mevcut = simulasyonYap($uid)['projection_curve'];
    $yeni = $mevcut;
    $dip = $acik = null;
    foreach ($yeni as $i => &$n) {
        $n['projected_balance'] = round($n['projected_balance'] + ($gider ? -$aylik : $aylik), 2);
        $n['is_critical'] = $n['projected_balance'] < 0;
        if ($i === 0) {
            $n['events'][] = "💡 $baslik (" . ($taksit > 1 ? "Taksit 1/$taksit" : 'Peşin') . ')';
        }
        if ($dip === null || $n['projected_balance'] < $dip['projected_balance']) {
            $dip = $n;
        }
        if ($n['is_critical'] && $acik === null) {
            $acik = $n;
        }
    }
    unset($n);
    $son = end($yeni)['projected_balance'];
    $mevcutSon = end($mevcut)['projected_balance'];
    $enDusuk = $dip['projected_balance'];

    if (!$gider) {
        $sonuc = ['low_risk', '🎉 Harika bir nakit artışı! Bu ek gelirle ay sonu birikiminiz ' . para($son, 2) . ' ₺ seviyesine yükselecektir.'];
    } elseif ($acik && $enDusuk < -10000) {
        $sonuc = ['critical_danger', "🚨 Dikkat: Bu harcamayı gerçekleştirirseniz {$acik['date']} tarihinde nakit dengeniz eksiye düşebilir (En dip: " . para($enDusuk, 2)
            . ' ₺). Bu harcamayı ertelemeniz veya taksit sayısını en az 6-9 aya çıkarmanız önerilir.'];
    } elseif ($acik) {
        $sonuc = ['high_risk', "⚠️ Uyarı: Harcama sonrası {$acik['date']} civarında kısa süreli nakit açığı (" . para(-$acik['projected_balance'], 2)
            . ' ₺) oluşuyor. Kredi kartı veya ek hesap kullanmadan önce diğer vadesiz hesaplarınızdaki likiditeyi kontrol edin.'];
    } elseif ($enDusuk < GUVENLIK_TAMPONU) {
        $sonuc = ['moderate_risk', '⚖️ Bu harcama sizi eksiye düşürmüyor ancak ay sonu güvenlik tamponunuzu kritik seviyeye (' . para($enDusuk, 2)
            . ' ₺) çekiyor. Beklenmedik bir acil gider durumunda zorlanabilirsiniz.'];
    } else {
        $sonuc = ['low_risk', '✅ Bütçeniz bu harcamayı rahatlıkla kaldırıyor! Ay sonu bakiyeniz ' . para($son, 2) . ' ₺ olarak pozitif kalmaya devam ediyor.'];
    }
    return [
        'scenario_title' => $baslik, 'amount' => $tutar, 'installment_count' => $taksit, 'monthly_installment_impact' => $aylik,
        'current_end_of_month_balance' => $mevcutSon, 'projected_end_of_month_balance' => $son, 'net_difference' => round($son - $mevcutSon, 2),
        'will_enter_deficit' => $acik !== null, 'deficit_day' => $acik['date'] ?? null, 'deficit_amount' => $acik ? -$acik['projected_balance'] : null,
        'lowest_balance' => $enDusuk, 'lowest_balance_day' => $dip['date'], 'financial_impact_grade' => $sonuc[0], 'recommendation' => $sonuc[1],
        'timeline_base' => $mevcut, 'timeline_whatif' => $yeni,
    ];
}
