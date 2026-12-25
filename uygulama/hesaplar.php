<?php
// Banka hesapları ve net varlık.

function hesaplariGetir($uid)
{
    $liste = kayitlar('accounts', ['user_id' => $uid]);
    // Önce nakit hesaplar, sonra TL karşılığı yüksek olan
    usort($liste, fn($a, $b) => [$b['is_active_cash'], $b['balance'] * $b['exchange_rate']] <=> [$a['is_active_cash'], $a['balance'] * $a['exchange_rate']]);
    foreach ($liste as &$h) {
        $h['balance_try'] = round($h['balance'] * $h['exchange_rate'], 2);
    }
    return $liste;
}

function hesapEkle($g, $uid)
{
    $birim = secimAl($g, 'currency', 'Para birimi', array_keys(KURLAR), 'TRY');
    $id = ekle('accounts', [
        'user_id' => $uid,
        'name' => metinAl($g, 'name', 'Hesap adı', 60),
        'type' => secimAl($g, 'type', 'Hesap türü', HESAP_TURLERI),
        'currency' => $birim,
        'balance' => sayiAl($g, 'balance', 'Bakiye', -1000000000),
        // Kur verilmezse para biriminin varsayılan kuru kullanılır
        'exchange_rate' => sayiAl($g, 'exchange_rate', 'Kur', 0, true, KURLAR[$birim]),
        'is_active_cash' => empty($g['is_active_cash']) ? 0 : 1,
        'bank_name' => metinAl($g, 'bank_name', 'Banka', 60, 'Banka'),
        'bank_code' => metinAl($g, 'bank_code', 'Banka kodu', 30, 'other'),
        'color' => '#10b981',
        'icon' => 'wallet',
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
    foreach (hesaplariGetir($uid) as $h) {
        if ($h['id'] === $id) {
            return $h;
        }
    }
}

function bakiyeGuncelle($id, $g, $uid)
{
    $yeni = sayiAl($g, 'new_balance', 'Bakiye', -1000000000);
    if (guncelle('accounts', ['id' => $id, 'user_id' => $uid], ['balance' => $yeni, 'updated_at' => date('Y-m-d H:i:s')]) === 0) {
        hata(404, 'Hesap bulunamadı');
    }
    return ['success' => true, 'account_id' => $id, 'new_balance' => $yeni];
}

function netVarlik($uid)
{
    $nakit = $yatirim = 0.0;
    $turler = [];
    foreach (kayitlar('accounts', ['user_id' => $uid]) as $h) {
        $tl = $h['balance'] * $h['exchange_rate'];
        $turler[$h['type']] = round(($turler[$h['type']] ?? 0) + $tl, 2);
        if ($h['is_active_cash']) {
            $nakit += $tl;
        } else {
            $yatirim += $tl;
        }
    }
    $kart = $kredi = 0.0;
    foreach (kayitlar('credit_cards', ['user_id' => $uid]) as $k) {
        $kart += $k['current_debt'] + $k['statement_debt'] + $k['installment_debt'] + odenmemisEkstre($k['id']);
    }
    foreach (kayitlar('loans', ['user_id' => $uid]) as $k) {
        $kredi += $k['monthly_installment'] * $k['remaining_installments'];
    }
    return [
        'total_net_worth_try' => round($nakit + $yatirim - $kart - $kredi, 2),
        'total_liquid_cash_try' => round($nakit, 2),
        'total_investment_try' => round($yatirim, 2),
        'total_credit_debt_try' => round($kart, 2),
        'total_loan_debt_try' => round($kredi, 2),
        'total_liabilities_try' => round($kart + $kredi, 2),
        'accounts_by_type' => (object)$turler,
    ];
}
