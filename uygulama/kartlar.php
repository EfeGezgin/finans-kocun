<?php
// Kredi kartları, geçmiş ekstreler ve krediler.

// "Her ayın 20'si" bir sonraki hangi tarihe denk geliyor? [kalan gün, "20 Ocak 2027"]
function sonrakiGun($gun)
{
    $bugun = bugun();
    $gun = min($gun, 28);
    $hedef = $bugun->setDate((int)$bugun->format('Y'), (int)$bugun->format('n'), $gun);
    if ($hedef < $bugun) {
        $hedef = $hedef->modify('+1 month');
    }
    return [$bugun->diff($hedef)->days, tarihYaz($hedef)];
}

// Kartın ödenmemiş geçmiş ekstrelerinin toplamı
function odenmemisEkstre($kartId)
{
    $toplam = 0.0;
    foreach (kayitlar('credit_card_statements', ['credit_card_id' => $kartId]) as $e) {
        $toplam += $e['status'] !== 'paid' ? $e['remaining_debt'] : 0;
    }
    return $toplam;
}

function kartlariGetir($uid)
{
    $kartlar = kayitlar('credit_cards', ['user_id' => $uid]);
    usort($kartlar, fn($a, $b) => $b['current_debt'] <=> $a['current_debt']);
    foreach ($kartlar as &$k) {
        $gecmis = odenmemisEkstre($k['id']);
        $toplam = round($k['statement_debt'] + $k['current_debt'] + $k['installment_debt'] + $gecmis, 2);
        $asgariEsas = $k['statement_debt'] > 0 ? $k['statement_debt'] : $k['current_debt'] + $gecmis;
        list($k['days_until_due'], $k['due_date_str']) = sonrakiGun($k['due_day']);
        list($k['days_until_cutoff'], $k['cutoff_date_str']) = sonrakiGun($k['cutoff_day']);
        $k['total_debt_load'] = $toplam;
        $k['available_limit'] = round(max(0, $k['total_limit'] - $toplam), 2);
        $k['utilization_rate'] = $k['total_limit'] > 0 ? round($toplam / $k['total_limit'] * 100, 1) : 0;
        $k['min_payment_amount'] = round($asgariEsas * $k['min_payment_rate'], 2);
        $k['urgency_level'] = $k['days_until_due'] <= 3 ? 'due_urgent' : ($k['days_until_due'] <= 7 ? 'due_soon' : 'normal');
        $k['unpaid_past_statements_total'] = round($gecmis, 2);
    }
    return $kartlar;
}

function kartBul($id, $uid)
{
    $k = bul('credit_cards', ['id' => $id, 'user_id' => $uid]);
    if (!$k) {
        hata(404, 'Kredi kartı bulunamadı');
    }
    return $k;
}

function kartEkle($g, $uid)
{
    $id = ekle('credit_cards', [
        'user_id' => $uid,
        'bank_name' => metinAl($g, 'bank_name', 'Banka', 60),
        'bank_code' => metinAl($g, 'bank_code', 'Banka kodu', 30, 'other'),
        'card_name' => metinAl($g, 'card_name', 'Kart adı', 60),
        'total_limit' => sayiAl($g, 'total_limit', 'Kart limiti', 0, true),
        'current_debt' => sayiAl($g, 'current_debt', 'Dönem içi borç', 0, false, 0.0),
        'statement_debt' => sayiAl($g, 'statement_debt', 'Ekstre borcu', 0, false, 0.0),
        'installment_debt' => sayiAl($g, 'installment_debt', 'Taksit borcu', 0, false, 0.0),
        'cutoff_day' => tamSayiAl($g, 'cutoff_day', 'Hesap kesim günü', 1, 31),
        'due_day' => tamSayiAl($g, 'due_day', 'Son ödeme günü', 1, 31),
        'color' => '#6366f1',
    ]);
    foreach (kartlariGetir($uid) as $k) {
        if ($k['id'] === $id) {
            return $k;
        }
    }
}

// Yalnızca gönderilen alanları günceller
function kartGuncelle($id, $g, $uid)
{
    kartBul($id, $uid);
    $alanlar = ['total_limit' => 'Kart limiti', 'statement_debt' => 'Ekstre borcu', 'current_debt' => 'Dönem içi borç',
                'installment_debt' => 'Taksit borcu', 'min_payment_rate' => 'Asgari ödeme oranı', 'interest_rate' => 'Faiz oranı'];
    $yeni = [];
    foreach ($alanlar as $alan => $etiket) {
        if (isset($g[$alan])) {
            $yeni[$alan] = sayiAl($g, $alan, $etiket, 0, $alan === 'total_limit');
        }
    }
    if (!$yeni) {
        hata(400, 'Güncellenecek bir değer gönderilmedi.');
    }
    guncelle('credit_cards', ['id' => $id, 'user_id' => $uid], $yeni);
    return ['success' => true, 'card_id' => $id];
}

