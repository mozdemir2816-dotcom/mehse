<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 10.5px; line-height: 1.5; }
    .sayfa { padding: 26px 32px; }
    .ust { display: table; width: 100%; border-bottom: 2px solid #0f766e; padding-bottom: 8px; margin-bottom: 12px; }
    .ust .sol { display: table-cell; vertical-align: middle; }
    .ust .sag { display: table-cell; text-align: right; font-size: 8.5px; color: #444; vertical-align: top; }
    .ust .firma { font-size: 10.5px; font-weight: bold; color: #0f766e; }
    .ust h1 { font-size: 13.5px; margin: 3px 0 0; color: #111; }
    .bolum { font-size: 10px; font-weight: bold; background: #ecfdf5; color: #065f46; border-left: 3px solid #0f766e; padding: 4px 8px; margin: 11px 0 6px; text-transform: uppercase; }
    table.tablo { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 9.8px; }
    table.tablo th, table.tablo td { border: 1px solid #9ca3af; padding: 5px 7px; vertical-align: top; }
    table.tablo th { background: #f3f4f6; text-align: left; font-weight: bold; }
    table.tablo td.etiket { background: #f9fafb; font-weight: bold; width: 24%; }
    ul.konular { margin: 4px 0 6px; padding-left: 18px; font-size: 9.8px; }
    ul.konular li { margin-bottom: 3px; }
    .beyan { border: 1px solid #9ca3af; background: #f9fafb; padding: 8px 10px; font-size: 9.5px; text-align: justify; margin: 10px 0 14px; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
    table.imza td { width: 25%; text-align: center; font-size: 8.8px; padding: 5px 6px; vertical-align: bottom; border: 1px solid #d1d5db; }
    table.imza .alan { height: 42px; border-bottom: 1px solid #111; margin: 4px 8px 4px; }
    .altnot { margin-top: 10px; font-size: 8px; color: #555; text-align: justify; }
</style>
</head>
<body>
@php
    $ek = $ek ?? [];
    $egitimTarihi = ! empty($ek['egitim_tarihi']) ? \Carbon\Carbon::parse($ek['egitim_tarihi'])->format('d.m.Y') : now()->format('d.m.Y');
    $donusTarihi = ! empty($ek['ise_donus_tarihi']) ? \Carbon\Carbon::parse($ek['ise_donus_tarihi'])->format('d.m.Y') : $egitimTarihi;
    $egitimSuresi = $ek['egitim_suresi'] ?? 'En az 2 saat (İlave İşe Dönüş Eğitimi)';
    $istirahatBas = ! empty($ek['istirahat_baslangic']) ? \Carbon\Carbon::parse($ek['istirahat_baslangic'])->format('d.m.Y') : ($rapor->kaza_tarihi?->format('d.m.Y') ?? '—');
    $istirahatBit = ! empty($ek['istirahat_bitis']) ? \Carbon\Carbon::parse($ek['istirahat_bitis'])->format('d.m.Y') : '—';
    $besNeden = collect($rapor->bes_neden ?? [])->filter(fn ($n) => filled(trim((string) $n)))->values();
    $doflar = collect($rapor->dof_maddeleri ?? [])->filter(fn ($d) => filled(trim((string) ($d['aciklama'] ?? ''))))->values();
@endphp
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="ust">
        <div class="sol">
            <div class="firma">{{ $firma?->unvan }}</div>
            <h1>İŞ KAZASI SONRASI İŞE DÖNÜŞ EĞİTİMİ TUTANAĞI</h1>
        </div>
        <div class="sag">
            Belge No: {{ ($rapor->belge_no ?: 'IK').'-IDE' }}<br>
            Eğitim Tarihi: {{ $egitimTarihi }}<br>
            Dayanak: İSG Eğitim Yön. m.6/4
        </div>
    </div>

    <div class="bolum">1. İşyeri ve Çalışan Bilgileri</div>
    <table class="tablo">
        <tr>
            <td class="etiket">İşyeri Unvanı</td>
            <td>{{ $firma?->unvan ?: '—' }}</td>
            <td class="etiket">SGK Sicil No</td>
            <td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Çalışan Adı Soyadı</td>
            <td><strong>{{ $rapor->kazazede_ad_soyad ?: '—' }}</strong></td>
            <td class="etiket">T.C. Kimlik No</td>
            <td>{{ $rapor->kazazede_tc ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Görevi / Bölümü</td>
            <td>{{ $rapor->kazazede_gorev ?: '—' }}</td>
            <td class="etiket">Kıdemi</td>
            <td>{{ $rapor->kazazede_kidem ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">İstirahat / Kayıp Gün</td>
            <td>{{ $istirahatBas }} – {{ $istirahatBit }} ({{ $rapor->kayip_gun_sayisi !== null ? $rapor->kayip_gun_sayisi.' gün' : '—' }})</td>
            <td class="etiket">İşe Dönüş / Eğitim Tarihi</td>
            <td>{{ $donusTarihi }} / {{ $egitimTarihi }}</td>
        </tr>
    </table>

    <div class="bolum">2. Geçirilen İş Kazası ve Kök Neden Özeti</div>
    <table class="tablo">
        <tr>
            <td class="etiket">Kaza Rapor No & Tarihi</td>
            <td>{{ $rapor->belge_no ?: '—' }} — {{ $rapor->kaza_tarihi?->format('d.m.Y') ?? '—' }} {{ $rapor->kaza_saati ?: '' }}</td>
            <td class="etiket">Kaza Yeri / Türü</td>
            <td>{{ $rapor->kaza_yeri ?: '—' }} / {{ $rapor->kazaTuruEtiketi() ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Kaza Özeti</td>
            <td colspan="3">{{ $rapor->kaza_tanimi ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Tespit Edilen Kök Neden(ler)</td>
            <td colspan="3">
                @if ($rapor->kaza_nedeni)
                    {{ $rapor->kaza_nedeni }}
                @elseif ($besNeden->isNotEmpty())
                    {{ $besNeden->last() }}
                @else
                    İş kazası inceleme raporunda belirtilen teknik ve davranışsal etkenler.
                @endif
            </td>
        </tr>
    </table>

    <div class="bolum">3. Verilen İlave İşe Dönüş Eğitimi İçeriği ({{ $egitimSuresi }})</div>
    <ul class="konular">
        <li><strong>Kazanın Oluş Sebepleri ve Kök Neden Değerlendirmesi:</strong> Geçirilen olayın mekanizması, güvensiz durum ve güvensiz davranışların tekrar etmemesi için alınması gereken kişisel ve toplu tedbirler.</li>
        <li><strong>Güvenli Çalışma Yöntemleri ve Talimat Tekrarı:</strong> Görev yapılan ekipman/bölüme özgü işbaşı güvenli çalışma talimatı, enerji kesme/kilitleme (LOTO), makine koruyucuları ve çalışma izni kuralları.</li>
        <li><strong>Kişisel Koruyucu Donanım (KKD) ve Ergonomi:</strong> İşe uygun KKD seçimi, doğru kullanımı, bakım ve kontrolü ile kaza sonrası iyileşme sürecinde fiziksel zorlanmadan korunma.</li>
        <li><strong>Acil Durum ve Ramak Kala Bildirimi:</strong> Tehlikeli bir durum veya ekipman arızası fark edildiğinde çalışmayı durdurma hakkı (6331 m.13) ve derhal amire/İSG birimine bildirim süreci.</li>
        @if ($doflar->isNotEmpty())
            <li><strong>Kaza Sonrası Uygulanan Düzeltici/Önleyici Tedbirler (DÖF):</strong>
                @foreach ($doflar as $dof)
                    <div>— {{ $dof['aciklama'] }} @if (! empty($dof['sorumlu'])) <em>(Sorumlu: {{ $dof['sorumlu'] }})</em> @endif</div>
                @endforeach
            </li>
        @endif
        @if (! empty($ek['ek_not']))
            <li><strong>Eğitici İlave Notu:</strong> {{ $ek['ek_not'] }}</li>
        @endif
    </ul>

    <div class="beyan">
        <strong>ÇALIŞAN BEYANI VE TEBELLÜĞ:</strong> Yukarıda belirtilen iş kazası sonrasında fiilen işe başlamadan önce; kazanın meydana gelme sebepleri,
        korunma yolları, işyerinde alınan yeni teknik/idari tedbirler ve güvenli çalışma yöntemleri hakkında tarafıma ilave İSG eğitimi verildiğini,
        eğitim konularını anladığımı ve çalışma talimatlarına uygun hareket edeceğimi beyan ve imza ederim.
    </div>

    <table class="imza">
        <tr>
            <td>
                <strong>EĞİTİMİ ALAN ÇALIŞAN</strong>
                <div class="alan"></div>
                {{ $rapor->kazazede_ad_soyad ?: '........................' }}<br>İmza
            </td>
            <td>
                <strong>İŞ GÜVENLİĞİ UZMANI</strong>
                <div class="alan"></div>
                {{ $rapor->rapor_hazirlayan ?: ($firma?->igu?->ad_soyad ?: '........................') }}<br>Kaşe / İmza
            </td>
            <td>
                <strong>İŞYERİ HEKİMİ</strong>
                <div class="alan"></div>
                {{ $rapor->isyeri_hekimi_adi ?: ($firma?->isyeriHekimi?->ad_soyad ?: '........................') }}<br>Kaşe / İmza
            </td>
            <td>
                <strong>İŞVEREN / VEKİLİ</strong>
                <div class="alan"></div>
                {{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................') }}<br>Kaşe / İmza
            </td>
        </tr>
    </table>

    <div class="altnot">
        Yasal Dayanak: 6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.17 ile Çalışanların İş Sağlığı ve Güvenliği Eğitimlerinin Usul ve Esasları Hakkında Yönetmelik m.6/4
        ("İş kazası geçiren veya meslek hastalığına yakalanan çalışana işe başlamadan önce, söz konusu kazanın veya meslek hastalığının sebepleri, korunma yolları ve güvenli çalışma yöntemleri ile ilgili ilave eğitim verilir.").
        Bu tutanak çalışanın özlük dosyasında saklanır.
    </div>
</div>
</body>
</html>
