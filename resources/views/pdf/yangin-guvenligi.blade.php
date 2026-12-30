{{-- Yangın Güvenliği Genel Durum Değerlendirme Raporu — Binaların Yangından
     Korunması Hakkında Yönetmelik. A4 dikey. --}}
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    @page { margin: 28px 32px; }
    body { margin: 0; color: #111; font-size: 9.5px; line-height: 1.4; }
    .baslik { text-align: center; border-bottom: 3px double #b91c1c; padding-bottom: 8px; margin-bottom: 12px; }
    .baslik h1 { font-size: 14px; margin: 0 0 3px; color: #b91c1c; }
    .baslik .firma { font-size: 10px; }
    h2 { font-size: 10.5px; margin: 13px 0 5px; color: #b91c1c; border-bottom: 1px solid #ddd; padding-bottom: 2px; }
    table.k { width: 100%; border-collapse: collapse; font-size: 9px; margin-bottom: 4px; }
    table.k td { border: 1px solid #999; padding: 4px 7px; }
    table.k td.e { background: #f0f0f0; font-weight: bold; width: 30%; }
    .sinif { display: inline-block; border-radius: 4px; padding: 4px 12px; font-weight: bold; color: #fff; font-size: 11px; }
    .s-dusuk { background: #16a34a; } .s-orta { background: #d97706; } .s-yuksek { background: #dc2626; }
    ul.liste { margin: 4px 0 6px; padding-left: 16px; font-size: 9px; }
    ul.liste li { margin-bottom: 1px; }
    table.tespit { width: 100%; border-collapse: collapse; font-size: 9px; }
    table.tespit th, table.tespit td { border: 1px solid #999; padding: 3px 6px; text-align: left; }
    table.tespit th { background: #b91c1c; color: #fff; }
    .o-yuksek { color: #b91c1c; font-weight: bold; }
    .o-orta { color: #b45309; font-weight: bold; }
    .yasal { margin-top: 12px; font-size: 8px; color: #666; }
    .imza { margin-top: 22px; width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    .imza td { width: 33.33%; text-align: center; font-size: 9px; padding: 6px; vertical-align: bottom; }
    .imza .alan { height: 40px; border-bottom: 1px solid #111; margin: 0 10px 4px; }
</style>
</head>
<body>

@include('pdf.partials.mehse-antet-serit')
<div class="baslik">
    <h1>YANGIN GÜVENLİĞİ GENEL DURUM DEĞERLENDİRME RAPORU</h1>
    <div class="firma">{{ $firma?->unvan }}</div>
    <div style="font-size:8px;color:#555;margin-top:2px">
        SGK Sicil: {{ $firma?->sgk_sicil_no ?: '—' }} · Tehlike Sınıfı: {{ $firma?->tehlikeSinifiEtiketi() ?? '—' }} · Çalışan: {{ $firma?->calisan_sayisi ?: '—' }} · Tarih: {{ $kayit->degerlendirme_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y') }}
    </div>
</div>

@php
    $sayi = fn ($n) => number_format((float) $n, fmod((float) $n, 1) ? 2 : 0, ',', '.');
    $alan = $kayit->toplamAlan();
    $ky = $kayit->kullaniciYukuHesabi();
    $ysc = $kayit->yscHesabi();
@endphp
<h2>1. BİNA VE KULLANIM BİLGİLERİ</h2>
<table class="k">
    <tr><td class="e">İnceleme Yeri</td><td>{{ $kayit->inceleme_yeri ?: '—' }}</td></tr>
    <tr><td class="e">Yapı Durumu</td><td>{{ $kayit->yapi_durumu ?: '—' }}</td></tr>
    <tr><td class="e">İşletme / Kullanım Türü</td><td>{{ $kayit->kullanimTuruEtiketi() }}</td></tr>
    <tr><td class="e">Zemin Üstü Kat Sayısı</td><td>{{ $kayit->kat_sayisi ?? '—' }}</td></tr>
    <tr><td class="e">Toplam Kapalı Alan</td><td>{{ $alan ? $sayi($alan).' m²'.(($kayit->kat_sayisi ?? 1) > 1 ? ' (tüm katların toplamı)' : '') : '—' }}</td></tr>
    <tr><td class="e">Azami Toplam Kullanıcı Yükü</td><td>
        @if ($ky['esas'])
            <b>{{ $sayi($ky['esas']) }} kişi</b>
            <span style="font-size:8px;color:#555">— @if ($ky['hesaplanan'])BYKHY Ek-5/A: {{ $sayi($alan) }} m² &divide; {{ $sayi($ky['katsayi']) }} m²/kişi = {{ $sayi($ky['hesaplanan']) }} kişi; @endif @if ($ky['calisan'])fiili çalışan: {{ $ky['calisan'] }}; @endif @if ($ky['girilen'])beyan edilen: {{ $sayi($ky['girilen']) }}; @endif büyük olan esas alınmıştır (Md. 32).</span>
        @else
            —
        @endif
    </td></tr>
    @if ($kayit->kullanim_aciklamasi)
        <tr><td class="e">Kullanım Açıklaması</td><td>{{ $kayit->kullanim_aciklamasi }}</td></tr>
    @endif
    @php
        $ozel = collect($kayit->ozel_kullanimlar ?? [])
            ->only(['kapali_otopark', 'bodrum', 'konaklama', 'toplanti', 'kazan_dairesi'])
            ->filter()
            ->keys()
            ->map(fn ($k) => ['kapali_otopark' => 'Kapalı otopark', 'bodrum' => 'Bodrum kat', 'konaklama' => 'Konaklama/yataklı bölüm', 'toplanti' => 'Toplantı/eğlence alanı', 'kazan_dairesi' => 'Kazan dairesi'][$k] ?? $k);
        $yyAnaliz = $kayit->yanginYukuAnalizi();
    @endphp
    @if ($ozel->isNotEmpty())
        <tr><td class="e">Özel Kullanım</td><td>{{ $ozel->implode(' · ') }}</td></tr>
    @endif
</table>

<div style="margin:8px 0 4px">
    <strong>BELİRLENEN BİNA YANGIN TEHLİKE SINIFI:</strong>
    <span class="sinif s-{{ $kayit->belirlenen_tehlike_sinifi }}">{{ $kayit->tehlikeSinifiEtiketi() }}</span>
    @if ($kayit->sinif_elle) <span style="font-size:8px;color:#666">(elle belirlendi)</span> @endif
</div>
@if ($ysc)
    <div style="margin:4px 0 6px;font-size:9px">
        <strong>ASGARİ TAŞINABİLİR SÖNDÜRÜCÜ İHTİYACI (BYKHY Md. 99/2):</strong>
        {{ $sayi($ysc['alan']) }} m² &divide; {{ $ysc['birim'] }} m² = <b>en az {{ $ysc['adet'] }} adet 6 kg KKT</b>; ulaşma mesafesi en fazla 25 m.
        @if ($ysc['uzman_m2']) <b>Uzman önerisi:</b> her {{ $ysc['uzman_m2'] }} m²'ye 1 adet &mdash; <b>{{ $ysc['uzman_adet'] }} adet</b>. @endif
        @if ($ysc['tekerlekli']) Ayrıca tekerlekli tip: {{ implode(', ', $ysc['tekerlekli']) }}. @endif
    </div>
@endif

@if ($kayit->bolumler)
    <h2>2. İŞLETMEDE BULUNAN BÖLÜMLER</h2>
    <ul class="liste">
        @foreach ($kayit->bolumler as $b) <li>{{ $b }}</li> @endforeach
    </ul>
@endif

@if ($kayit->riskler)
    <h2>3. FAALİYET / DEPOLAMA RİSKLERİ</h2>
    <ul class="liste">
        @foreach ($kayit->riskler as $r) <li>{{ $r }}</li> @endforeach
    </ul>
@endif

<h2>4. TESPİT VE ÖNERİLER</h2>
<table class="tespit">
    <tr><th style="width:22px">#</th><th>Tespit / Öneri</th><th style="width:60px">Öncelik</th></tr>
    @forelse ($kayit->raporTespitleri() as $i => $t)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $t['madde'] ?? '' }}</td>
            <td class="o-{{ $t['oncelik'] ?? 'orta' }}">{{ ($t['oncelik'] ?? 'orta') === 'yuksek' ? 'Yüksek' : 'Orta' }}</td>
        </tr>
    @empty
        <tr><td colspan="3" style="color:#888">Tespit girilmedi.</td></tr>
    @endforelse
</table>

@if ($yyAnaliz && ! empty($yyAnaliz['mahaller']))
    <h2>5. KALORİFİK YANGIN YÜKÜ ANALİZİ (TS EN 1991-1-2 · JRC 2014)</h2>
    <p style="margin:2px 0 5px;font-size:8.5px;color:#333">
        Toplam incelenen alan: <strong>{{ $sayi($yyAnaliz['toplam_alan_m2']) }} m²</strong> ({{ $yyAnaliz['mahal_sayisi'] }} kompartıman) ·
        Toplam ısı enerjisi: <strong>{{ $sayi($yyAnaliz['toplam_mj']) }} MJ</strong> ·
        Ortalama yoğunluk: <strong>{{ $sayi($yyAnaliz['ortalama_yogunluk_mj_m2']) }} MJ/m²</strong>
        ({{ $sayi($yyAnaliz['ortalama_odun_esdegeri']) }} kg/m² kuru odun eşdeğeri, 17,5 MJ/kg).
    </p>
    <table class="tespit" style="margin-bottom:6px">
        <tr>
            <th>Mahal / Kompartıman</th>
            <th style="width:52px">Alan (m²)</th>
            <th style="width:70px">Enerji (MJ)</th>
            <th style="width:68px">Yoğunluk (MJ/m²)</th>
            <th style="width:62px">Tasarım q<sub>f,d</sub></th>
            <th style="width:64px">Odun (kg/m²)</th>
            <th style="width:62px">Pik (MJ/m²)</th>
        </tr>
        @foreach ($yyAnaliz['mahaller'] as $m)
            <tr>
                <td><strong>{{ $m['ad'] }}</strong>@if ($m['kat']) <span style="color:#555">({{ $m['kat'] }})</span>@endif</td>
                <td>{{ $sayi($m['alan_m2']) }}</td>
                <td>{{ $sayi($m['toplam_mj']) }}</td>
                <td><strong>{{ $sayi($m['yogunluk_mj_m2']) }}</strong></td>
                <td>{{ $sayi($m['tasarim_qfd_mj_m2']) }}</td>
                <td>{{ $sayi($m['odun_esdegeri_kg_m2']) }}</td>
                <td>{{ $m['pik_yogunluk_mj_m2'] ? $sayi($m['pik_yogunluk_mj_m2']) : '—' }}</td>
            </tr>
        @endforeach
    </table>

    @foreach ($yyAnaliz['mahaller'] as $m)
        @if (! empty($m['kalemler']))
            <div style="font-size:8.3px;font-weight:bold;color:#333;margin:4px 0 2px">{{ $m['ad'] }} — Yanıcı Malzeme Dağılımı ({{ $m['mekan_etiket'] }}, JRC ort. {{ $m['referans_ort_mj_m2'] }} MJ/m²'nin %{{ $m['referans_oran_yuzde'] }}'i)</div>
            <table class="tespit" style="margin-bottom:5px;font-size:8.2px">
                <tr>
                    <th>Malzeme / Eşya</th>
                    <th style="width:70px">Miktar</th>
                    <th style="width:55px">Kütle (kg)</th>
                    <th style="width:52px">MJ/kg</th>
                    <th style="width:64px">Enerji (MJ)</th>
                    <th style="width:38px">Pay</th>
                </tr>
                @foreach ($m['katki_sirali'] as $k)
                    <tr>
                        <td>{{ $k['ad'] }} <span style="color:#666">({{ $k['grup'] }})</span></td>
                        <td>{{ $sayi($k['miktar']) }} {{ $k['birim'] }}</td>
                        <td>{{ $sayi($k['kutle_kg']) }}</td>
                        <td>{{ $sayi($k['mj_kg']) }}</td>
                        <td>{{ $sayi($k['enerji_mj']) }}</td>
                        <td><strong>%{{ $k['pay_yuzde'] }}</strong></td>
                    </tr>
                @endforeach
            </table>
        @endif
    @endforeach
@endif

@if ($kayit->genel_not)
    <p style="margin-top:8px"><strong>Genel Değerlendirme:</strong> {{ $kayit->genel_not }}</p>
@endif

<p class="yasal">
    Bu rapor, Binaların Yangından Korunması Hakkında Yönetmelik ve 6331 Sayılı İş Sağlığı ve
    Güvenliği Kanunu kapsamında ön değerlendirme amaçlıdır; resmî yangın güvenlik raporu / proje
    onayı yerine geçmez. Yüksek öncelikli tespitler risk değerlendirmesi ve yıllık çalışma planına
    işlenmelidir. Rapor tarihi: {{ $kayit->degerlendirme_tarihi?->format('d.m.Y') ?? now()->format('d.m.Y') }}
</p>

<table class="imza">
    <tr>
        <td><div class="alan"></div><strong>İş Güvenliği Uzmanı</strong><br>{{ $firma?->igu?->ad_soyad ?: '' }}{{ $firma?->igu?->sertifika_no ? ' ('.$firma->igu->sertifika_no.')' : '' }}</td>
        <td><div class="alan"></div><strong>İşyeri Hekimi</strong><br>{{ $firma?->isyeriHekimi?->ad_soyad ?: '' }}</td>
        <td><div class="alan"></div><strong>İşveren / İşveren Vekili</strong><br>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '') }}</td>
    </tr>
</table>

</body>
</html>
