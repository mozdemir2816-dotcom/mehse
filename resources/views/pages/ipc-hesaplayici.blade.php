<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>6331 İPC (İdari Para Cezası) Hesaplayıcı (2026 / 2027 YDO) | MEHSE İSG</title>
    <meta name="description" content="6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.26 kapsamındaki 34 idari para cezası maddesini tehlike sınıfı, çalışan sayısı kademesi, devam eden ay ve 2027 YDO oranıyla ücretsiz hesaplayın.">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <style>
        body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f8fafc; color:#0f172a; }
        .ust { background:#0f172a; color:#fff; padding:.9rem 1.25rem; }
        .kap { max-width:1040px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        .sekmeler { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1.5rem; }
        .sekme { padding:.5rem .95rem; border-radius:999px; border:1px solid #cbd5e1; background:#fff; color:#334155; text-decoration:none; font-size:.84rem; font-weight:700; }
        .sekme.aktif { background:#2563eb; color:#fff; border-color:#2563eb; }
        .kart { background:#fff; border:1px solid #cbd5e1; border-radius:16px; padding:1.5rem; margin-bottom:1.25rem; box-shadow:0 2px 10px rgba(15,23,42,.04); }
        .izgara { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:.9rem; }
        label.alan-etiket { display:block; font-size:.8rem; font-weight:700; margin:0 0 .25rem; color:#334155; }
        input[type="number"], input[type="search"], select { width:100%; padding:.6rem .8rem; border:1px solid #cbd5e1; border-radius:10px; font-size:.92rem; box-sizing:border-box; background:#fff; color:#0f172a; }
        .sonuc-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(195px,1fr)); gap:.85rem; margin:1.25rem 0; }
        .kpi { border-radius:14px; padding:1rem; text-align:center; border:1px solid #e2e8f0; }
        .kpi small { display:block; font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:#475569; }
        .kpi b { display:block; font-size:1.35rem; margin-top:.3rem; }
        .kpi span.alt { display:block; font-size:.74rem; margin-top:.2rem; color:#64748b; }
        .kpi--carpan { background:#eff6ff; border-color:#bfdbfe; }
        .kpi--carpan b { color:#1d4ed8; }
        .kpi--risk { background:#fef2f2; border-color:#fca5a5; }
        .kpi--risk b { color:#b91c1c; }
        .kpi--pesin { background:#ecfdf5; border-color:#a7f3d0; }
        .kpi--pesin b { color:#047857; }
        .kpi--proj { background:#0f172a; border-color:#0f172a; color:#fff; }
        .kpi--proj small { color:#cbd5e1; }
        .kpi--proj b { color:#fbbf24; }
        .kpi--proj span.alt { color:#94a3b8; }
        .butonlar { display:flex; gap:.5rem; flex-wrap:wrap; margin:1rem 0; align-items:center; }
        .btn { display:inline-block; padding:.55rem 1rem; border:none; border-radius:10px; font-weight:700; font-size:.82rem; cursor:pointer; text-decoration:none; }
        .btn--mavi { background:#2563eb; color:#fff; }
        .btn--kirmizi { background:#dc2626; color:#fff; }
        .btn--gri { background:#e2e8f0; color:#334155; }
        .btn--yesil { background:#16a34a; color:#fff; }
        .kat-bar { display:flex; gap:.4rem; flex-wrap:wrap; margin:.75rem 0 1rem; }
        .kat-pil { padding:.35rem .75rem; border-radius:999px; border:1px solid #cbd5e1; background:#f8fafc; color:#334155; font-size:.76rem; font-weight:700; cursor:pointer; }
        .kat-pil.aktif { background:#991b1b; color:#fff; border-color:#991b1b; }
        .madde-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(300px,1fr)); gap:.65rem; }
        .madde { border:1px solid #e2e8f0; border-radius:12px; padding:.7rem .85rem; background:#fff; transition:border-color .15s, background .15s; }
        .madde.secili { border-color:#f87171; background:#fef2f2; }
        .madde-ust { display:flex; gap:.55rem; align-items:flex-start; cursor:pointer; }
        .madde-ust input[type="checkbox"] { width:17px; height:17px; margin-top:.15rem; accent-color:#b91c1c; cursor:pointer; flex-shrink:0; }
        .madde-meta { font-size:.73rem; color:#64748b; margin-top:.2rem; }
        .madde-tutar { font-size:.82rem; font-weight:800; color:#991b1b; white-space:nowrap; }
        .madde-ek { margin-top:.55rem; padding-top:.5rem; border-top:1px dashed #fca5a5; display:flex; gap:.75rem; flex-wrap:wrap; align-items:center; font-size:.76rem; color:#7f1d1d; }
        .madde-ek input { width:72px; padding:.3rem .45rem; font-size:.82rem; text-align:center; }
        table { width:100%; border-collapse:collapse; font-size:.83rem; margin-top:.75rem; }
        th { text-align:left; background:#f1f5f9; color:#334155; padding:.55rem .6rem; border-bottom:2px solid #cbd5e1; }
        td { padding:.55rem .6rem; border-bottom:1px solid #e2e8f0; vertical-align:top; }
        .uyari { padding:.85rem 1rem; border-radius:12px; background:#fffbeb; border:1px solid #fcd34d; font-size:.82rem; color:#78350f; line-height:1.5; margin-top:1rem; }
        .cta { background:linear-gradient(135deg,#0f172a,#1e3a8a); color:#fff; border-radius:16px; padding:1.5rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; }
    </style>
</head>
<body>
@php
    $katalog = collect(\App\Support\IpcAnalizMotoru::MADDELER)->map(fn (array $m, string $kod) => [
        'kod' => $kod,
        'kategori' => $m['kategori'],
        'madde' => $m['madde'],
        'baslik' => $m['baslik'],
        'baz_2026' => (float) $m['baz_2026'],
        'devam_2026' => (float) ($m['devam_2026'] ?? $m['baz_2026']),
        'aylik' => (bool) $m['aylik'],
        'kisi_basi' => (bool) $m['kisi_basi'],
        'carpan_istisnasi' => (bool) $m['carpan_istisnasi'],
    ])->values()->all();
    $kategoriler = \App\Support\IpcAnalizMotoru::KATEGORILER;
    $ydoOrani = \App\Support\IpcAnalizMotoru::ydoOrani2027();
    $pesinOrani = \App\Support\IpcAnalizMotoru::pesinIndirimOrani();
    $yasalUyari = (string) config('isg_ipc.yasal_uyari');
@endphp

<header class="ust">
    <div style="max-width:1040px;margin:0 auto;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
        <a href="{{ url('/') }}" style="color:#fff;text-decoration:none;font-weight:800;font-size:1.1rem">MEHSE İSG</a>
        <nav style="display:flex;gap:1rem;align-items:center;font-size:.86rem;flex-wrap:wrap">
            <a href="{{ url('/') }}" style="color:#cbd5e1;text-decoration:none">Ana Sayfa</a>
            <a href="{{ route('demo') }}" style="color:#93c5fd;text-decoration:none;font-weight:700">Canlı Demo</a>
            <a href="{{ route('fiyatlandirma') }}" style="color:#cbd5e1;text-decoration:none">Fiyatlandırma</a>
            <a href="{{ url('/admin/register') }}" class="btn btn--yesil" style="padding:.45rem .85rem">7 Gün Ücretsiz Dene</a>
        </nav>
    </div>
</header>

<main class="kap" x-data="ipcHesaplayici()">
    <div class="sekmeler">
        <a href="{{ route('araclar.sure-tarih') }}" class="sekme">📅 Süre &amp; Tarih</a>
        <a href="{{ route('araclar.kaza-maliyeti') }}" class="sekme">🧊 Kaza Maliyeti</a>
        <a href="{{ route('araclar.ipc-hesaplayici') }}" class="sekme aktif">⚖️ İPC Ceza Hesaplayıcı</a>
        <a href="{{ route('araclar.tehlike') }}" class="sekme">🔍 Tehlike Sınıfı</a>
        <a href="{{ route('araclar.sure') }}" class="sekme">⏱ İGU / İH Süre</a>
        <a href="{{ route('araclar.ekip') }}" class="sekme">🧯 İlkyardım &amp; Ekip</a>
        <a href="{{ route('araclar.risk') }}" class="sekme">🎯 Fine-Kinney / 5×5</a>
    </div>

    <div class="kart">
        <h1 style="margin:0 0 .35rem;font-size:1.5rem">⚖️ 6331 Sayılı Kanun İPC (İdari Para Cezası) Hesaplayıcı</h1>
        <p style="margin:0 0 1.15rem;color:#475569;font-size:.92rem">
            İşyerinizin <strong>tehlike sınıfı</strong> ve <strong>çalışan sayısı kademesine</strong> (&lt;10, 10–49, 50+) göre 6331 m.26 kapsamındaki <strong>34 ihlal maddesinin</strong> 2026 ve 2027 (+%{{ number_format($ydoOrani * 100, 2, ',', '.') }} YDO) olası idari para cezası riskini üye olmadan hesaplayın.
        </p>

        <div class="izgara">
            <div>
                <label class="alan-etiket" for="ipc-sinif">Tehlike Sınıfı</label>
                <select id="ipc-sinif" x-model="tehlikeSinifi">
                    <option value="az_tehlikeli">Az Tehlikeli</option>
                    <option value="tehlikeli">Tehlikeli</option>
                    <option value="cok_tehlikeli">Çok Tehlikeli</option>
                </select>
            </div>
            <div>
                <label class="alan-etiket" for="ipc-calisan">Çalışan Sayısı</label>
                <input id="ipc-calisan" type="number" min="1" max="50000" x-model.number="calisanSayisi">
            </div>
            <div>
                <label class="alan-etiket" for="ipc-yil">Tarife Yılı (YDO)</label>
                <select id="ipc-yil" x-model.number="tarifeYili">
                    <option value="2026">2026 Resmi Tarifesi (1,00×)</option>
                    <option value="2027">2027 Tahmini (+%{{ number_format($ydoOrani * 100, 2, ',', '.') }} YDO)</option>
                </select>
            </div>
            <div>
                <label class="alan-etiket" for="ipc-ara">Madde / Konu Ara</label>
                <input id="ipc-ara" type="search" x-model="arama" placeholder="Örn: risk, ADEP, eğitim, muayene...">
            </div>
        </div>

        <div class="butonlar">
            <span style="font-size:.78rem;font-weight:700;color:#64748b">Hızlı Senaryo:</span>
            <button type="button" class="btn btn--kirmizi" @click="senaryoYukle('temel')">Temel İSG Eksikleri (İGU+İH+RD+ADEP)</button>
            <button type="button" class="btn btn--mavi" @click="senaryoYukle('calisan')">Eğitim &amp; Muayene Eksikliği (5 Kişi)</button>
            <button type="button" class="btn btn--gri" @click="temizle()">Seçimi Temizle</button>
        </div>

        <div class="sonuc-grid">
            <div class="kpi kpi--carpan">
                <small>6331 m.26/2 Kademe Çarpanı</small>
                <b x-text="carpan.toFixed(2).replace('.', ',') + '×'"></b>
                <span class="alt" x-text="kademeEtiketi"></span>
            </div>
            <div class="kpi kpi--risk">
                <small>Seçili Süre Toplam İPC Riski</small>
                <b x-text="tl(toplamSeciliSure)"></b>
                <span class="alt" x-text="seciliKodlar.length + ' seçili ihlal maddesi'"></span>
            </div>
            <div class="kpi kpi--pesin">
                <small>15 Gün %{{ (int) round($pesinOrani * 100) }} Peşin Ödeme Tutarı</small>
                <b x-text="tl(pesinToplam)"></b>
                <span class="alt">Kabahatler K. m.17/6 indirimi</span>
            </div>
            <div class="kpi kpi--proj">
                <small>6 Aylık Katlanan Risk</small>
                <b x-text="tl(toplamAltiAy)"></b>
                <span class="alt" x-text="'Aylık tekrarlayan: ' + tl(aylikTekrarlayan) + '/ay'"></span>
            </div>
        </div>

        <div class="kat-bar">
            <button type="button" class="kat-pil" :class="aktifKategori === 'tumu' ? 'aktif' : ''" @click="aktifKategori = 'tumu'">
                Tümü ({{ count($katalog) }})
            </button>
            @foreach ($kategoriler as $katKod => $katAd)
                <button type="button" class="kat-pil" :class="aktifKategori === '{{ $katKod }}' ? 'aktif' : ''" @click="aktifKategori = '{{ $katKod }}'">
                    {{ $katAd }}
                </button>
            @endforeach
        </div>

        <div class="madde-grid">
            <template x-for="m in filtrelenmisMaddeler" :key="m.kod">
                <div class="madde" :class="seciliMi(m.kod) ? 'secili' : ''">
                    <label class="madde-ust">
                        <input type="checkbox" :checked="seciliMi(m.kod)" @change="toggle(m.kod)">
                        <div style="flex:1">
                            <div style="display:flex;justify-content:space-between;gap:.5rem;align-items:flex-start">
                                <strong style="font-size:.83rem;line-height:1.3" x-text="m.baslik"></strong>
                                <span class="madde-tutar" x-text="tl(maddeTutar(m))"></span>
                            </div>
                            <div class="madde-meta">
                                <span x-text="m.madde"></span>
                                · <span x-text="m.aylik ? 'Her ay tekrarlar' : 'Tek sefer'"></span>
                                <template x-if="m.kisi_basi"><span> · Çalışan başına</span></template>
                                <template x-if="m.carpan_istisnasi"><span> · Sabit/istisna (1×)</span></template>
                            </div>
                        </div>
                    </label>
                    <template x-if="seciliMi(m.kod) && (m.aylik || m.kisi_basi)">
                        <div class="madde-ek">
                            <template x-if="m.aylik">
                                <label style="display:inline-flex;align-items:center;gap:.35rem">
                                    <span>Devam eden ay:</span>
                                    <input type="number" min="1" max="36" :value="aySayisi(m.kod)" @input="ayAyarla(m.kod, $event.target.value)">
                                </label>
                            </template>
                            <template x-if="m.kisi_basi">
                                <label style="display:inline-flex;align-items:center;gap:.35rem">
                                    <span>Etkilenen çalışan:</span>
                                    <input type="number" min="1" max="50000" :value="kisiSayisi(m.kod)" @input="kisiAyarla(m.kod, $event.target.value)">
                                </label>
                            </template>
                        </div>
                    </template>
                </div>
            </template>
        </div>

        <template x-if="seciliDetaylar.length > 0">
            <div style="margin-top:1.25rem;overflow-x:auto">
                <h2 style="margin:0 0 .4rem;font-size:1rem;color:#991b1b">Seçili İhlaller Dökümü</h2>
                <table>
                    <thead>
                        <tr>
                            <th>İhlal &amp; 6331 Maddesi</th>
                            <th>Çarpan / Kapsam</th>
                            <th style="text-align:right">İlk Tespit</th>
                            <th style="text-align:right">Seçili Süre Toplam</th>
                            <th style="text-align:right">6 Aylık Risk</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template x-for="d in seciliDetaylar" :key="d.kod">
                            <tr>
                                <td>
                                    <strong x-text="d.baslik"></strong>
                                    <div style="font-size:.73rem;color:#64748b" x-text="d.madde"></div>
                                </td>
                                <td style="font-size:.78rem;color:#475569">
                                    <span x-text="d.etkinCarpan.toFixed(2).replace('.', ',') + '×'"></span>
                                    <template x-if="d.aylik"><span x-text="' · ' + d.ay + ' ay'"></span></template>
                                    <template x-if="d.kisi_basi"><span x-text="' · ' + d.kisi + ' kişi'"></span></template>
                                </td>
                                <td style="text-align:right;white-space:nowrap" x-text="tl(d.ilkAy)"></td>
                                <td style="text-align:right;white-space:nowrap;font-weight:800;color:#b91c1c" x-text="tl(d.seciliSure)"></td>
                                <td style="text-align:right;white-space:nowrap;font-weight:700" x-text="tl(d.altiAy)"></td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </template>

        <div class="uyari">
            <strong>⚖️ Yasal Uyarı:</strong> {{ $yasalUyari }}
            Kabahatler Kanunu m.17/6 gereği tebliğ tarihinden itibaren 15 gün içinde peşin ödeme halinde %{{ (int) round($pesinOrani * 100) }} indirim uygulanır.
        </div>
    </div>

    <div class="cta">
        <div>
            <h2 style="margin:0 0 .3rem;font-size:1.15rem">Firmanızın Gerçek Eksiklerinden İPC Riskini Tek Tıkla Tarayın</h2>
            <p style="margin:0;color:#cbd5e1;font-size:.88rem">MEHSE panelinde eksik RD, ADEP, eğitim, muayene ve periyodik kontroller otomatik tespit edilip yönetime hazır PDF, Word ve Excel İPC Risk Raporuna dönüşür.</p>
        </div>
        <a href="{{ url('/admin/register') }}" class="btn btn--yesil">7 Gün Ücretsiz Başla →</a>
    </div>
</main>

<script>
function ipcHesaplayici() {
    const MADDELER = @json($katalog);
    const YDO_2027 = {{ json_encode($ydoOrani) }};
    const PESIN_INDIRIM = {{ json_encode($pesinOrani) }};

    return {
        tehlikeSinifi: 'tehlikeli',
        calisanSayisi: 25,
        tarifeYili: 2026,
        aktifKategori: 'tumu',
        arama: '',
        seciliKodlar: ['igu_gorevlendirmeme', 'risk_degerlendirmesi_yok', 'adep_yok'],
        aylar: { igu_gorevlendirmeme: 1, risk_degerlendirmesi_yok: 1, adep_yok: 1 },
        kisiler: {},

        get carpan() {
            const n = Math.max(1, parseInt(this.calisanSayisi || 1, 10));
            const s = this.tehlikeSinifi;
            if (n < 10) return s === 'cok_tehlikeli' ? 1.5 : (s === 'tehlikeli' ? 1.25 : 1.0);
            if (n < 50) return s === 'cok_tehlikeli' ? 2.0 : (s === 'tehlikeli' ? 1.5 : 1.0);
            return s === 'cok_tehlikeli' ? 3.0 : (s === 'tehlikeli' ? 2.0 : 1.5);
        },

        get kademeEtiketi() {
            const n = Math.max(1, parseInt(this.calisanSayisi || 1, 10));
            const k = n < 10 ? "10'dan az çalışan" : (n < 50 ? '10–49 çalışan' : '50+ çalışan');
            const s = this.tehlikeSinifi === 'cok_tehlikeli' ? 'Çok Tehlikeli' : (this.tehlikeSinifi === 'tehlikeli' ? 'Tehlikeli' : 'Az Tehlikeli');
            return k + ' · ' + s;
        },

        get ydoCarpan() {
            return this.tarifeYili >= 2027 ? (1 + YDO_2027) : 1;
        },

        get filtrelenmisMaddeler() {
            const q = (this.arama || '').trim().toLowerCase();
            return MADDELER.filter((m) => {
                if (this.aktifKategori !== 'tumu' && m.kategori !== this.aktifKategori) return false;
                if (!q) return true;
                return (m.baslik + ' ' + m.madde).toLowerCase().includes(q);
            });
        },

        seciliMi(kod) {
            return this.seciliKodlar.includes(kod);
        },

        toggle(kod) {
            if (this.seciliMi(kod)) {
                this.seciliKodlar = this.seciliKodlar.filter((k) => k !== kod);
            } else {
                this.seciliKodlar = [...this.seciliKodlar, kod];
                if (!this.aylar[kod]) this.aylar[kod] = 1;
                if (!this.kisiler[kod]) this.kisiler[kod] = 1;
            }
        },

        aySayisi(kod) {
            return Math.max(1, Math.min(36, parseInt(this.aylar[kod] || 1, 10)));
        },

        ayAyarla(kod, val) {
            this.aylar[kod] = Math.max(1, Math.min(36, parseInt(val || 1, 10)));
        },

        kisiSayisi(kod) {
            return Math.max(1, Math.min(50000, parseInt(this.kisiler[kod] || 1, 10)));
        },

        kisiAyarla(kod, val) {
            this.kisiler[kod] = Math.max(1, Math.min(50000, parseInt(val || 1, 10)));
        },

        maddeHesap(m) {
            const etkinCarpan = m.carpan_istisnasi ? 1.0 : this.carpan;
            const kisi = m.kisi_basi ? this.kisiSayisi(m.kod) : 1;
            const ay = m.aylik ? this.aySayisi(m.kod) : 1;
            const birimIlk = Math.round(m.baz_2026 * this.ydoCarpan * etkinCarpan * 100) / 100;
            const birimDevam = Math.round(m.devam_2026 * this.ydoCarpan * etkinCarpan * 100) / 100;
            const ilkAy = birimIlk * kisi;
            const aylikDevam = m.aylik ? (birimDevam * kisi) : 0;
            const seciliSure = (m.aylik && ay > 1) ? (ilkAy + aylikDevam * (ay - 1)) : ilkAy;
            const altiAy = m.aylik ? (ilkAy + aylikDevam * 5) : ilkAy;

            return { ...m, etkinCarpan, kisi, ay, ilkAy, aylikDevam, seciliSure, altiAy };
        },

        maddeTutar(m) {
            return this.maddeHesap(m).seciliSure;
        },

        get seciliDetaylar() {
            return MADDELER.filter((m) => this.seciliMi(m.kod)).map((m) => this.maddeHesap(m));
        },

        get toplamSeciliSure() {
            return this.seciliDetaylar.reduce((t, d) => t + d.seciliSure, 0);
        },

        get pesinToplam() {
            return this.toplamSeciliSure * (1 - PESIN_INDIRIM);
        },

        get aylikTekrarlayan() {
            return this.seciliDetaylar.reduce((t, d) => t + d.aylikDevam, 0);
        },

        get toplamAltiAy() {
            return this.seciliDetaylar.reduce((t, d) => t + d.altiAy, 0);
        },

        senaryoYukle(tip) {
            if (tip === 'calisan') {
                this.seciliKodlar = ['temel_egitim_yok', 'saglik_muayenesi_yok', 'kkd_temin_etmeme'];
                this.kisiler = { temel_egitim_yok: 5, saglik_muayenesi_yok: 5 };
                this.aylar = {};
                return;
            }
            this.seciliKodlar = ['igu_gorevlendirmeme', 'hekim_gorevlendirmeme', 'risk_degerlendirmesi_yok', 'adep_yok'];
            this.aylar = { igu_gorevlendirmeme: 1, hekim_gorevlendirmeme: 1, risk_degerlendirmesi_yok: 1, adep_yok: 1 };
        },

        temizle() {
            this.seciliKodlar = [];
            this.aylar = {};
            this.kisiler = {};
        },

        tl(v) {
            return new Intl.NumberFormat('tr-TR', { minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(Math.round(v || 0)) + ' ₺';
        },
    };
}
</script>
</body>
</html>
