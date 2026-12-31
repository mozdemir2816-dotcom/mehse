<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>İSG Süre & Tarih Hesaplayıcı (Ücretsiz 2026/2027) | MEHSE İSG</title>
    <meta name="description" content="6331 sayılı İSG Kanunu ve 31.12.2026 ADHY değişikliğine göre Temel İSG Eğitimi, Periyodik Sağlık Muayenesi, Risk Değerlendirmesi, ADEP, Yangın Tatbikatı ve İGU/İH aylık sürelerini ücretsiz hesaplayın.">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
    <style>
        body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f8fafc; color:#0f172a; }
        .ust { background:#0f172a; color:#fff; padding:.9rem 1.25rem; }
        .kap { max-width:960px; margin:0 auto; padding:2rem 1.25rem 4rem; }
        .sekmeler { display:flex; gap:.5rem; flex-wrap:wrap; margin-bottom:1.5rem; }
        .sekme { padding:.5rem .95rem; border-radius:999px; border:1px solid #cbd5e1; background:#fff; color:#334155; text-decoration:none; font-size:.84rem; font-weight:700; }
        .sekme.aktif { background:#2563eb; color:#fff; border-color:#2563eb; }
        .kart { background:#fff; border:1px solid #cbd5e1; border-radius:16px; padding:1.5rem; margin-bottom:1.25rem; box-shadow:0 2px 10px rgba(15,23,42,.04); }
        label { display:block; font-size:.82rem; font-weight:700; margin:.5rem 0 .25rem; color:#334155; }
        input, select { width:100%; padding:.65rem .85rem; border:1px solid #cbd5e1; border-radius:10px; font-size:.95rem; box-sizing:border-box; background:#fff; color:#0f172a; }
        .izgara { display:grid; grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:1rem; }
        .sonuc-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(200px,1fr)); gap:.9rem; margin-top:1.25rem; }
        .sonuc { border:1px solid #bfdbfe; background:#eff6ff; border-radius:14px; padding:1rem; text-align:center; }
        .sonuc small { display:block; font-size:.76rem; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:.03em; }
        .sonuc b { display:block; font-size:1.45rem; color:#1d4ed8; margin-top:.3rem; }
        .rozet { display:inline-block; padding:.3rem .8rem; border-radius:999px; font-size:.82rem; font-weight:700; margin-top:.35rem; }
        .rozet--yesil { background:#dcfce7; color:#166534; }
        .rozet--sari { background:#fef3c7; color:#92400e; }
        .rozet--kirmizi { background:#fee2e2; color:#991b1b; }
        .cta { background:linear-gradient(135deg,#0f172a,#1e3a8a); color:#fff; border-radius:16px; padding:1.5rem; display:flex; justify-content:space-between; align-items:center; gap:1rem; flex-wrap:wrap; }
        .btn { display:inline-block; padding:.65rem 1.25rem; border:none; border-radius:10px; background:#16a34a; color:#fff; font-weight:700; cursor:pointer; text-decoration:none; }
        .dayanak { margin-top:1rem; padding:.85rem 1rem; border-radius:12px; background:#f8fafc; border:1px solid #e2e8f0; font-size:.86rem; color:#334155; line-height:1.5; }
    </style>
</head>
<body>
<header class="ust">
    <div style="max-width:960px;margin:0 auto;display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
        <a href="{{ url('/') }}" style="color:#fff;text-decoration:none;font-weight:800;font-size:1.1rem">MEHSE İSG</a>
        <nav style="display:flex;gap:1rem;align-items:center;font-size:.86rem;flex-wrap:wrap">
            <a href="{{ url('/') }}" style="color:#cbd5e1;text-decoration:none">Ana Sayfa</a>
            <a href="{{ route('demo') }}" style="color:#93c5fd;text-decoration:none;font-weight:700">Canlı Demo</a>
            <a href="{{ route('fiyatlandirma') }}" style="color:#cbd5e1;text-decoration:none">Fiyatlandırma</a>
            <a href="{{ url('/admin/register') }}" class="btn" style="padding:.45rem .85rem">7 Gün Ücretsiz Dene</a>
        </nav>
    </div>
</header>

<main class="kap" x-data="isgSureTarihHesaplayici()">
    <div class="sekmeler">
        <a href="{{ route('araclar.sure-tarih') }}" class="sekme aktif">📅 Süre &amp; Tarih Hesaplayıcı</a>
        <a href="{{ route('araclar.kaza-maliyeti') }}" class="sekme">🧊 Kaza Maliyeti</a>
        <a href="{{ route('araclar.tehlike') }}" class="sekme">🔍 Tehlike Sınıfı</a>
        <a href="{{ route('araclar.sure') }}" class="sekme">⏱ İGU / İH Süre</a>
        <a href="{{ route('araclar.ipc-hesaplayici') }}" class="sekme">⚖️ İPC Ceza</a>
        <a href="{{ route('araclar.ekip') }}" class="sekme">🧯 İlkyardım &amp; Ekip</a>
        <a href="{{ route('araclar.risk') }}" class="sekme">🎯 Fine-Kinney / 5×5</a>
    </div>

    <div class="kart">
        <h1 style="margin:0 0 .35rem;font-size:1.5rem">📅 İSG Süre &amp; Yenileme Tarihi Hesaplayıcı</h1>
        <p style="margin:0 0 1.25rem;color:#475569;font-size:.92rem">
            6331 sayılı İş Sağlığı ve Güvenliği Kanunu ve <strong>31.12.2026 ADHY</strong> değişikliğine göre eğitim, muayene, risk değerlendirmesi, ADEP ve tatbikat yenileme tarihlerini üye olmadan anında hesaplayın.
        </p>

        <div class="izgara">
            <div>
                <label for="sinif">Tehlike Sınıfı</label>
                <select id="sinif" x-model="sinif">
                    <option value="az_tehlikeli">Az Tehlikeli</option>
                    <option value="tehlikeli">Tehlikeli</option>
                    <option value="cok_tehlikeli">Çok Tehlikeli</option>
                </select>
            </div>
            <div>
                <label for="islem">İşlem Türü</label>
                <select id="islem" x-model="islem">
                    <option value="egitim">Temel İSG Eğitimi</option>
                    <option value="muayene">Periyodik Sağlık Muayenesi (EK-2)</option>
                    <option value="risk">Risk Değerlendirmesi</option>
                    <option value="adep">Acil Durum Eylem Planı (ADEP)</option>
                    <option value="yangin_tatbikat">Yangın Tatbikatı (31.12.2026 ADHY)</option>
                    <option value="diger_tatbikat">Diğer Acil Durum Tatbikatları (31.12.2026 ADHY)</option>
                    <option value="ekipman">İş Ekipmanı Periyodik Kontrolü (Genel)</option>
                </select>
            </div>
            <div>
                <label for="sonTarih">Son Yapılış Tarihi</label>
                <input id="sonTarih" type="date" x-model="sonTarih">
            </div>
            <div>
                <label for="calisanSayisi">Çalışan Sayısı (Opsiyonel — 6331 &amp; OED)</label>
                <input id="calisanSayisi" type="number" min="1" max="50000" x-model.number="calisanSayisi">
            </div>
        </div>

        <div class="sonuc-grid">
            <div class="sonuc">
                <small>Yasal Yenileme Periyodu</small>
                <b x-text="periyotYil + ' Yıl'"></b>
            </div>
            <div class="sonuc">
                <small>Sonraki Zorunlu Tarih</small>
                <b x-text="sonrakiTarihFormatli"></b>
            </div>
            <div class="sonuc">
                <small>Geri Sayım / Durum</small>
                <span class="rozet" :class="durumSinifi" x-text="durumMetni"></span>
            </div>
        </div>

        <div class="dayanak">
            <div><strong>📜 Mevzuat Dayanağı:</strong> <span x-text="mevzuatDayanagi"></span></div>
            <div style="margin-top:.4rem">
                <strong>⏱ 6331 Aylık Asgari Süre (<span x-text="calisanSayisi || 0"></span> çalışan):</strong>
                İGU: <strong x-text="iguDakika + ' dk/ay (' + (iguDakika / 60).toFixed(1) + ' saat)'"></strong> ·
                İşyeri Hekimi: <strong x-text="hekimDakika + ' dk/ay (' + (hekimDakika / 60).toFixed(1) + ' saat)'"></strong>
            </div>
            <div style="margin-top:.4rem">
                <strong>⚡ OED (Otomatik Eksternal Defibrilatör) Durumu:</strong>
                <span x-text="oedNotu"></span>
            </div>
        </div>
    </div>

    <div class="cta">
        <div>
            <h2 style="margin:0 0 .3rem;font-size:1.15rem">Tüm Firmalarınızın Eğitim, Muayene ve Evrak Tarihlerini Otomatik Takip Edin</h2>
            <p style="margin:0;color:#cbd5e1;font-size:.88rem">MEHSE'de süre dolmadan 30 gün önce otomatik uyarı alın, belgesi eksik çalışanın iş iznini tek tıkla bloklayın.</p>
        </div>
        <a href="{{ url('/admin/register') }}" class="btn">7 Gün Ücretsiz Başla →</a>
    </div>
</main>

<script>
function isgSureTarihHesaplayici() {
    const bugun = new Date();
    const altiAyOnce = new Date(bugun.getFullYear(), bugun.getMonth() - 6, bugun.getDate());
    const iso = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');

    return {
        sinif: 'tehlikeli',
        islem: 'egitim',
        sonTarih: iso(altiAyOnce),
        calisanSayisi: 35,

        get periyotYil() {
            const tablo = {
                egitim:          { az_tehlikeli: 3, tehlikeli: 2, cok_tehlikeli: 1 },
                muayene:         { az_tehlikeli: 5, tehlikeli: 3, cok_tehlikeli: 1 },
                risk:            { az_tehlikeli: 6, tehlikeli: 4, cok_tehlikeli: 2 },
                adep:            { az_tehlikeli: 6, tehlikeli: 4, cok_tehlikeli: 2 },
                yangin_tatbikat: { az_tehlikeli: 1, tehlikeli: 1, cok_tehlikeli: 1 },
                diger_tatbikat:  { az_tehlikeli: 6, tehlikeli: 4, cok_tehlikeli: 2 },
                ekipman:         { az_tehlikeli: 1, tehlikeli: 1, cok_tehlikeli: 1 },
            };
            return (tablo[this.islem] && tablo[this.islem][this.sinif]) || 1;
        },

        get sonrakiTarih() {
            if (!this.sonTarih) return null;
            const [y, m, d] = this.sonTarih.split('-').map(Number);
            if (!y || !m || !d) return null;
            return new Date(y + this.periyotYil, m - 1, d);
        },

        get sonrakiTarihFormatli() {
            const dt = this.sonrakiTarih;
            if (!dt) return '—';
            return String(dt.getDate()).padStart(2, '0') + '.' + String(dt.getMonth() + 1).padStart(2, '0') + '.' + dt.getFullYear();
        },

        get kalanGun() {
            const dt = this.sonrakiTarih;
            if (!dt) return null;
            const simdi = new Date();
            const bugunTemiz = new Date(simdi.getFullYear(), simdi.getMonth(), simdi.getDate());
            return Math.round((dt - bugunTemiz) / 86400000);
        },

        get durumMetni() {
            const k = this.kalanGun;
            if (k === null) return 'Tarih seçin';
            if (k < 0) return 'Süresi Doldu (' + Math.abs(k) + ' gün)';
            if (k === 0) return 'Bugün Son Gün';
            if (k <= 30) return 'Yaklaşıyor (' + k + ' gün)';
            return 'Geçerli (' + k + ' gün kaldı)';
        },

        get durumSinifi() {
            const k = this.kalanGun;
            if (k === null) return 'rozet--sari';
            if (k < 0) return 'rozet--kirmizi';
            if (k <= 30) return 'rozet--sari';
            return 'rozet--yesil';
        },

        get mevzuatDayanagi() {
            const map = {
                egitim: 'Çalışanların İSG Eğitimlerinin Usul ve Esasları Hk. Yönetmelik m.6 (Çok Tehlikeli: 1 yıl, Tehlikeli: 2 yıl, Az Tehlikeli: 3 yıl).',
                muayene: 'İşyeri Hekimi ve DSP Yönetmeliği m.9/2-c (Çok Tehlikeli: 1 yıl, Tehlikeli: 3 yıl, Az Tehlikeli: 5 yıl).',
                risk: '6331 s.K. m.10 & İSG Risk Değerlendirmesi Yönetmeliği m.12 (Çok Tehlikeli: 2 yıl, Tehlikeli: 4 yıl, Az Tehlikeli: 6 yıl).',
                adep: '6331 s.K. m.11 & İşyerlerinde Acil Durumlar Hk. Yönetmelik m.14 (Çok Tehlikeli: 2 yıl, Tehlikeli: 4 yıl, Az Tehlikeli: 6 yıl).',
                yangin_tatbikat: '31.12.2026 ADHY Değişikliği — Yangın tatbikatları tüm tehlike sınıflarında her yıl (en geç 12 ayda bir) yapılır.',
                diger_tatbikat: '31.12.2026 ADHY Değişikliği — Diğer acil durum tatbikatları Çok Tehlikelide 2, Tehlikelide 4, Az Tehlikelide 6 yılda bir yapılır.',
                ekipman: 'İş Ekipmanlarının Kullanımında Sağlık ve Güvenlik Şartları Yönetmeliği EK-III (aksi belirtilmedikçe en az yılda 1 kez).',
            };
            return map[this.islem] || '';
        },

        get iguDakika() {
            const n = Math.max(0, Number(this.calisanSayisi) || 0);
            const carpan = { az_tehlikeli: 10, tehlikeli: 20, cok_tehlikeli: 40 }[this.sinif] || 20;
            return n * carpan;
        },

        get hekimDakika() {
            const n = Math.max(0, Number(this.calisanSayisi) || 0);
            const carpan = { az_tehlikeli: 5, tehlikeli: 10, cok_tehlikeli: 15 }[this.sinif] || 10;
            return n * carpan;
        },

        get oedNotu() {
            const n = Math.max(0, Number(this.calisanSayisi) || 0);
            if (n >= 500) return 'Zorunlu (500+ çalışan kademesi — yürürlük: 01.01.2027).';
            if (n >= 200) return 'Zorunlu (200–499 çalışan kademesi — yürürlük: 01.01.2028).';
            if (n >= 100) return 'Zorunlu (100–199 çalışan kademesi — yürürlük: 01.01.2029).';
            return '100 çalışan altı olduğu için OED bulundurma zorunluluğu kapsam dışındadır.';
        },
    };
}
</script>
</body>
</html>
