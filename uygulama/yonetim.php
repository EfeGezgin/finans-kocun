<?php
// Yönetici paneli.

function yonetimOzeti()
{
    $varlik = $kartBorcu = $krediBorcu = 0.0;
    foreach (kayitlar('accounts') as $h) {
        $varlik += $h['balance'] * $h['exchange_rate'];
    }
    foreach (kayitlar('credit_cards') as $k) {
        $kartBorcu += $k['current_debt'] + $k['statement_debt'] + $k['installment_debt'];
    }
    foreach (kayitlar('loans') as $k) {
        $krediBorcu += $k['monthly_installment'] * $k['remaining_installments'];
    }
    return [
        'total_users' => count(kayitlar('users')),
        'total_accounts' => count(kayitlar('accounts')), 'total_cards' => count(kayitlar('credit_cards')), 'total_loans' => count(kayitlar('loans')),
        'total_system_assets_try' => round($varlik, 2), 'total_system_card_debt_try' => round($kartBorcu, 2),
        'total_system_loan_debt_try' => round($krediBorcu, 2), 'total_system_net_worth_try' => round($varlik - $kartBorcu - $krediBorcu, 2),
    ];
}

function kullaniciOzeti($u)
{
    $n = netVarlik($u['id']);
    $adet = function ($tablo) use ($u) {
        return count(kayitlar($tablo, ['user_id' => $u['id']]));
    };
    return ['id' => $u['id'], 'email' => $u['email'], 'full_name' => $u['full_name'], 'is_admin' => (bool)$u['is_admin'], 'created_at' => $u['created_at'],
        'accounts_count' => $adet('accounts'), 'cards_count' => $adet('credit_cards'), 'loans_count' => $adet('loans'),
        'total_assets_try' => round($n['total_liquid_cash_try'] + $n['total_investment_try'], 2), 'total_debt_try' => $n['total_liabilities_try'], 'net_worth_try' => $n['total_net_worth_try']];
}

function kullanicilariListele()
{
    $liste = kayitlar('users');
    usort($liste, fn($a, $b) => $b['is_admin'] <=> $a['is_admin'] ?: $a['id'] <=> $b['id']); // Yöneticiler üstte
    return array_map('kullaniciOzeti', $liste);
}

function kullaniciDetayi($id)
{
    $u = bul('users', ['id' => $id]);
    if (!$u) {
        hata(404, 'Kullanıcı bulunamadı');
    }
    return ['user' => kullaniciOzeti($u), 'accounts' => hesaplariGetir($id), 'credit_cards' => kartlariGetir($id),
            'loans' => kredileriGetir($id), 'transactions' => islemleriGetir($id)];
}

// Kullanıcının diğer dosyalardaki bütün verileri de silinir
function kullaniciSil($id, $yonetici)
{
    if ($id === $yonetici['id']) {
        hata(400, 'Kendi yönetici hesabınızı silemezsiniz.');
    }
    toplu(function () use ($id) {
        if (sil('users', ['id' => $id]) === 0) {
            hata(404, 'Kullanıcı bulunamadı');
        }
        foreach (array_keys(TABLOLAR) as $tablo) {
            if ($tablo !== 'users') {
                sil($tablo, ['user_id' => $id]);
            }
        }
    });
    return ['success' => true, 'deleted_user_id' => $id];
}
