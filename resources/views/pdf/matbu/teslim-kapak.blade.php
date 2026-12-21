<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 16px 24px; }
    * { font-family: "DejaVu Sans", sans-serif; }
    body { margin: 0; color: #0f172a; font-size: 8.5px; line-height: 1.35; }
    .kapak-tek { position: relative; height: 1074px; }
    .kapak-tek .teslim-alt { position: absolute; left: 0; right: 0; bottom: 0; }
    .teslim-alt { page-break-inside: avoid; }
    .ust { border-bottom: 2.5px double #1e3a8a; padding-bottom: 6px; margin-bottom: 8px; text-align: center; }
    .ust .ust-etiket { font-size: 7.8px; font-weight: bold; letter-spacing: .07em; color: #1d4ed8; text-transform: uppercase; }
    .ust h1 { font-size: 14px; margin: 3px 0 2px; color: #0f172a; }
    .ust .alt { font-size: 8.8px; color: #475569; }
    table.kunye { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.2px; }
    table.kunye td { border: 1px solid #cbd5e1; padding: 3px 6px; }
    table.kunye td.e { background: #f1f5f9; font-weight: bold; width: 18%; color: #1e293b; }
    h2 { font-size: 9.5px; color: #1e3a8a; border-bottom: 1.5px solid #cbd5e1; padding-bottom: 2px; margin: 7px 0 5px; text-transform: uppercase; }
    table.liste { width: 100%; border-collapse: collapse; font-size: 7.8px; margin-bottom: 8px; }
    table.liste th { background: #1e3a8a; color: #fff; padding: 3.5px 5px; text-align: left; border: 1px solid #1e3a8a; }
    table.liste td { border: 1px solid #cbd5e1; padding: 2.6px 5px; vertical-align: middle; }
    table.liste tr.grp td { background: #eff6ff; font-weight: bold; color: #1e3a8a; }
    .teslim-kutu { border: 1px solid #94a3b8; background: #f8fafc; border-radius: 3px; padding: 7px 9px; font-size: 8.1px; line-height: 1.42; margin-top: 6px; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 8px; }
    table.imza td { width: 50%; border: 1px solid #94a3b8; padding: 7px 9px; vertical-align: top; height: 74px; text-align: center; font-size: 8.2px; }
    .imza-baslik { font-weight: bold; color: #1e293b; margin-bottom: 3px; }
    .kase-img { max-height: 40px; max-width: 125px; margin-top: 3px; }
</style>
</head>
<body>
@php $tekSayfaMi = count($icindekiler) <= 25; @endphp
<div class="{{ $tekSayfaMi ? 'kapak-tek' : '' }}">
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

<div class="teslim-alt">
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
                    <div style="margin-top:22px;color:#64748b">İmza / Kaşe</div>
                @endif
            </td>
            <td>
                <div class="imza-baslik">TESLİM ALAN (İŞVEREN / İŞVEREN VEKİLİ)</div>
                <div>Ad Soyad: ........................................</div>
                <div style="margin-top:4px">Tarih: {{ $matbuTarih }}</div>
                <div style="margin-top:14px;color:#64748b">İmza / Kaşe</div>
            </td>
        </tr>
    </table>
</div>
</div>
</body>
</html>
