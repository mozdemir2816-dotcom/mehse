<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 26px 32px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 9.5px; line-height: 1.45; }
    .ust { border-bottom: 3px double #1e3a8a; padding-bottom: 10px; margin-bottom: 14px; text-align: center; }
    .ust .ust-etiket { font-size: 8.5px; font-weight: bold; letter-spacing: .08em; color: #1d4ed8; text-transform: uppercase; }
    .ust h1 { font-size: 16px; margin: 4px 0 3px; color: #0f172a; }
    .ust .alt { font-size: 9.5px; color: #475569; }
    table.kunye { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 9px; }
    table.kunye td { border: 1px solid #cbd5e1; padding: 4.5px 7px; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 19%; color: #1e293b; }
    h2 { font-size: 10.5px; color: #1e3a8a; border-bottom: 1.5px solid #cbd5e1; padding-bottom: 3px; margin: 12px 0 6px; text-transform: uppercase; }
    table.liste { width: 100%; border-collapse: collapse; font-size: 8.5px; margin-bottom: 12px; }
    table.liste th { background: #1e3a8a; color: #fff; padding: 4.5px 6px; text-align: left; border: 1px solid #1e3a8a; }
    table.liste td { border: 1px solid #cbd5e1; padding: 4px 6px; vertical-align: top; }
    table.liste tr.grp td { background: #eff6ff; font-weight: bold; color: #1e3a8a; }
    .teslim-kutu { border: 1px solid #94a3b8; background: #f8fafc; border-radius: 4px; padding: 9px 11px; font-size: 8.8px; line-height: 1.5; margin-top: 10px; page-break-inside: avoid; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 14px; page-break-inside: avoid; }
    table.imza td { width: 50%; border: 1px solid #94a3b8; padding: 8px 10px; vertical-align: top; height: 82px; text-align: center; font-size: 8.8px; }
    .imza-baslik { font-weight: bold; color: #1e293b; margin-bottom: 4px; }
    .kase-img { max-height: 44px; max-width: 130px; margin-top: 4px; }
</style>
</head>
<body>
@include('pdf.partials.mehse-antet-serit')

<div class="ust">
    <div class="ust-etiket">6331 Sayılı İş Sağlığı ve Güvenliği Kanunu · Başlangıç &amp; Matbu Evrak Klasörü</div>
    <h1>İŞYERİ İSG MATBU EVRAK PAKETİ VE TESLİM TUTANAĞI</h1>
    <div class="alt">{{ $firma->unvan }}</div>
</div>

<table class="kunye">
    <tr>
        <td class="e">İşyeri Unvanı</td><td colspan="3"><strong>{{ $firma->unvan }}</strong></td>
    </tr>
    <tr>
        <td class="e">SGK Sicil No</td><td>{{ $firma->sgk_sicil_no ?: '........................................' }}</td>
        <td class="e">NACE / Tehlike</td><td>{{ $firma->nace_kodu ?: '—' }} / <strong>{{ $firma->tehlikeSinifiEtiketi() }}</strong></td>
    </tr>
    <tr>
        <td class="e">İşveren / Vekili</td><td>{{ $firma->isveren_vekili ?: ($firma->isveren_ad ?: '........................................') }}</td>
        <td class="e">Teslim Tarihi</td><td><strong>{{ $matbuTarih }}</strong></td>
    </tr>
    <tr>
        <td class="e">Adres</td><td colspan="3">{{ $firma->adres ?: '....................................................................................' }}</td>
    </tr>
    <tr>
        <td class="e">Paket İçeriği</td><td><strong>{{ count($icindekiler) }} adet evrak</strong> ({{ $toplamSayfa }} sayfa)</td>
        <td class="e">Doldurma Modu</td><td>Tarih &amp; imzalar elle doldurulacaktır ({{ $kaseBas ? 'İGU/Hekim kaşeli' : 'Tamamen matbu/imzasız' }})</td>
    </tr>
</table>

<h2>Paket İçindekiler Listesi</h2>
<table class="liste">
    <thead>
        <tr>
            <th style="width:7%;text-align:center">#</th>
            <th style="width:24%">Klasör / Grup</th>
            <th>Evrak Adı</th>
            <th style="width:14%;text-align:center">Tür</th>
            <th style="width:12%;text-align:center">Sayfa</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($icindekiler as $i => $kalem)
            <tr>
                <td style="text-align:center">{{ $i + 1 }}</td>
                <td>{{ $kalem['grup'] }}</td>
                <td><strong>{{ $kalem['ad'] }}</strong></td>
                <td style="text-align:center">{{ $kalem['kaynak'] }}</td>
                <td style="text-align:center">{{ $kalem['sayfa_aralik'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<div class="teslim-kutu">
    <strong>EVRAK TESLİM VE TEBLİĞ BEYANI:</strong> Yukarıda dökümü yer alan toplam <strong>{{ count($icindekiler) }} adet</strong>
    İSG evrakı (matbu formlar, planlar, talimatlar ve yasal kayıt şablonları) işyerinde 6331 sayılı İSG Kanunu kapsamında
    kullanılmak, ilgili personel ve görevlilere imzalatılarak işyeri İSG dosyasında muhafaza edilmek üzere eksiksiz olarak
    teslim edilmiştir. Tarih ve imza alanları fiili uygulama gününde kalemle doldurulacaktır.
</div>

<table class="imza">
    <tr>
        <td>
            <div class="imza-baslik">TESLİM EDEN (İSG UZMANI / OSGB)</div>
            <div>Ad Soyad: {{ $kaseBas ? ($igu?->ad_soyad ?: '........................................') : '........................................' }}</div>
            @if ($kaseBas && $iguKase)
                <img src="{{ $iguKase }}" class="kase-img" alt="İGU Kaşe">
            @else
                <div style="margin-top:26px;color:#64748b">İmza / Kaşe</div>
            @endif
        </td>
        <td>
            <div class="imza-baslik">TESLİM ALAN (İŞVEREN / İŞVEREN VEKİLİ)</div>
            <div>Ad Soyad: ........................................</div>
            <div style="margin-top:6px">Tarih: {{ $matbuTarih }}</div>
            <div style="margin-top:16px;color:#64748b">İmza / Kaşe</div>
        </td>
    </tr>
</table>
</body>
</html>
