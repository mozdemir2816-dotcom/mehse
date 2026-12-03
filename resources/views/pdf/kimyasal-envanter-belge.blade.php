<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
    @page { margin: 20px 24px; }
    body { margin: 0; color: #0f172a; font-size: 8px; line-height: 1.38; }
    .ust { border-bottom: 2px solid #0f766e; padding-bottom: 6px; margin-bottom: 8px; }
    .ust h1 { font-size: 13.5px; margin: 0; color: #0f172a; letter-spacing: .02em; }
    .ust .alt { font-size: 7.6px; color: #475569; margin-top: 2px; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.8px; }
    .kunye td { border: 1px solid #cbd5e1; padding: 3.5px 6px; }
    .kunye td.lbl { background: #f1f5f9; font-weight: bold; width: 15%; color: #334155; }
    .uyari-kutu { border: 1px solid #dc2626; background: #fef2f2; padding: 5px 7px; margin-bottom: 8px; font-size: 7.5px; color: #991b1b; }
    h2 { font-size: 9.5px; color: #0f766e; margin: 10px 0 4px; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; }
    table.tbl { width: 100%; border-collapse: collapse; font-size: 7.3px; }
    table.tbl th, table.tbl td { border: 1px solid #94a3b8; padding: 3px 4px; vertical-align: top; word-wrap: break-word; }
    table.tbl th { background: #e2e8f0; text-align: left; font-weight: bold; color: #1e293b; }
    .rozet { display: inline-block; padding: 1px 4px; border-radius: 3px; font-size: 6.7px; font-weight: bold; }
    .r-danger { background: #fee2e2; color: #991b1b; }
    .r-warning { background: #fef3c7; color: #92400e; }
    .r-ok { background: #dcfce7; color: #166534; }
    .kart { border: 1px solid #94a3b8; border-radius: 4px; margin-bottom: 9px; page-break-inside: avoid; }
    .kart-baslik { background: #f1f5f9; padding: 5px 8px; border-bottom: 1px solid #cbd5e1; }
    .kart-baslik .ad { font-size: 9.5px; font-weight: bold; color: #0f172a; }
    .kart-baslik .meta { font-size: 7.2px; color: #475569; margin-top: 1px; }
    .kart-govde { padding: 6px 8px; }
    .kart-grid { width: 100%; border-collapse: collapse; font-size: 7.4px; }
    .kart-grid td { padding: 2.5px 5px; border: 1px solid #e2e8f0; vertical-align: top; }
    .kart-grid td.k { background: #f8fafc; font-weight: bold; width: 17%; color: #334155; }
    .ghs-icon { width: 24px; height: 24px; margin-right: 3px; vertical-align: middle; }
    .imza { margin-top: 18px; width: 100%; border-collapse: collapse; font-size: 8px; page-break-inside: avoid; }
    .imza td { border-top: 1px solid #334155; padding-top: 4px; text-align: center; width: 50%; }
    .dipnot { margin-top: 8px; font-size: 7px; color: #64748b; }
</style>
</head>
<body>

@include('pdf.partials.mehse-antet-serit')
<div class="ust">
    <h1>KİMYASAL MADDE ENVANTERİ {{ $bicim === 'tablo' ? '(TABLO)' : '(ÖZET TABLO + MADDE KARTLARI)' }}</h1>
    <div class="alt">Kimyasal Maddelerle Çalışmalarda Sağlık ve Güvenlik Önlemleri Hakkında Yönetmelik (RG 12.08.2013 - 28733) · KKDİK Yönetmeliği (m.27)</div>
</div>

<table class="kunye">
    <tr>
        <td class="lbl">İşyeri Unvanı</td><td><strong>{{ $firma->unvan }}</strong></td>
        <td class="lbl">SGK Sicil No</td><td>{{ $firma->sgk_sicil_no ?: '—' }}</td>
        <td class="lbl">Düzenleme Tarihi</td><td>{{ $tarih }}</td>
    </tr>
    <tr>
        <td class="lbl">Toplam Madde</td><td><strong>{{ $satirlar->count() }}</strong></td>
        <td class="lbl">GBF Tarihi Eksik</td><td>{{ $gbfTarihsiz }} / {{ $satirlar->count() }}</td>
        <td class="lbl">GBF PDF Dosyası Eksik</td><td>{{ $gbfDosyasiz }} / {{ $satirlar->count() }}</td>
    </tr>
</table>

@if ($uyumsuzluklar)
    <div class="uyari-kutu">
        <strong>DEPOLAMA UYUMSUZLUĞU TESPİT EDİLDİ:</strong>
        @foreach ($uyumsuzluklar as $u)
            <div>• <strong>{{ $u['baslik'] }}</strong> ({{ implode(', ', $u['maddeler']) }})</div>
        @endforeach
    </div>
@endif

@if ($bicim === 'tablo')
    <h2>Kimyasal Madde Envanter Tablosu ({{ count($seciliSutunlar) }} sütun)</h2>
    <table class="tbl">
        <thead>
            <tr>
                <th style="width:18px">#</th>
                @foreach ($seciliSutunlar as $k)
                    <th>{{ $sutunEtiketleri[$k] ?? $k }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($satirlar as $i => $s)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    @foreach ($seciliSutunlar as $k)
                        <td>{{ $s['degerler'][$k] ?? '—' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($seciliSutunlar) + 1 }}" style="text-align:center;color:#64748b">Kayıtlı kimyasal madde yok.</td></tr>
            @endforelse
        </tbody>
    </table>
@else
    <h2>1. Özet Envanter Tablosu</h2>
    <table class="tbl">
        <thead>
            <tr>
                <th style="width:18px">#</th>
                <th>Madde Adı</th>
                <th style="width:58px">CAS No</th>
                <th style="width:40px">Hâl</th>
                <th style="width:46px">Miktar</th>
                <th>Depolama Yeri</th>
                <th style="width:45px">Sinyal</th>
                <th style="width:72px">GHS</th>
                <th>H İfadeleri</th>
                <th style="width:52px">GBF Tarihi</th>
                <th style="width:42px">GBF PDF</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($satirlar as $i => $s)
                @php $d = $s['degerler']; @endphp
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td><strong>{{ $d['urun_adi'] }}</strong></td>
                    <td>{{ $d['cas_no'] }}</td>
                    <td>{{ $d['fiziksel_hal'] }}</td>
                    <td>{{ trim($d['miktar_sayi'].' '.($d['birim'] !== '—' ? $d['birim'] : '')) }}</td>
                    <td>{{ $d['depolama_yeri'] }}</td>
                    <td>
                        @if ($d['sinyal_kelime'] === 'Tehlike')
                            <span class="rozet r-danger">Tehlike</span>
                        @elseif ($d['sinyal_kelime'] === 'Dikkat')
                            <span class="rozet r-warning">Dikkat</span>
                        @else
                            —
                        @endif
                    </td>
                    <td>{{ $d['ghs'] }}</td>
                    <td>{{ $d['h_ifadeleri'] }}</td>
                    <td>{{ $d['sds_tarihi'] }}</td>
                    <td><span class="rozet {{ $s['model']->sdsVarMi() ? 'r-ok' : 'r-warning' }}">{{ $d['sds_durumu'] }}</span></td>
                </tr>
            @empty
                <tr><td colspan="11" style="text-align:center;color:#64748b">Kayıtlı kimyasal madde yok.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if ($satirlar->isNotEmpty())
        <h2>2. Teknik Madde Kartları (KKD, İlk Yardım, Depolama Uyumsuzluğu & Yangın)</h2>
        @foreach ($satirlar as $i => $s)
            @php
                /** @var \App\Models\KimyasalUrun $m */
                $m = $s['model'];
                $d = $s['degerler'];
                $ghsKodlar = $m->ghsKodlari();
            @endphp
            <div class="kart">
                <div class="kart-baslik">
                    <table style="width:100%;border-collapse:collapse">
                        <tr>
                            <td>
                                <div class="ad">{{ $i + 1 }}. {{ $m->urun_adi }}
                                    @if ($d['sinyal_kelime'] === 'Tehlike') <span class="rozet r-danger">TEHLİKE</span>
                                    @elseif ($d['sinyal_kelime'] === 'Dikkat') <span class="rozet r-warning">DİKKAT</span>
                                    @endif
                                </div>
                                <div class="meta">
                                    CAS: <strong>{{ $d['cas_no'] }}</strong> · EC: {{ $d['ec_no'] }} · UN: {{ $d['un_no'] }} · Formül: {{ $d['formul'] }} · Üretici: {{ $d['tedarikci'] }}
                                </div>
                            </td>
                            <td style="text-align:right;white-space:nowrap">
                                @foreach ($ghsKodlar as $gk)
                                    @if (isset($ghsDataUri[$gk]))
                                        <img src="{{ $ghsDataUri[$gk] }}" class="ghs-icon" alt="{{ strtoupper($gk) }}">
                                    @endif
                                @endforeach
                            </td>
                        </tr>
                    </table>
                </div>
                <div class="kart-govde">
                    <table class="kart-grid">
                        <tr>
                            <td class="k">Kullanım & Depolama</td>
                            <td><strong>Alan:</strong> {{ $d['kullanim_alani'] }} · <strong>Yer:</strong> {{ $d['depolama_yeri'] }} · <strong>Miktar:</strong> {{ $d['miktar_sayi'] }} {{ $d['birim'] !== '—' ? $d['birim'] : '' }}<br><strong>Koşul:</strong> {{ $d['depolama'] }}</td>
                            <td class="k">Birlikte Depolanmamalı</td>
                            <td style="color:#991b1b">{{ $d['uyumsuz'] }}</td>
                        </tr>
                        <tr>
                            <td class="k">H & P İfadeleri</td>
                            <td>
                                <strong>H:</strong> {{ $d['h_ifadeleri'] }}
                                @if ($s['h_listesi'])
                                    <div style="font-size:6.8px;color:#334155;margin-top:2px">
                                        @foreach ($s['h_listesi'] as $hl)
                                            <div>• <strong>{{ $hl['kod'] }}:</strong> {{ $hl['aciklama'] }}</div>
                                        @endforeach
                                    </div>
                                @endif
                                <div style="margin-top:2px"><strong>P:</strong> {{ $d['p_ifadeleri'] }}</div>
                            </td>
                            <td class="k">Gerekli KKD & Maruziyet</td>
                            <td><strong>KKD:</strong> {{ $d['kkd'] }}<br><strong>Sınır Değer:</strong> {{ $d['maruziyet'] }}<br><strong>Kanserojenlik:</strong> {{ $d['kanserojenlik'] }}</td>
                        </tr>
                        <tr>
                            <td class="k">İlk Yardım & Döküntü</td>
                            <td><strong>İlk Yardım:</strong> {!! nl2br(e($d['ilk_yardim'])) !!}<br><strong>Döküntü:</strong> {{ $d['dokulme'] }}</td>
                            <td class="k">Yangın & Patlama</td>
                            <td><strong>Parlama:</strong> {{ $d['parlama_noktasi'] }} · <strong>LEL/UEL:</strong> {{ $d['lel'] }} / {{ $d['uel'] }} · <strong>NFPA:</strong> {{ $d['nfpa'] }}<br><strong>Söndürme:</strong> {{ $d['yangin'] }}</td>
                        </tr>
                    </table>
                </div>
            </div>
        @endforeach
    @endif
@endif

<p class="dipnot">
    KKDİK Yönetmeliği (m.27) uyarınca her tehlikeli kimyasal için tedarikçiden temin edilen güncel, Türkçe ve Kimyasal Değerlendirme Uzmanı (Ek-18) onaylı Güvenlik Bilgi Formu (GBF/SDS) işyerinde çalışanların erişimine açık bulundurulmalıdır.
</p>

<table class="imza">
    <tr>
        <td>İş Güvenliği Uzmanı</td>
        <td>İşveren / İşveren Vekili</td>
    </tr>
</table>

</body>
</html>
