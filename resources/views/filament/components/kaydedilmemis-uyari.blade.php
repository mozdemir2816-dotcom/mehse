{{--
    [UX3] Uzun İSG formlarında kaydedilmemiş değişiklik koruması (dirty-form guard).
    Arama / filtre / firma seçici alanlarını yok sayar; yalnızca form içi veri düzenlemesinde
    aktif olur, kaydet / çıktı / gezinme sonrası otomatik sıfırlanır.
--}}
<div id="mehse-dirty-pill"
     style="display:none;position:fixed;left:1rem;bottom:1rem;z-index:45;align-items:center;gap:.45rem;background:var(--mt-uyari-zemin, #FEF3C7);color:var(--mt-uyari-koyu, #92400E);border:1px solid var(--mt-uyari-parlak, #F59E0B);border-radius:999px;padding:.35rem .8rem;font-size:.78rem;font-weight:600;box-shadow:0 4px 14px rgba(15,23,42,.12)"
     role="status"
     aria-live="polite">
    <span style="width:8px;height:8px;border-radius:50%;background:var(--mt-uyari, #D97706);display:inline-block"></span>
    <span>Kaydedilmemiş değişiklikler var</span>
</div>
<script>
(function () {
    if (window.__mehseDirtyGuardKuruldu) return;
    window.__mehseDirtyGuardKuruldu = true;

    var FORM_SAYFALARI = [
        'risk-sihirbazi', 'acil-durum-plani', 'tatbikat-tutanagi', 'kurul-toplantisi',
        'is-kazasi', 'olay-kayitlari', 'saha-denetimi', 'dof-olustur',
        'egitim-katilim', 'sertifika', 'muayene-formu', 'ise-donus-belgesi',
        'meslek-hastaligi', 'is-izin-formu', 'tespit-oneri-defteri', 'talimat-olustur',
        'ceza-teblig', 'saglik-guvenlik-plani', 'yillik-calisma-plani',
        'yillik-egitim-plani', 'yillik-degerlendirme', 'calisan-temsilcisi-secimi',
        'atama-yazilari', 'kkd-formu'
    ];

    var kirli = false;

    function formSayfasiMi() {
        var yol = window.location.pathname || '';
        for (var i = 0; i < FORM_SAYFALARI.length; i++) {
            if (yol.indexOf('/' + FORM_SAYFALARI[i]) !== -1) return true;
        }
        return false;
    }

    function gostergeGuncelle() {
        var rozet = document.getElementById('mehse-dirty-pill');
        if (!rozet) return;
        rozet.style.display = (kirli && formSayfasiMi()) ? 'inline-flex' : 'none';
    }

    window.mehseFormTemizle = function () {
        kirli = false;
        gostergeGuncelle();
    };

    function haricAlanMi(el) {
        if (!el || !el.tagName) return true;
        var tag = el.tagName.toLowerCase();
        if (tag !== 'input' && tag !== 'textarea' && tag !== 'select') return true;
        if (el.type === 'search' || el.type === 'hidden') return true;
        if (el.closest('.fi-topbar, .fi-sidebar, .fi-modal, [data-no-dirty]')) return true;

        var attrs = '';
        for (var i = 0; i < el.attributes.length; i++) {
            var a = el.attributes[i];
            if (a.name.indexOf('wire:model') === 0 || a.name === 'name' || a.name === 'id') {
                attrs += ' ' + a.value.toLowerCase();
            }
        }
        return /(arama|filtre|filter|search|firmaid|sekme|gorunum|tab|siralama|yil\b|donem)/.test(attrs);
    }

    function veriDegisti(e) {
        if (!formSayfasiMi()) return;
        var el = e.target;
        if (!el || !el.closest || !el.closest('.fi-page')) return;
        if (haricAlanMi(el)) return;
        kirli = true;
        gostergeGuncelle();
    }

    document.addEventListener('input', veriDegisti, true);
    document.addEventListener('change', veriDegisti, true);

    document.addEventListener('submit', function () {
        window.mehseFormTemizle();
    }, true);

    // Kaydet / Tamamla / PDF / Word aksiyon düğmesine basılınca formu temizle.
    document.addEventListener('click', function (e) {
        if (!kirli) return;
        var btn = e.target && e.target.closest ? e.target.closest('button, [role="button"]') : null;
        if (btn) {
            var metin = (btn.textContent || '').toLowerCase();
            if (/(kaydet|tamamla|güncelle|pdf|word|excel|zip|indir)/.test(metin)) {
                window.mehseFormTemizle();
                return;
            }
        }

        // Sidebar / sekme / üst menü bağlantılarında kullanıcıyı uyar.
        var link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
        if (!link) return;
        if (link.target === '_blank' || link.hasAttribute('download')) return;
        var href = link.getAttribute('href') || '';
        if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
        if (!formSayfasiMi()) return;

        if (!window.confirm('Kaydedilmemiş değişiklikleriniz var. Sayfadan ayrılmak istediğinize emin misiniz?')) {
            e.preventDefault();
            e.stopPropagation();
        } else {
            window.mehseFormTemizle();
        }
    }, true);

    window.addEventListener('beforeunload', function (e) {
        if (!kirli || !formSayfasiMi()) return;
        e.preventDefault();
        e.returnValue = '';
    });

    document.addEventListener('livewire:navigated', function () {
        window.mehseFormTemizle();
    });
})();
</script>