function kartOzeti($uid)
{
    $kartlar = kartlariGetir($uid);
    $t = function ($alan) use ($kartlar) {
        return array_sum(array_column($kartlar, $alan));
    };
    $limit = $t('total_limit');
    $borc = round($t('statement_debt') + $t('current_debt') + $t('installment_debt') + $t('unpaid_past_statements_total'), 2);
    $faizeKalan = 0;
    foreach ($kartlar as $k) {
        $faizeKalan += max(0, $k['statement_debt'] - $k['min_payment_amount']);
    }
    return [
        'total_limits_all_cards' => round($limit, 2),
        'total_statement_debt_all' => round($t('statement_debt'), 2),
        'total_current_debt_all' => round($t('current_debt'), 2),
        'total_installment_debt_all' => round($t('installment_debt'), 2),
        'total_combined_debt' => $borc,
        'total_available_limit_all' => round(max(0, $limit - $borc), 2),
        'overall_utilization_rate' => $limit > 0 ? round($borc / $limit * 100, 1) : 0,
        'total_past_unpaid_debt' => round($t('unpaid_past_statements_total'), 2),
        'estimated_monthly_interest_load' => round($faizeKalan * 0.0425, 2),
    ];
}

// ---------------- EKSTRELER ----------------

function ekstreleriGetir($kartId, $uid)
{
    $kart = kartBul($kartId, $uid);
    $liste = array_reverse(kayitlar('credit_card_statements', ['credit_card_id' => $kartId, 'user_id' => $uid])); // En yeni üstte
    foreach ($liste as &$e) {
        $e += ['card_name' => $kart['card_name'], 'bank_name' => $kart['bank_name']];
        $e['estimated_interest'] = round($e['remaining_debt'] * $e['interest_rate'] / 100, 2);
    }
    return $liste;
}

function ekstreEkle($kartId, $g, $uid)
{
    kartBul($kartId, $uid); // Başkasının kartına ekstre eklenemez
    $tutar = sayiAl($g, 'statement_amount', 'Ekstre tutarı', 0, true);
    $odenen = sayiAl($g, 'paid_amount', 'Ödenen tutar', 0, false, 0.0);
    if ($odenen > $tutar) {
        hata(400, 'Ödenen tutar ekstre tutarından büyük olamaz.');
    }
    $kalan = $tutar - $odenen;
    ekle('credit_card_statements', [
        'credit_card_id' => $kartId, 'user_id' => $uid,
        'period' => metinAl($g, 'period', 'Dönem', 40),
        'statement_date' => tarihAl($g, 'statement_date', 'Ekstre tarihi', false),
        'due_date' => tarihAl($g, 'due_date', 'Son ödeme tarihi', false),
        'statement_amount' => $tutar,
        'min_payment_amount' => sayiAl($g, 'min_payment_amount', 'Asgari tutar', 0, false, round($tutar * 0.20, 2)),
        'paid_amount' => $odenen, 'remaining_debt' => $kalan,
        'interest_rate' => sayiAl($g, 'interest_rate', 'Faiz oranı', 0, false, 4.25),
        'status' => $kalan <= 0 ? 'paid' : ($odenen > 0 ? 'partially_paid' : 'unpaid'),
    ]);
    return ekstreleriGetir($kartId, $uid)[0];
}

// ---------------- KREDİLER ----------------

function kredileriGetir($uid)
{
    $liste = kayitlar('loans', ['user_id' => $uid]);
    usort($liste, fn($a, $b) => $b['remaining_installments'] <=> $a['remaining_installments']);
    foreach ($liste as &$k) {
        $bitis = new DateTimeImmutable('first day of this month +' . $k['remaining_installments'] . ' months');
        list($k['days_until_due'], $k['due_date_str']) = sonrakiGun($k['due_day']);
        $k['remaining_principal'] = round($k['remaining_installments'] * $k['monthly_installment'], 2);
        $k['paid_installments'] = max(0, $k['total_installments'] - $k['remaining_installments']);
        $k['end_date_estimate'] = AYLAR[(int)$bitis->format('n')] . ' ' . $bitis->format('Y');
    }
    return $liste;
}

function krediEkle($g, $uid)
{
    $toplam = tamSayiAl($g, 'total_installments', 'Toplam taksit sayısı', 1, 480);
    $id = ekle('loans', [
        'user_id' => $uid,
        'bank_name' => metinAl($g, 'bank_name', 'Banka', 60),
        'loan_title' => metinAl($g, 'loan_title', 'Kredi adı', 60),
        'total_amount' => sayiAl($g, 'total_amount', 'Kredi tutarı', 0, true),
        'monthly_installment' => sayiAl($g, 'monthly_installment', 'Aylık taksit', 0, true),
        'remaining_installments' => tamSayiAl($g, 'remaining_installments', 'Kalan taksit sayısı', 0, $toplam),
        'total_installments' => $toplam,
        'due_day' => tamSayiAl($g, 'due_day', 'Ödeme günü', 1, 31),
        'interest_rate' => sayiAl($g, 'interest_rate', 'Faiz oranı', 0, false, 0.0),
        'color' => '#f59e0b',
    ]);
    foreach (kredileriGetir($uid) as $k) {
        if ($k['id'] === $id) {
            return $k;
        }
    }
}
