{{--
    Sol menü arama kutusu (AdminPanelProvider SIDEBAR_NAV_START) — isgpratik'teki
    "Menüde ara...". Görünen menü maddelerini süzer; menüden gizlenip sekme
    şeridine taşınan sayfaları (App\Support\SayfaAileleri) ayrı sonuç olarak listeler.
--}}
@php
    $aktifFirma = \App\Support\KomutaFirma::oturumdaki();
    $firmaParam = $aktifFirma ? ['firma' => $aktifFirma] : [];

    $atolyeEkler = collect([
        [\App\Filament\Pages\FirmaAnasayfasi::class, 'Firma Anasayfası (Atölye)', 'Firma Çalışma Alanı'],
        [\App\Filament\Pages\FirmaCalisanlari::class, 'Firma Çalışan Listesi & Toplu Ekle', 'Firma Çalışma Alanı'],
        [\App\Filament\Pages\FirmaEkipmanlari::class, 'Firma Ekipman Listesi (EK-III & QR)', 'Firma Çalışma Alanı'],
        [\App\Filament\Pages\FirmaKimyasallari::class, 'Firma Kimyasal Envanteri (Katalog & GBF)', 'Firma Çalışma Alanı'],
        [\App\Filament\Pages\ErisimDefteri::class, 'KVKK Erişim Defteri', 'Firma Çalışma Alanı'],
        [\App\Filament\Pages\SivilSavunmaPlani::class, 'Sivil Savunma Planı (7126)', 'Acil Durum'],
        [\App\Filament\Pages\MadenIsg::class, 'Maden İSG (SGD / ÖFK / 7 Yönerge)', 'Sektörel İSG'],
        [\App\Filament\Pages\SaglikGuvenlikPlani::class, 'Yapı İşleri SGP', 'Sektörel İSG'],
    ])
        ->filter(fn (array $u) => class_exists($u[0]) && $u[0]::canAccess())
        ->map(fn (array $u) => [
            'etiket' => $u[1],
            'ust' => $u[2],
            'url' => $u[0]::getUrl($firmaParam),
        ]);

    $ekler = collect(\App\Support\SayfaAileleri::aileler())
        ->flatMap(function (array $uyeler) {
            [$anaSinif, $anaEtiket] = $uyeler[0];
            $ust = $anaSinif::getNavigationLabel();

            return collect($uyeler)->slice(1)
                ->filter(fn (array $u) => $u[0]::canAccess())
                ->map(fn (array $u) => [
                    'etiket' => $u[1],
                    'ust' => $ust,
                    'url' => is_subclass_of($u[0], \Filament\Resources\Resource::class) ? $u[0]::getUrl('index') : $u[0]::getUrl(),
                ]);
        })
        ->concat($atolyeEkler)
        ->values()
        ->all();
@endphp

