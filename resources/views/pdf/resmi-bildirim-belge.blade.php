<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
    @page { margin: 24px 28px; }
    body { margin: 0; color: #0f172a; font-size: 9px; line-height: 1.45; }
    h1 { font-size: 12.5px; text-align: center; margin: 0 0 2px; color: #0f172a; }
    .alt { text-align: center; font-size: 8px; color: #475569; margin-bottom: 12px; }
    h2 { font-size: 9.8px; color: #0f766e; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; margin: 11px 0 6px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    th, td { border: 1px solid #94a3b8; padding: 4px 6px; vertical-align: top; }
    th { background: #e2e8f0; text-align: left; font-size: 8px; }
    td.lbl { background: #f1f5f9; font-weight: bold; width: 24%; }
    .uyari { border: 1px solid #dc2626; background: #fef2f2; color: #991b1b; padding: 6px 8px; font-size: 8.2px; margin: 8px 0; }
    .imza td { height: 64px; text-align: center; vertical-align: top; font-size: 8.2px; }
</style>
</head>
<body>
@include('pdf.partials.mehse-antet-serit')
<h1>{{ $baslik }}</h1>
<div class="alt">{{ $altBaslik }}</div>

<table>
    <tr><td class="lbl">İşyeri Unvanı</td><td><strong>{{ $firma?->unvan ?: '—' }}</strong></td><td class="lbl">Belge Tarihi</td><td>{{ $tarih }}</td></tr>
    <tr><td class="lbl">SGK Sicil / NACE</td><td>{{ $firma?->sgk_sicil_no ?: '—' }} / {{ $firma?->nace_kodu ?: '—' }}</td><td class="lbl">Tehlike Sınıfı</td><td>{{ config('isg.tehlike_siniflari.'.($firma?->tehlike_sinifi ?? ''), '—') }}</td></tr>
    <tr><td class="lbl">Adres</td><td colspan="3">{{ $firma?->adres ?: '—' }}</td></tr>
</table>

@if ($tur === 'iskur_hayati_tehlike')
    <div class="uyari">
        <strong>6331 Sayılı Kanun m.8/2:</strong> İşyerinde tespit edilen hayati tehlikenin makul süre içinde işveren tarafından giderilmemesi hâlinde durum Çalışma ve İş Kurumu İl Müdürlüğü'ne yazılı olarak bildirilir.
    </div>
    <h2>1. Hayati Tehlike Tespit ve Onaylı Defter Özeti</h2>
    <table>
        <tr><td class="lbl">Onaylı Defter Tebliğ Tarihi</td><td>{{ $veri['defter_tarihi'] ?? $tarih }}</td></tr>
        <tr><td class="lbl">Tespit Edilen Hayati Tehlike</td><td>{{ $veri['tespit_ozeti'] ?? '' }}</td></tr>
        <tr><td class="lbl">Ekler</td><td>1) Onaylı Defter Kırmızı Nüsha Sureti &nbsp;·&nbsp; 2) Saha Fotoğraf / Tespit Kayıtları</td></tr>
    </table>
    <p>Yukarıda bilgileri yer alan işyerinde çalışanların yaşamını doğrudan tehdit eden uygunsuzlukların işverene yazılı olarak bildirilmesine rağmen giderilmediği tespit edilmiş olup gereği yapılmak üzere bilgilerinize arz olunur.</p>
    <table class="imza">
        <tr>
            <td><strong>İş Güvenliği Uzmanı</strong><br>{{ $firma?->igu?->ad_soyad ?: 'Ad Soyad / Belge No' }}</td>
            <td><strong>İşyeri Hekimi</strong><br>{{ $firma?->isyeriHekimi?->ad_soyad ?: 'Ad Soyad / Belge No' }}</td>
        </tr>
    </table>

@elseif ($tur === 'kolluk_bildirimi')
    @php $kaza = $veri['kaza']; @endphp
    <h2>1. Kaza ve Kazazede Bilgileri</h2>
    <table>
        <tr><td class="lbl">Kazazede Ad Soyad / T.C.</td><td>{{ $kaza->calisan_ad_soyad ?: '—' }} / {{ $kaza->calisan_tc ?: '—' }}</td><td class="lbl">Kaza Tarihi / Saati</td><td>{{ $kaza->kaza_tarihi?->format('d.m.Y') ?? '—' }} {{ $kaza->kaza_saati ?? '' }}</td></tr>
        <tr><td class="lbl">Kaza Yeri / Bölüm</td><td>{{ $kaza->kaza_yeri ?: '—' }}</td><td class="lbl">Şiddet / Sonuç</td><td>{{ $kaza->siddet ?: 'Ağır / Yaralanmalı' }}</td></tr>
        <tr><td class="lbl">Olayın Oluş Şekli</td><td colspan="3">{{ $kaza->olay_ozeti ?: '—' }}</td></tr>
    </table>
    <h2>2. Kolluk Kuvvetleri (Polis / Jandarma) Bildirim Kaydı</h2>
    <table>
        <tr><td class="lbl">Bildirilen Kolluk Birimi</td><td>…………………………………… Polis / Jandarma Karakolu</td><td class="lbl">Bildirim Saati</td><td>…… : ……</td></tr>
        <tr><td class="lbl">Kolluk Tutanak / Kayıt No</td><td>……………………………………</td><td class="lbl">112 / Sağlık Sevk</td><td>……………………………………</td></tr>
    </table>
    <table class="imza">
        <tr>
            <td><strong>İşveren / İşveren Vekili</strong><br>{{ $firma?->isveren_vekili ?: $firma?->isveren_ad }}</td>
            <td><strong>İş Güvenliği Uzmanı</strong><br>{{ $firma?->igu?->ad_soyad }}</td>
            <td><strong>Teslim Alan Kolluk Görevlisi</strong><br>(Sicil No / İmza)</td>
        </tr>
    </table>

@elseif ($tur === 'meslek_hastaligi_sevk')
    @php $b = $veri['bildirim']; @endphp
    <h2>1. Sevk Edilen Çalışan ve Ön Tanı / Maruziyet Özeti</h2>
    <table>
        <tr><td class="lbl">Çalışan Ad Soyad</td><td><strong>{{ $b->calisan_ad_soyad ?: '—' }}</strong></td><td class="lbl">T.C. Kimlik No</td><td>{{ $b->calisan_tc ?: '—' }}</td></tr>
        <tr><td class="lbl">Görev / Maruziyet Alanı</td><td>{{ $b->calisan_gorevi ?: '—' }}</td><td class="lbl">Ön Tanı / ICD-10</td><td>{{ $b->meslek_hastaligi_tanisi ?: '—' }}</td></tr>
        <tr><td class="lbl">Maruziyet & Kök Neden Özeti</td><td colspan="3">{{ $b->notlar ?: 'İşyerindeki fiziksel/kimyasal/biyolojik maruziyet ve çalışma öyküsü ekteki sağlık dosyasında yer almaktadır.' }}</td></tr>
    </table>
    <p>6331 sayılı İSG Kanunu m.14/4 uyarınca meslek hastalığı ön tanısı konulan çalışanın kesin tanı ve mesleki nedensellik değerlendirmesi için <strong>SGK tarafından yetkilendirilen Sağlık Hizmet Sunucusu'na (Meslek Hastalıkları Hastanesi / Eğitim ve Araştırma / Üniversite Hastanesi)</strong> sevki uygundur.</p>
    <table class="imza">
        <tr>
            <td><strong>Sevk Eden İşyeri Hekimi</strong><br>{{ $firma?->isyeriHekimi?->ad_soyad ?: 'Ad Soyad / Diploma-Belge No' }}</td>
            <td><strong>Çalışan (Teslim Aldım)</strong><br>{{ $b->calisan_ad_soyad }}</td>
        </tr>
    </table>

@elseif ($tur === 'ramak_kala_defteri')
    <h2>Kayıtlı Ramak Kala ve İşyeri Olayları ({{ count($veri['kayitlar']) }} kayıt)</h2>
    <table>
        <thead>
            <tr>
                <th style="width:22px">#</th>
                <th style="width:65px">Tarih</th>
                <th style="width:78px">Tür</th>
                <th>Bölüm / Yer</th>
                <th>Olay Özeti</th>
                <th>Alınan / Planlanan Önlem</th>
                <th style="width:62px">Durum</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($veri['kayitlar'] as $i => $o)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $o->olay_tarihi?->format('d.m.Y') ?? '—' }}</td>
                    <td>{{ $o->olay_tipi ?: 'Ramak Kala' }}</td>
                    <td>{{ $o->olay_yeri ?: '—' }}</td>
                    <td>{{ $o->olay_ozeti ?: '—' }}</td>
                    <td>{{ $o->oneri_aksiyon ?? $o->notlar ?? '—' }}</td>
                    <td>{{ $o->durum ?: 'Açık' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" style="text-align:center;color:#64748b">Kayıtlı ramak kala / olay bulunmuyor.</td></tr>
            @endforelse
        </tbody>
    </table>
    <table class="imza">
        <tr>
            <td><strong>İş Güvenliği Uzmanı</strong><br>{{ $firma?->igu?->ad_soyad }}</td>
            <td><strong>İşyeri Hekimi</strong><br>{{ $firma?->isyeriHekimi?->ad_soyad }}</td>
            <td><strong>İşveren / Vekili</strong><br>{{ $firma?->isveren_vekili ?: $firma?->isveren_ad }}</td>
        </tr>
    </table>

@else
    <div class="uyari">
        <strong>Yasal Saklama Kilidi:</strong> {{ $veri['saklama_etiket'] ?? '40 yıl yasal saklama zorunludur.' }} Kayıtlar işyeri kapansa dahi SGK'ya devredilmek üzere muhafaza edilir.
    </div>
    <h2>1. Çalışma / Maruziyet Planı Bilgileri</h2>
    <table>
        <tr><td class="lbl">Sorumlu Uzman / Belge No</td><td>{{ $firma?->igu?->ad_soyad ?: '…………………………' }}</td><td class="lbl">Planlanan Başlangıç / Bitiş</td><td>……/……/20…… – ……/……/20……</td></tr>
        <tr><td class="lbl">Sınır Değer / Ölçüm</td><td colspan="3">{{ $tur === 'asbest_bildirim' ? 'Asbest lif konsantrasyonu ≤ 0,1 lif/cm³ (8 saatlik TWA) · İŞKUR ön bildirim + akredite lif ölçüm raporu zorunludur.' : 'Biyolojik Etken Grup 3/4 ilk kullanımda en az 30 gün önceden Çalışma ve İş Kurumu İl Müdürlüğü\'ne bildirilir.' }}</td></tr>
    </table>
    <h2>2. Maruz Kalabilecek / Görevli Çalışan Listesi</h2>
    <table>
        <thead><tr><th style="width:22px">#</th><th>Ad Soyad</th><th>T.C. No</th><th>Görevi / Bölüm</th><th>İmza</th></tr></thead>
        <tbody>
            @forelse ($veri['calisanlar']->take(25) as $i => $c)
                <tr><td>{{ $i + 1 }}</td><td>{{ $c->ad_soyad }}</td><td>{{ $c->tc ?: '—' }}</td><td>{{ $c->gorev ?: '—' }} / {{ $c->departman ?: '—' }}</td><td></td></tr>
            @empty
                <tr><td colspan="5" style="text-align:center;color:#64748b">Aktif çalışan kaydı bulunmuyor.</td></tr>
            @endforelse
        </tbody>
    </table>
    <table class="imza">
        <tr>
            <td><strong>İş Güvenliği Uzmanı</strong><br>{{ $firma?->igu?->ad_soyad }}</td>
            <td><strong>İşyeri Hekimi</strong><br>{{ $firma?->isyeriHekimi?->ad_soyad }}</td>
            <td><strong>İşveren / Vekili</strong><br>{{ $firma?->isveren_vekili ?: $firma?->isveren_ad }}</td>
        </tr>
    </table>
@endif
</body>
</html>
