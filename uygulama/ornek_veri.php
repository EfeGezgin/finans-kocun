<?php
// İlk açılışta yalnızca bu projeye ait deneme hesabını sentetik verilerle oluşturur.
// E-posta: demo@finanskocun.com   Şifre: demo123

function denemeHesabiKur()
{
    $u = ekle('users', ['email' => 'demo@finanskocun.com', 'password_hash' => password_hash('demo123', PASSWORD_DEFAULT), 'full_name' => 'Deneme Kullanıcısı']);

    $hesap = [];
    foreach ([
        ['Vadesiz TL', 'bank_checking', 'TRY', 38500, 1, 1, 'Garanti BBVA', 'garanti', '#059669', 'landmark'],
        ['Maaş Hesabı', 'bank_checking', 'TRY', 14800, 1, 1, 'Türkiye İş Bankası', 'isbank', '#1d4ed8', 'landmark'],
        ['Döviz Hesabı', 'foreign_currency', 'USD', 850, 35.20, 0, 'Yapı Kredi', 'yapikredi', '#8b5cf6', 'dollar-sign'],
        ['Nakit Cüzdan', 'cash', 'TRY', 2400, 1, 1, 'Cüzdan', 'other', '#06b6d4', 'wallet'],
    ] as $h) {
        $hesap[] = ekle('accounts', array_combine(['name', 'type', 'currency', 'balance', 'exchange_rate', 'is_active_cash', 'bank_name', 'bank_code', 'color', 'icon'], $h) + ['user_id' => $u]);
    }
    $kart = [];
    foreach ([
        ['Garanti BBVA', 'garanti', 'Bonus Platinum', 90000, 6400, 11200, 4500, 10, 20, '#10b981'],
        ['Yapı Kredi', 'yapikredi', 'World Gold', 65000, 2300, 5400, 0, 18, 28, '#8b5cf6'],
    ] as $k) {
        $kart[] = ekle('credit_cards', array_combine(['bank_name', 'bank_code', 'card_name', 'total_limit', 'current_debt', 'statement_debt', 'installment_debt', 'cutoff_day', 'due_day', 'color'], $k) + ['user_id' => $u]);
    }
    ekle('loans', ['user_id' => $u, 'bank_name' => 'Akbank', 'loan_title' => 'İhtiyaç Kredisi', 'total_amount' => 150000, 'monthly_installment' => 6450,
        'remaining_installments' => 14, 'total_installments' => 24, 'due_day' => 15, 'interest_rate' => 3.89, 'color' => '#ef4444']);
    foreach ([
        ['Maaş', 'income', 'Maaş & Gelir', 62000, 1], ['Ev Kirası', 'expense', 'Kira & Konut', 18000, 5],
        ['Superonline İnternet', 'expense', 'Faturalar & Abonelikler', 480, 12], ['Netflix', 'expense', 'Faturalar & Abonelikler', 230, 17],
    ] as $d) {
        ekle('recurring_items', array_combine(['title', 'type', 'category', 'amount', 'day_of_month'], $d) + ['user_id' => $u]);
    }
    // [kaç gün önce, tür, kategori, tutar, açıklama, yöntem, hesap/kart sırası, neden]
    foreach ([
        [1, 'expense', 'Market & Gıda', 620, 'Haftalık market alışverişi', 'credit_card', 0, 'essential'],
        [2, 'expense', 'Yeme & İçme', 450, 'Arkadaşlarla yemek', 'credit_card', 0, 'social'],
        [3, 'expense', 'Ulaşım & Yakıt', 1250, 'Benzin', 'credit_card', 1, 'essential'],
        [5, 'expense', 'Giyim & Alışveriş', 1400, 'Kışlık mont', 'credit_card', 1, 'impulsive'],
        [7, 'expense', 'Market & Gıda', 480, 'Manav ve kasap', 'account', 0, 'essential'],
        [9, 'expense', 'Eğlence & Sosyal', 350, 'Sinema', 'account', 0, 'reward'],
        [11, 'expense', 'Sağlık & Bakım', 320, 'Eczane', 'cash', 3, 'essential'],
        [14, 'income', 'Yatırım & Ek Gelir', 4500, 'Serbest çalışma ödemesi', 'account', 0, 'essential'],
        [33, 'expense', 'Market & Gıda', 1450, 'Geçen ay market', 'account', 0, 'essential'],
        [36, 'expense', 'Yeme & İçme', 900, 'Geçen ay restoran', 'credit_card', 0, 'social'],
        [40, 'expense', 'Faturalar & Abonelikler', 780, 'Elektrik faturası', 'account', 0, 'essential'],
    ] as $t) {
        ekle('transactions', ['user_id' => $u, 'date' => date('Y-m-d', strtotime("-{$t[0]} days")), 'type' => $t[1], 'category' => $t[2], 'amount' => $t[3],
            'description' => $t[4], 'payment_method' => $t[5], 'emotion_tag' => $t[7],
            'account_id' => $t[5] === 'credit_card' ? null : $hesap[$t[6]], 'credit_card_id' => $t[5] === 'credit_card' ? $kart[$t[6]] : null]);
    }
    foreach ([['Market & Gıda', 3000], ['Yeme & İçme', 1500], ['Giyim & Alışveriş', 1200]] as $b) {
        ekle('category_budgets', ['user_id' => $u, 'category' => $b[0], 'monthly_limit' => $b[1]]);
    }
}