<script>
    window.mehseMenuArama = window.mehseMenuArama || function (ekler) {
        const sade = (m) => (m || '').toLocaleLowerCase('tr')
            .replace(/ı/g, 'i').replace(/ş/g, 's').replace(/ğ/g, 'g')
            .replace(/ü/g, 'u').replace(/ö/g, 'o').replace(/ç/g, 'c').trim();

        // Eş anlamlı arama (denetim 07.12.2026): "msds" yazınca "Kimyasal" menüleri de bulunur.
        const esanlam = {
            msds: ['kimyasal', 'gbf'], gbf: ['kimyasal'], sds: ['kimyasal'],
            kkd: ['koruyucu', 'zimmet'], zimmet: ['kkd'],
            kaza: ['olay', 'kaza'], olay: ['kaza'],
            tatbikat: ['acil'], yangin: ['acil', 'yangin'], adep: ['acil'], ydr: ['acil'],
            risk: ['tehlike', 'risk'], dof: ['bulgu', 'dof'], bulgu: ['dof'],
            egitim: ['egitim', 'sertifika'], sertifika: ['egitim'],
            kurul: ['kurul', 'toplanti'], atama: ['atama', 'gorevlendirme'],
            muayene: ['saglik', 'muayene'], hekim: ['saglik'],
            periyodik: ['kontrol', 'olcum'], olcum: ['periyodik', 'ortam'],
            ek2: ['ek-2', 'ek 2', 'sinav', 'egitim'],
        };
        const eslesir = (metin, q) => {
            const m = sade(metin);
            return m.includes(q) || (esanlam[q] || []).some((a) => m.includes(a));
        };

        return {
            q: '',
            ekler,
            ekSonuclar: [],
            favoriler: [],
            init() {
                // Görsel temaya göre değişen menü yazı rengini kopyala (4 tema, ayrı CSS).
                const etiket = document.querySelector('.fi-sidebar-item-label');
                if (etiket) this.$root.style.color = getComputedStyle(etiket).color;

                try {
                    this.favoriler = JSON.parse(localStorage.getItem('mehse_menu_favoriler') || '[]');
                } catch (e) {
                    this.favoriler = [];
                }
                this.yildizlariBagla();

                // Menü sadeleştirmesinden (11.10.2026) önce kapatılan gruplar tarayıcıda
                // (collapsedGroups) kalırsa, artık kapatma düğmesi olmayan grubun maddeleri
                // görünmez olur ve açılamaz — yalnız daraltılabilir grupları hafızada tut.
                const sidebar = window.Alpine?.store('sidebar');
                if (sidebar && Array.isArray(sidebar.collapsedGroups)) {
                    const daraltilabilir = [...document.querySelectorAll('.fi-sidebar-group')]
                        .filter((g) => g.querySelector('.fi-sidebar-group-collapse-btn'))
                        .map((g) => g.dataset.groupLabel);
                    const temiz = sidebar.collapsedGroups.filter((g) => daraltilabilir.includes(g));
                    if (temiz.length !== sidebar.collapsedGroups.length) sidebar.collapsedGroups = temiz;

                    // Aktif sayfa hangi gruptaysa o grup her zaman otomatik açık kalır (6331 5-grup akordeon kuralı).
                    const aktifGrup = [...document.querySelectorAll('.fi-sidebar-group')]
                        .find((g) => g.classList.contains('fi-active') || g.querySelector('.fi-sidebar-item.fi-active'));
                    const aktif = aktifGrup?.dataset.groupLabel;
                    if (aktif && sidebar.groupIsCollapsed(aktif)) {
                        sidebar.collapsedGroups = sidebar.collapsedGroups.filter((g) => g !== aktif);
                    }
                    sidebar.__mehseBaslatildi = true;
                }

                // Mobil (390px) off-canvas menü backdrop tıklaması & ESC kesin kapatma
                if (!window.__mehseMobilSidebarDinleyici) {
                    window.__mehseMobilSidebarDinleyici = true;
                    document.addEventListener('click', (ev) => {
                        if (window.innerWidth >= 1024) return;
                        const sb = window.Alpine?.store('sidebar');
                        if (!sb?.isOpen) return;
                        if (ev.target.closest('.fi-sidebar-close-overlay')) {
                            sb.close();
                        }
                    }, true);
                    document.addEventListener('keydown', (ev) => {
                        if (ev.key === 'Escape' && window.innerWidth < 1024) {
                            const sb = window.Alpine?.store('sidebar');
                            if (sb?.isOpen) sb.close();
                        }
                    });
                }
            },
            filtrele() {
                const q = sade(this.q);
                const nav = this.$root.closest('.fi-sidebar-nav') || document;

                nav.querySelectorAll('.fi-sidebar-group').forEach((grup) => {
                    const grupEslesti = q !== '' && eslesir(grup.dataset.groupLabel, q);
                    const liste = grup.querySelector('.fi-sidebar-group-items');
                    let gorunen = 0;

                    grup.querySelectorAll('.fi-sidebar-item').forEach((madde) => {
                        const eslesti = q === '' || grupEslesti
                            || eslesir(madde.querySelector('.fi-sidebar-item-label')?.textContent, q);
                        madde.style.display = eslesti ? '' : 'none';
                        if (eslesti) gorunen++;
                    });

                    grup.style.display = q === '' || gorunen > 0 ? '' : 'none';

                    if (liste) {
                        // Kapalı grup (x-collapse: height 0 + overflow hidden) arama sürerken açılır;
                        // arama bitince kullanıcının kayıtlı aç/kapa durumuna döner.
                        const kapali = window.Alpine?.store('sidebar')?.groupIsCollapsed(grup.dataset.groupLabel);
                        if (q !== '') {
                            liste.hidden = false;
                            liste.style.display = '';
                            liste.style.height = 'auto';
                            liste.style.overflow = 'visible';
                        } else {
                            liste.style.removeProperty('overflow');
                            liste.style.height = kapali ? '0px' : 'auto';
                            liste.style.display = kapali ? 'none' : '';
                            liste.hidden = !! kapali;
                        }
                    }
                });

                this.ekSonuclar = q === '' ? [] : this.ekler.filter((e) => eslesir(e.etiket + ' ' + e.ust, q));
            },
            temizle() {
                this.q = '';
                this.filtrele();
            },
            favoriMi(url) {
                return this.favoriler.some((f) => f.url === url);
            },
            favoriToggle(url, etiket) {
                if (this.favoriMi(url)) {
                    this.favoriler = this.favoriler.filter((f) => f.url !== url);
                } else {
                    this.favoriler.push({ url, etiket });
                }
                try {
                    localStorage.setItem('mehse_menu_favoriler', JSON.stringify(this.favoriler));
                } catch (e) {}
                this.yildizlariGuncelle();
            },
            yildizlariBagla() {
                const nav = this.$root.closest('.fi-sidebar-nav') || document;
                nav.querySelectorAll('.fi-sidebar-item-btn').forEach((btn) => {
                    if (btn.querySelector('.mehse-fav-btn')) return;
                    const url = btn.getAttribute('href');
                    const etiket = btn.querySelector('.fi-sidebar-item-label')?.textContent?.trim();
                    if (!url || !etiket) return;
                    const star = document.createElement('span');
                    star.className = 'mehse-fav-btn';
                    star.dataset.favUrl = url;
                    star.title = 'Sık kullanılanlara ekle / çıkar';
                    star.addEventListener('click', (ev) => {
                        ev.preventDefault();
                        ev.stopPropagation();
                        this.favoriToggle(url, etiket);
                    });
                    btn.appendChild(star);
                });
                this.yildizlariGuncelle();
            },
            yildizlariGuncelle() {
                document.querySelectorAll('.mehse-fav-btn').forEach((star) => {
                    const secili = this.favoriMi(star.dataset.favUrl);
                    star.textContent = secili ? '★' : '☆';
                    star.classList.toggle('aktif', secili);
                });
            },
        };
    };
