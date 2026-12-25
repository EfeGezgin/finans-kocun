# Finans Koçun – Akıllı Kişisel Finans Asistanı (PHP)

İzmir Ekonomi Üniversitesi – İnternet Programcılığı II. Finans Koçun projesinin PHP sürümüdür: arayüz aynıdır,
Python/FastAPI ile yazılmış sunucu tarafı framework kullanmadan PHP'ye taşınmıştır.

**Amaç:** Hesap, kart, kredi, gelir ve giderleri tek yerde toplamak ve "ay sonunu çıkarabilecek miyim?" sorusunu yanıtlamak.

## Çalışan özellikler

- Kayıt ol, giriş, çıkış; her kullanıcı yalnızca kendi verisini görür
- Gelir ve gider: ekleme, listeleme, **düzenleme**, silme, türe göre filtreleme (hesap bakiyesi ve kart borcu kendiliğinden güncellenir)
- Banka hesapları, kredi kartları, geçmiş ekstreler, krediler, düzenli ödemeler
- Net değer özeti, aylık karşılaştırma ve kategori grafiği
- 30 günlük nakit akış simülasyonu, "Ne olur eğer?" senaryosu, ödeme takvimi
- Akıllı algılama: "Kahveye 120 lira verdim" cümlesinden kayıt
- Kategori bütçeleri, abonelik avcısı, harcama psikolojisi, kişisel enflasyon
- Finans koçu ve finansal sağlık puanı
- Yönetici paneli, paketler (deneme amaçlıdır, gerçek ödeme almaz), PWA kurulumu, QR kod

## Kurulum (XAMPP)

1. `finans-kocun` klasörünü `C:\xampp\htdocs\` içine kopyalayın.
2. XAMPP Control Panel'den **Apache**'yi başlatın (MySQL gerekmez).
3. **http://localhost/finans-kocun/** adresini açın (8080 portunda: `http://localhost:8080/finans-kocun/`).

**MAMP:** `/Applications/MAMP/htdocs/` içine kopyalayın, `http://localhost:8888/finans-kocun/` adresini açın.

Sayfa açılmazsa `kurulum_kontrol.php` eksik PHP eklentisini gösterir. Simgeler, yazı tipi ve grafikler internetten
yüklenir (Tailwind, Lucide, Chart.js); sunum bilgisayarında internet olmalıdır.

## Deneme hesabı

Yalnızca bu projeye aittir, verileri sentetiktir. İlk açılışta otomatik oluşturulur.

| E-posta | Şifre |
|---|---|
| `demo@finanskocun.com` | `demo123` |

## Veri

Kalıcı veri `veri/` klasöründeki JSON dosyalarındadır; okuma ve yazmayı PHP yapar (`uygulama/veri.php`). Veritabanı kurulumu
gerekmez, dosyalar deneme hesabıyla birlikte ilk açılışta oluşur.

| Dosya | İçerik |
|---|---|
| `users.json` | Kullanıcılar ve parola hash'leri |
| `transactions.json` | Gelir ve gider kayıtları |
| `accounts.json`, `credit_cards.json`, `loans.json` | Hesaplar, kredi kartları, krediler |
| `credit_card_statements.json`, `recurring_items.json` | Geçmiş ekstreler, düzenli ödemeler |
| `category_budgets.json`, `ai_chat_history.json`, `notifications.json` | Bütçeler, koç sohbeti, bildirimler |

Her dosya `{ "son_id": 12, "kayitlar": [ ... ] }` biçimindedir. Her kaydın değişmeyen bir `id`'si vardır; `son_id` sayesinde
silinen kaydın id'si yeniden kullanılmaz. Dosya bozulursa uygulama hata gösterir, üzerine boş liste yazmaz.
`veri/` ve `uygulama/` klasörlerine tarayıcıdan erişim `.htaccess` ile kapalıdır.

## Ders koşulları nerede karşılanıyor?

| Koşul | Yer |
|---|---|
| CRUD | `uygulama/islemler.php`: `islemEkle`, `islemleriGetir`, `islemGuncelle`, `islemSil` |
| Kalıcı veri | `uygulama/veri.php` (JSON dosyaları): `jsonOku`, `ekle`, `guncelle`, `sil` |
| Parola hashleme | `uygulama/kimlik.php`: `password_hash`, `password_verify` |
| Oturum kontrolü ve çıkış | `uygulama/kimlik.php`: `girisZorunlu`, `cikisYap`; her adresin yetkisi `api/index.php` tablosunda |
| localStorage tercihi | `static/tercih.js`: işlem filtresi ve son açık sekme yeniden açılışta uygulanır |
| PHP doğrulama | `uygulama/yardimci.php`: `metinAl`, `sayiAl`, `secimAl`, `tarihAl` |
| Mesajlar | Başarı ve hata bildirimleri, boş liste ve "Uygun kayıt bulunamadı" (`static/app.js`) |

## Bir istek nasıl çalışır?

`static/app.js` → `fetch('api/transactions')` → `.htaccess` → `api/index.php` (yetki kontrolü) → `uygulama/islemler.php`
(doğrulama) → `uygulama/veri.php` → `veri/transactions.json` → cevap → ekrandaki tablo

| Dosya | Görevi |
|---|---|
| `index.html`, `static/` | Arayüz |
| `api/index.php` | Bütün adreslerin listesi ve yetkileri |
| `uygulama/hesaplar.php`, `kartlar.php`, `islemler.php` | Hesap, kart/ekstre/kredi ve işlem kayıtları |
| `uygulama/simulasyon.php`, `analiz.php`, `koc.php` | Hesaplamalar ve koç |
| `uygulama/metin_cozucu.php` | Cümleden kayıt çıkarma |
| `uygulama/yonetim.php`, `cihaz.php`, `qr.php` | Yönetici paneli, cihaza kurulum, QR kod |

## localStorage

`fk_filtre` (işlem filtresi) ve `fk_son_sekme` (son sekme) tercihleri saklanır. Ayrıca çevrimdışı kullanım için son veriler
önbelleğe alınır ve çıkışta silinir. `smartfin_token` yalnızca "php-session" yazısını tutar; yetki vermez.
Şifre, hash veya oturum anahtarı saklanmaz.

## İsteğe bağlı ayarlar

`uygulama/gizli.php` dosyası oluşturulabilir (`.gitignore` içindedir, GitHub'a yüklenmez):

```php
<?php return [
    'YONETICI_EPOSTA' => 'bu adresle kayıt olan hesap yönetici olur',
    'OPENAI_API_KEY' => 'yapay zekâ koçu',
];
```


## İnternette yayınlama (isteğe bağlı)

`Dockerfile`, uygulamayı Render gibi PHP çalıştıran bir sunucuda açmak içindir; XAMPP'ta kullanılmaz. Ücretsiz sunucu yeniden
başladığında JSON dosyaları başlangıç haline döner. `AKTARIM_DOSYASI` ayarı verilirse önceki sürümün kayıtları da yüklenir.

## Bilinen eksikler

- Parola sıfırlama yoktur.
- Döviz kurları, kategori artış oranları ve "resmi TÜFE" sabit örnek değerlerdir, internetten güncellenmez.
