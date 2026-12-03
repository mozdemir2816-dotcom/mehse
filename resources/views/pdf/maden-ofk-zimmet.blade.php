<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 9px; line-height: 1.4; }
    .sayfa { padding: 18px 24px; }
    .ust { display: table; width: 100%; border-bottom: 2px solid #7c2d12; padding-bottom: 6px; margin-bottom: 10px; }
    .ust .sol { display: table-cell; }
    .ust .sag { display: table-cell; text-align: right; font-size: 8.2px; color: #444; }
    .ust .firma { font-size: 10px; font-weight: bold; color: #7c2d12; }
    .ust h1 { font-size: 13px; margin: 2px 0 0; }
    .ozet { background: #fff7ed; border: 1px solid #fdba74; padding: 6px 10px; margin-bottom: 10px; font-size: 8.8px; }
    table.tablo { width: 100%; border-collapse: collapse; font-size: 8.5px; }
    table.tablo th, table.tablo td { border: 1px solid #9ca3af; padding: 4px 6px; vertical-align: middle; }
    table.tablo th { background: #7c2d12; color: #fff; text-align: left; }
    .dolmus { color: #dc2626; font-weight: bold; }
    .yaklasan { color: #b45309; font-weight: bold; }
    .gecerli { color: #15803d; font-weight: bold; }
</style>
</head>
<body>
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="ust">
        <div class="sol">
            <div class="firma">{{ $doc->ocak_adi ?: ($firma?->unvan ?: 'MADEN İŞLETMESİ') }}</div>
            <h1>OKSİJENLİ FERDİ KURTARICI (ÖFK) ENVANTERİ VE ZİMMET TUTANAĞI</h1>
        </div>
        <div class="sag">Belge No: {{ $doc->belge_no }}-OFK<br>Tarih: {{ now()->format('d.m.Y') }}<br>Dayanak: Maden İSG Yön. Ek-3 m.10.12 & Ek Madde 1 (EN 13794)</div>
    </div>

    <div class="ozet">
        <strong>ÖFK Envanter Durumu:</strong>
        Toplam Cihaz: <strong>{{ $ofkOzet['toplam'] }}</strong> &nbsp;·&nbsp;
        Geçerli: <strong class="gecerli">{{ $ofkOzet['gecerli'] }}</strong> &nbsp;·&nbsp;
        30 Gün İçinde Dolan: <strong class="yaklasan">{{ $ofkOzet['yaklasan'] }}</strong> &nbsp;·&nbsp;
        Süresi Dolan (Derhal Değiştir): <strong class="dolmus">{{ $ofkOzet['dolmus'] }}</strong> &nbsp;·&nbsp;
        SKT Girilmemiş: <strong class="yaklasan">{{ $ofkOzet['sktsiz'] }}</strong>
    </div>

    <table class="tablo">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:12%">Seri No</th>
                <th style="width:15%">Marka / Model</th>
                <th style="width:10%">Lot / Parti</th>
                <th style="width:9%">Üretim</th>
                <th style="width:9%">SKT</th>
                <th style="width:11%">SKT Durumu</th>
                <th style="width:18%">Zimmetli Çalışan</th>
                <th style="width:12%">Teslim İmza</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($doc->ofk_envanter ?: [] as $i => $o)
                @php
                    $skt = ! empty($o['skt']) ? \Carbon\Carbon::parse($o['skt']) : null;
                    $gun = $skt ? (int) now()->startOfDay()->diffInDays($skt->copy()->startOfDay(), false) : null;
                    $sinif = $gun === null ? 'gecerli' : ($gun < 0 ? 'dolmus' : ($gun <= 30 ? 'yaklasan' : 'gecerli'));
                    $etiket = $gun === null ? 'Belirtilmedi' : ($gun < 0 ? 'SÜRESİ DOLDU' : ($gun <= 30 ? $gun.' gün kaldı' : 'Geçerli'));
                @endphp
                <tr>
                    <td style="text-align:center">{{ $i + 1 }}</td>
                    <td><strong>{{ $o['seri_no'] ?? '—' }}</strong></td>
                    <td>{{ $o['marka_model'] ?? '—' }}</td>
                    <td>{{ $o['lot_no'] ?? '—' }}</td>
                    <td>{{ ! empty($o['uretim_tarihi']) ? \Carbon\Carbon::parse($o['uretim_tarihi'])->format('d.m.Y') : '—' }}</td>
                    <td>{{ $skt ? $skt->format('d.m.Y') : '—' }}</td>
                    <td class="{{ $sinif }}">{{ $etiket }}</td>
                    <td>{{ $o['calisan'] ?? 'Depo / Yedek' }}</td>
                    <td>&nbsp;</td>
                </tr>
            @empty
                <tr><td colspan="9" style="text-align:center;color:#6b7280;padding:12px">Kayıtlı ÖFK cihazı yok — elle doldurulmak üzere satır eklenebilir.</td></tr>
            @endforelse
        </tbody>
    </table>

    <p style="font-size:8px;color:#444;margin-top:10px">
        Teslim Beyanı: Yukarıda seri ve lot numarası belirtilen EN 13794 standartlı Oksijenli Ferdi Kurtarıcı (ÖFK) cihazını mührü sağlam,
        kullanıma hazır şekilde ve kullanım eğitimini almış olarak teslim aldım. Cihaz hasar/mühür açılması halinde derhal değişim için bildireceğimi beyan ederim.
    </p>
</div>
</body>
</html>