</script>

<div x-data="mehseMenuArama(@js($ekler))" x-show="$store.sidebar.isOpen" class="mehse-menu-arama">
    <div class="mehse-mobil-menu-ust">
        <span style="font-size:.76rem;font-weight:700;opacity:.85">Menü</span>
        <button
            type="button"
            class="mehse-mobil-menu-kapat"
            x-on:click="$store.sidebar.close()"
            aria-label="Menüyü Kapat"
        >✕ Kapat</button>
    </div>
    <input
        id="mehse-menu-arama"
        type="search"
        x-model="q"
        x-on:input="filtrele()"
        x-on:keydown.escape="temizle()"
        placeholder="Menüde ara…"
        aria-label="Menüde ara"
        autocomplete="off"
    >
    <ul x-show="ekSonuclar.length" x-cloak class="mehse-menu-arama-ek">
        <template x-for="e in ekSonuclar" :key="e.url">
            <li>
                <a :href="e.url">
                    <span x-text="e.etiket"></span>
                    <small x-text="e.ust"></small>
                </a>
            </li>
        </template>
    </ul>
    <div x-show="favoriler.length && !q" x-cloak class="mehse-menu-favoriler">
        <div class="mehse-menu-favoriler-baslik">★ Sık Kullanılanlar</div>
        <ul>
            <template x-for="f in favoriler" :key="f.url">
                <li>
                    <a :href="f.url" x-text="f.etiket"></a>
                    <button type="button" x-on:click.prevent="favoriToggle(f.url, f.etiket)" title="Kaldır">×</button>
                </li>
            </template>
        </ul>
    </div>
</div>

