<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>İş Kazası Maliyet Hesaplayıcı (Buzdağı Modeli 1:4) | MEHSE İSG</title>
    <meta name="description" content="İş kazalarının görünen (doğrudan) ve görünmeyen (dolaylı / buzdağı) maliyetlerini, buzdağı çarpanını ve eşdeğer satış cirosunu üye olmadan anında hesaplayın.">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <style>
        body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f8fafc; color:#0f172a; }
        .ust { background:#0f172a; color:#fff; padding:.9rem 1.25rem; }
        .kap { max-width:980px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        .sekmeler { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1.5rem; }
        .sekme { padding:.5rem .95rem; border-radius:999px; border:1px solid #cbd5e1; background:#fff; color:#334155; text-decoration:none; font-size:.84rem; font-weight:700; }
        .sekme.aktif { background:#2563eb; color:#fff; border-color:#2563eb; }
        .kart { background:#fff; border:1px solid #cbd5e1; border-radius:16px; padding:1.5rem; margin-bottom:1.25rem; box-shadow:0 2px 10px rgba(15,23,42,.04); }
        .iki-sutun { display:grid; grid-template-columns:repeat(auto-fit,minmax(290px,1fr)); gap:1.25rem; }
        .grup-baslik { font-size:.95rem; font-weight:800; margin:0 0 .75rem; padding-bottom:.45rem; border-bottom:2px solid #e2e8f0; display:flex; justify-content:space-between; align-items:center; gap:.5rem; }
        .grup-baslik--dog { color:#991b1b; border-bottom-color:#fecaca; }
        .grup-baslik--dol { color:#1e40af; border-bottom-color:#bfdbfe; }
        label { display:block; font-size:.8rem; font-weight:700; margin:.55rem 0 .2rem; color:#334155; }
        input { width:100%; padding:.6rem .8rem; border:1px solid #cbd5e1; border-radius:10px; font-size:.92rem; box-sizing:border-box; background:#fff; color:#0f172a; text-align:right; }
        input:focus { outline:2px solid #93c5fd; border-color:#2563eb; }
        .sonuc-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(195px,1fr)); gap:.85rem; margin:1.25rem 0; }
        .kpi { border-radius:14px; padding:1rem; text-align:center; border:1px solid #e2e8f0; }
        .kpi small { display:block; font-size:.73rem; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:#475569; }
        .kpi b { display:block; font-size:1.35rem; margin-top:.3rem; }
        .kpi--dog { background:#fef2f2; border-color:#fecaca; }
        .kpi--dog b { color:#991b1b; }
        .kpi--dol { background:#eff6ff; border-color:#bfdbfe; }
        .kpi--dol b { color:#1d4ed8; }
        .kpi--top { background:#0f172a; border-color:#0f172a; color:#fff; }
        .kpi--top small { color:#cbd5e1; }
        .kpi--top b { color:#fbbf24; }
        .kpi--buz { background:#ecfdf5; border-color:#a7f3d0; }
        .kpi--buz b { color:#065f46; }
        .bar-kap { height:18px; border-radius:999px; overflow:hidden; display:flex; background:#e2e8f0; margin:.65rem 0; }
        .bar-dog { background:#dc2626; transition:width .25s ease; }
        .bar-dol { background:#2563eb; transition:width .25s ease; }
        .butonlar { display:flex; gap:.55rem; flex-wrap:wrap; margin-bottom:1rem; }
        .btn { display:inline-block; padding:.58rem 1.05rem; border:none; border-radius:10px; font-weight:700; font-size:.84rem; cursor:pointer; text-decoration:none; }
        .btn--mavi { background:#2563eb; color:#fff; }
        .btn--turuncu { background:#d97706; color:#fff; }
        .btn--gri { background:#e2e8f0; color:#334155; }
        .btn--yesil { background:#16a34a; color:#fff; }
        .ozet-not { padding:.9rem 1rem; border-radius:12px; background:#f8fafc; border:1px solid #e2e8f0; font-size:.86rem; color:#334155; line-height:1.55; }
        .cta { background:linear-gradient(135deg,#0f172a,#1e3a8a); color:#fff; border-radius:16px; padding:1.5rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; }
    </style>
</head>
<body>
<header class="ust">
    <div style="max-width:980px;margin:0 auto;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
        <a href="{{ url('/') }}" style="color:#fff;text-decoration:none;font-weight:800;font-size:1.1rem">MEHSE İSG</a>
        <nav style="display:flex;gap:1rem;align-items:center;font-size:.86rem;flex-wrap:wrap">
            <a href="{{ url('/') }}" style="color:#cbd5e1;text-decoration:none">Ana Sayfa</a>
            <a href="{{ route('demo') }}" style="color:#93c5fd;text-decoration:none;font-weight:700">Canlı Demo</a>
            <a href="{{ route('fiyatlandirma') }}" style="color:#cbd5e1;text-decoration:none">Fiyatlandırma</a>
            <a href="{{ url('/admin/register') }}" class="btn btn--yesil" style="padding:.45rem .85rem">7 Gün Ücretsiz Dene</a>
        </nav>
    </div>
</header>

<main class="kap" x-data="kazaMaliyetiHesaplayici()">
    <div class="sekmeler">
        <a href="{{ route('araclar.sure-tarih') }}" class="sekme">📅 Süre &amp; Tarih</a>
        <a href="{{ route('araclar.kaza-maliyeti') }}" class="sekme aktif">🧊 Kaza Maliyeti</a>
        <a href="{{ route('araclar.tehlike') }}" class="sekme">🔍 Tehlike Sınıfı</a>
        <a href="{{ route('araclar.sure') }}" class="sekme">⏱ İGU / İH Süre</a>
        <a href="{{ route('araclar.ipc-hesaplayici') }}" class="sekme">⚖️ İPC Ceza</a>
        <a href="{{ route('araclar.ekip') }}" class="sekme">🧯 İlkyardım &amp; Ekip</a>
        <a href="{{ route('araclar.risk') }}" class="sekme">🎯 Fine-Kinney / 5×5</a>
    </div>

    <div class="kart">
        <h1 style="margin:0 0 .35rem;font-size:1.5rem">🧊 İş Kazası Maliyet Hesaplayıcı (Buzdağı Modeli)</h1>
        <p style="margin:0 0 1rem;color:#475569;font-size:.92rem">
            Bir iş kazasının sadece görünen (doğrudan) değil, görünmeyen (dolaylı / buzdağı altı) maliyetlerini ve bu zararı telafi etmek için gereken ek satış cirosunu üye olmadan anında hesaplayın.
        </p>

        <div class="butonlar">
            <button type="button" class="btn btn--mavi" @click="buzdagiTahminEt()">
                🧊 Sektör Ortalamasıyla (1:4 Buzdağı) Tahmin Et
            </button>
            <button type="button" class="btn btn--turuncu" @click="ornekYukle()">
                Örnek Kaza Senaryosu Doldur
            </button>
            <button type="button" class="btn btn--gri" @click="temizle()">
                Sıfırla
            </button>
        </div>

        <div class="iki-sutun">
            <div>
                <h2 class="grup-baslik grup-baslik--dog">
                    <span>Doğrudan (Görünür) Maliyetler (₺)</span>
                    <span x-text="tl(toplamDogrudan)"></span>
                </h2>
                <label for="tibbi">Tıbbi Tedavi, Ambulans &amp; İlk Müdahale (₺)</label>
                <input id="tibbi" type="number" min="0" step="500" x-model.number="dogrudan.tibbi_tedavi">

                <label for="isgor">Geçici İş Göremezlik Ücret Farkı (5510 m.18) (₺)</label>
                <input id="isgor" type="number" min="0" step="500" x-model.number="dogrudan.gecici_is_goremezlik">

                <label for="hasar">Makine / Ekipman &amp; Malzeme Hasarı (₺)</label>
                <input id="hasar" type="number" min="0" step="1000" x-model.number="dogrudan.hasar_ekipman">

                <label for="ipc">İdari Para Cezası &amp; SGK Rücu / Tazminat (₺)</label>
                <input id="ipc" type="number" min="0" step="1000" x-model.number="dogrudan.idari_para_cezasi">

                <label for="diger-dog">Diğer Doğrudan Maliyetler (Hukuk, Temizlik vb.) (₺)</label>
                <input id="diger-dog" type="number" min="0" step="500" x-model.number="dogrudan.diger_dogrudan">
            </div>

            <div>
                <h2 class="grup-baslik grup-baslik--dol">
                    <span>Dolaylı (Görünmeyen) Maliyetler (₺)</span>
                    <span x-text="tl(toplamDolayli)"></span>
                </h2>
                <label for="durus">Üretim / İş Duruşu &amp; Bekleyen Çalışan Kaybı (₺)</label>
                <input id="durus" type="number" min="0" step="1000" x-model.number="dolayli.uretim_durusu">

                <label for="mesai">Fazla Mesai &amp; İkame Personel Maliyeti (₺)</label>
                <input id="mesai" type="number" min="0" step="1000" x-model.number="dolayli.fazla_mesai_ikame">

                <label for="egitim">Eğitim, Oryantasyon &amp; İşe Alım Maliyeti (₺)</label>
                <input id="egitim" type="number" min="0" step="500" x-model.number="dolayli.egitim_ise_alim">

                <label for="inceleme">Kaza İnceleme, Teftiş &amp; Resmî Evrak Süresi (₺)</label>
                <input id="inceleme" type="number" min="0" step="500" x-model.number="dolayli.kaza_inceleme_evrak">

                <label for="itibar">Teslimat Gecikmesi, Müşteri &amp; İtibar Kaybı (₺)</label>
                <input id="itibar" type="number" min="0" step="1000" x-model.number="dolayli.itibar_diger_dolayli">
            </div>
        </div>

        <div class="sonuc-grid">
            <div class="kpi kpi--dog">
                <small>Doğrudan Toplam</small>
                <b x-text="tl(toplamDogrudan)"></b>
            </div>
            <div class="kpi kpi--dol">
                <small>Dolaylı Toplam (Buzdağı Altı)</small>
                <b x-text="tl(toplamDolayli)"></b>
            </div>
            <div class="kpi kpi--top">
                <small>Genel Toplam Kaza Maliyeti</small>
                <b x-text="tl(genelToplam)"></b>
            </div>
            <div class="kpi kpi--buz">
                <small>Buzdağı Oranı (Doğrudan : Dolaylı)</small>
                <b x-text="buzdagiMetni"></b>
            </div>
        </div>

        <div style="display:flex;justify-content:space-between;font-size:.78rem;font-weight:700;color:#475569">
            <span>Doğrudan Payı: <strong style="color:#991b1b" x-text="'%' + dogrudanYuzde"></strong></span>
            <span>Dolaylı (Buzdağı) Payı: <strong style="color:#1d4ed8" x-text="'%' + dolayliYuzde"></strong></span>
        </div>
        <div class="bar-kap">
            <div class="bar-dog" :style="'width:' + dogrudanYuzde + '%'"></div>
            <div class="bar-dol" :style="'width:' + dolayliYuzde + '%'"></div>
        </div>

        <div class="ozet-not">
            <div style="display:flex;align-items:center;gap:.75rem;flex-wrap:wrap;margin-bottom:.5rem">
                <label for="marj" style="margin:0;white-space:nowrap">Firma Net Kâr Marjı (%):</label>
                <input id="marj" type="number" min="1" max="100" step="0.5" x-model.number="netKarMarji" style="width:90px;padding:.35rem .5rem">
                <span>
                    Bu kazanın maliyetini telafi etmek için gereken ek satış cirosu:
                    <strong style="color:#0f172a;font-size:1rem" x-text="tl(esdegerCiro)"></strong>
                </span>
            </div>
            <div style="font-size:.82rem;color:#475569">
                <strong>Not:</strong> Uluslararası İSG literatüründe (Heinrich / Bird / HSE Buzdağı Modeli) her 1 ₺ görünen doğrudan kaza maliyetine karşılık ortalama 3–5 ₺ görünmeyen dolaylı maliyet oluşur. Detaylı 5510 m.18 SGK hesabı, 13+13 kalem ve A4 PDF / Word / 3 sekmeli Excel yönetim sunumu için MEHSE panelini kullanabilirsiniz.
            </div>
        </div>
    </div>

    <div class="cta">
        <div>
            <h2 style="margin:0 0 .3rem;font-size:1.15rem">Yönetime Sunulacak Hazır PDF, Word ve Excel Kaza Maliyet Raporu Üretin</h2>
            <p style="margin:0;color:#cbd5e1;font-size:.88rem">MEHSE panelinde iş kazası raporunuzu tek tıkla çekin, 5510 m.18 SGK ücret farkını otomatik hesaplatın ve önleme yatırımı ROI raporu alın.</p>
        </div>
        <a href="{{ url('/admin/register') }}" class="btn btn--yesil">7 Gün Ücretsiz Başla →</a>
    </div>
</main>

<script>
function kazaMaliyetiHesaplayici() {
    const sayi = (v) => {
        const n = parseFloat(v);
        return Number.isFinite(n) && n > 0 ? n : 0;
    };

    return {
        netKarMarji: 10,
        dogrudan: {
            tibbi_tedavi: 11000,
            gecici_is_goremezlik: 22500,
            hasar_ekipman: 18000,
            idari_para_cezasi: 0,
            diger_dogrudan: 6500,
        },
        dolayli: {
            uretim_durusu: 69600,
            fazla_mesai_ikame: 58000,
            egitim_ise_alim: 29000,
            kaza_inceleme_evrak: 34800,
            itibar_diger_dolayli: 40600,
        },

        get toplamDogrudan() {
            return Object.values(this.dogrudan).reduce((t, v) => t + sayi(v), 0);
        },

        get toplamDolayli() {
            return Object.values(this.dolayli).reduce((t, v) => t + sayi(v), 0);
        },

        get genelToplam() {
            return this.toplamDogrudan + this.toplamDolayli;
        },

        get buzdagiCarpani() {
            return this.toplamDogrudan > 0 ? (this.toplamDolayli / this.toplamDogrudan) : 0;
        },

        get buzdagiMetni() {
            if (this.toplamDogrudan <= 0) return '—';
            return '1 : ' + this.buzdagiCarpani.toFixed(1).replace('.', ',');
        },

        get dogrudanYuzde() {
            if (this.genelToplam <= 0) return 20;
            return Math.round((this.toplamDogrudan / this.genelToplam) * 1000) / 10;
        },

        get dolayliYuzde() {
            if (this.genelToplam <= 0) return 80;
            return Math.round((100 - this.dogrudanYuzde) * 10) / 10;
        },

        get esdegerCiro() {
            const marj = Math.max(0.5, Math.min(100, sayi(this.netKarMarji) || 10));
            return this.genelToplam > 0 ? this.genelToplam / (marj / 100) : 0;
        },

        buzdagiTahminEt() {
            const baz = this.toplamDogrudan;
            if (baz <= 0) return;
            const hedef = baz * 4;
            const p1 = Math.round(hedef * 0.30);
            const p2 = Math.round(hedef * 0.25);
            const p3 = Math.round(hedef * 0.125);
            const p4 = Math.round(hedef * 0.15);
            const p5 = Math.max(0, Math.round(hedef - p1 - p2 - p3 - p4));
            this.dolayli = {
                uretim_durusu: p1,
                fazla_mesai_ikame: p2,
                egitim_ise_alim: p3,
                kaza_inceleme_evrak: p4,
                itibar_diger_dolayli: p5,
            };
        },

        ornekYukle() {
            this.dogrudan = {
                tibbi_tedavi: 11000,
                gecici_is_goremezlik: 22500,
                hasar_ekipman: 18000,
                idari_para_cezasi: 0,
                diger_dogrudan: 6500,
            };
            this.buzdagiTahminEt();
        },

        temizle() {
            this.dogrudan = { tibbi_tedavi: 0, gecici_is_goremezlik: 0, hasar_ekipman: 0, idari_para_cezasi: 0, diger_dogrudan: 0 };
            this.dolayli = { uretim_durusu: 0, fazla_mesai_ikame: 0, egitim_ise_alim: 0, kaza_inceleme_evrak: 0, itibar_diger_dolayli: 0 };
        },

        tl(v) {
            return new Intl.NumberFormat('tr-TR', { minimumFractionDigits: 0, maximumFractionDigits: 0 }).format(Math.round(v || 0)) + ' ₺';
        },
    };
}
</script>
</body>
</html>
