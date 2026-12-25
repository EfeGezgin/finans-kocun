// localStorage ile kullanıcı tercihleri: işlem filtresi ve son açık sekme.
// Uygulama yeniden açıldığında ikisi de okunup arayüze uygulanır.
// Şifre veya giriş yetkisi burada saklanmaz; giriş durumu PHP session'dadır.

// 1) Kayıtlı filtreyi oku ve seçim kutusuna uygula (veriler yüklenmeden önce)
const filtreKutusu = document.getElementById('trans-filter-type');
const kayitliFiltre = localStorage.getItem('fk_filtre');
if (['expense', 'income'].includes(kayitliFiltre)) {
  filtreKutusu.value = kayitliFiltre;
}
filtreKutusu.addEventListener('change', () => localStorage.setItem('fk_filtre', filtreKutusu.value));

// 2) Son açık sekmeyi hatırla
const asilSwitchTab = switchTab;
switchTab = function (sekme) {
  localStorage.setItem('fk_son_sekme', sekme);
  return asilSwitchTab(sekme);
};
const sonSekme = localStorage.getItem('fk_son_sekme');
if (sonSekme && sonSekme !== 'admin' && document.getElementById('tab-' + sonSekme)) {
  document.addEventListener('DOMContentLoaded', () => asilSwitchTab(sonSekme));
}