<style>
    .mehse-menu-favoriler { margin-top: .45rem; padding-top: .35rem; border-top: 1px solid color-mix(in srgb, var(--mehse-sb-metin, currentColor) 15%, transparent); }
    .mehse-menu-favoriler-baslik { font-size: .68rem; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; opacity: .75; margin-bottom: .25rem; color: var(--mt-uyari-parlak, #f59e0b); }
    .mehse-menu-favoriler ul { list-style: none; margin: 0; padding: 0; display: grid; gap: .15rem; }
    .mehse-menu-favoriler li { display: flex; align-items: center; justify-content: space-between; border-radius: .4rem; background: color-mix(in srgb, var(--mehse-sb-metin, currentColor) 7%, transparent); }
    .mehse-menu-favoriler a { flex: 1; padding: .3rem .55rem; font-size: .78rem; font-weight: 600; color: inherit; text-decoration: none; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .mehse-menu-favoriler button { background: none; border: none; color: inherit; opacity: .55; cursor: pointer; padding: .2rem .45rem; font-size: .85rem; }
    .mehse-menu-favoriler button:hover { opacity: 1; color: var(--mt-tehlike-parlak, #ef4444); }
    .mehse-fav-btn { margin-left: auto; font-size: .85rem; opacity: 0; transition: opacity .15s, color .15s; cursor: pointer; padding: 0 .2rem; color: inherit; }
    .fi-sidebar-item-btn:hover .mehse-fav-btn, .mehse-fav-btn.aktif { opacity: .85; }
    .mehse-fav-btn.aktif { color: var(--mt-uyari-parlak, #f59e0b); opacity: 1; }
    .mehse-menu-arama { padding: 0 .5rem .5rem; color: var(--mehse-sb-metin, #fff); }
    .mehse-menu-arama input {
        width: 100%; font-size: .8rem; padding: .42rem .65rem; border-radius: .5rem;
        color: var(--mehse-sb-metin, inherit);
        background: color-mix(in srgb, var(--mehse-sb-metin, currentColor) 9%, transparent);
        border: 1px solid color-mix(in srgb, var(--mehse-sb-metin, currentColor) 28%, transparent);
        outline: none;
    }
    .mehse-menu-arama input:focus { border-color: color-mix(in srgb, var(--mehse-sb-metin, currentColor) 65%, transparent); }
    .mehse-menu-arama input::placeholder { color: var(--mehse-sb-soluk, inherit); opacity: .9; }
    .mehse-menu-arama-ek { list-style: none; margin: .4rem 0 0; padding: 0; display: grid; gap: .15rem; }
    .mehse-menu-arama-ek a {
        display: flex; flex-direction: column; padding: .35rem .6rem; border-radius: .4rem;
        font-size: .8rem; color: inherit; text-decoration: none;
        background: color-mix(in srgb, currentColor 5%, transparent);
    }
    .mehse-menu-arama-ek a:hover, .mehse-menu-arama-ek a:focus-visible { background: color-mix(in srgb, currentColor 13%, transparent); }
    .mehse-menu-arama-ek small { font-size: .75rem; opacity: .65; }
    /* Mobil off-canvas taşma koruması, kapatma butonu ve 390px topbar hizalaması */
    .mehse-mobil-menu-ust { display: none; }
    @media (max-width: 1023px) {
        .fi-sidebar { max-width: min(86vw, 280px) !important; overflow-x: hidden !important; z-index: 50 !important; }
        .fi-sidebar-close-overlay { z-index: 40 !important; }
        .fi-sidebar-nav { overflow-x: hidden !important; }
        .mehse-mobil-menu-ust {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: .45rem; padding-bottom: .4rem;
            border-bottom: 1px solid color-mix(in srgb, var(--mehse-sb-metin, currentColor) 18%, transparent);
        }
        .mehse-mobil-menu-kapat {
            border: 1px solid color-mix(in srgb, var(--mehse-sb-metin, currentColor) 32%, transparent);
            background: color-mix(in srgb, var(--mehse-sb-metin, currentColor) 12%, transparent);
            color: inherit; border-radius: .45rem; padding: .22rem .55rem;
            font-size: .76rem; font-weight: 700; cursor: pointer;
        }
    }
    @media (max-width: 639px) {
        .fi-topbar { padding-inline: .4rem !important; column-gap: .25rem !important; max-width: 100vw !important; overflow-x: clip !important; }
        .fi-topbar nav, .fi-topbar-start, .fi-topbar-end { gap: .22rem !important; min-width: 0 !important; }
        .fi-topbar .fi-global-search-ctn, .fi-topbar .fi-global-search-field { width: 2.25rem !important; max-width: 2.25rem !important; min-width: 0 !important; }
        .fi-topbar .fi-icon-btn { width: 1.95rem !important; height: 1.95rem !important; }
        .fi-topbar nav { gap: .35rem !important; min-width: 0 !important; }
        .fi-user-avatar { width: 1.9rem !important; height: 1.9rem !important; flex-shrink: 0 !important; }
    }
</style>
