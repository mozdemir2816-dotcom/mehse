<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 9.5px; }
    .sayfa { padding: 20px 26px; }
    .baslik { text-align: center; border-bottom: 3px double #b91c1c; padding-bottom: 7px; margin-bottom: 10px; }
    .baslik h1 { font-size: 14.5px; margin: 0 0 3px; color: #b91c1c; }
    .baslik .alt { font-size: 8px; color: #666; }
    .baslik .firma { font-size: 10px; margin-top: 3px; font-weight: bold; }
    h2 { font-size: 10px; margin: 12px 0 5px; color: #b91c1c; border-bottom: 1px solid #ddd; padding-bottom: 2px; }
    table.kunye { width: 100%; border-collapse: collapse; font-size: 8.6px; margin-bottom: 4px; }
    table.kunye td { border: 1px solid #999; padding: 3.5px 6px; }
    table.kunye td.e { background: #f0f0f0; font-weight: bold; width: 17%; }
    p.ozet { font-size: 9px; text-align: justify; border: 1px solid #ccc; padding: 5px 7px; margin: 0 0 4px; background: #fafafa; }
    table.tbl { width: 100%; border-collapse: collapse; font-size: 8.6px; margin-bottom: 6px; }
    table.tbl th, table.tbl td { border: 1px solid #999; padding: 3.5px 5.5px; text-align: left; vertical-align: top; }
    table.tbl th { background: #b91c1c; color: #fff; font-size: 8px; }
    table.tbl tr.kok td { background: #fef9c3; font-weight: bold; }
    table.tbl tr.olay-ani td { background: #fee2e2; color: #991b1b; font-weight: bold; }
    .badge-olay { display: inline-block; padding: 1px 4px; border-radius: 2px; background: #b91c1c; color: #fff; font-size: 7px; font-weight: bold; }
    .fb-svg-wrap { text-align: center; margin: 4px 0 6px; }
    .fb-svg-wrap img { width: 100%; max-width: 100%; height: auto; }
    .fb { width: 100%; border-collapse: collapse; table-layout: fixed; margin-bottom: 4px; }
    .fb td { vertical-align: top; padding: 0; }
    .fb .kat { border: 1px solid #cbd5e1; border-radius: 3px; margin: 2px; padding: 3px 5px; }
    .fb .kat h3 { margin: 0 0 2px; font-size: 7.8px; background: #f1f5f9; padding: 2px 4px; }
    .fb .kat ul { margin: 1px 0 0; padding-left: 11px; font-size: 7.3px; line-height: 1.25; }
    .fb .kat .bos { color: #94a3b8; font-style: italic; font-size: 7px; }
    .hiyerarsi-kutu { border: 1px solid #cbd5e1; border-radius: 4px; padding: 5px 7px; margin-bottom: 6px; font-size: 8px; background: #f8fafc; }
    .hiyerarsi-kutu.guclu { border-color: #16a34a; background: #f0fdf4; color: #166534; }
    .hiyerarsi-kutu.zayif { border-color: #d97706; background: #fffbeb; color: #92400e; }
    .durum-acik { color: #b45309; font-weight: bold; }
    .durum-devam { color: #2563eb; font-weight: bold; }
    .durum-tamamlandi { color: #15803d; font-weight: bold; }
    .imza { margin-top: 18px; width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    .imza td { width: 33%; text-align: center; font-size: 8.5px; padding: 0 6px; }
    .imza .rol { font-weight: bold; }
    .imza .unvan { color: #555; font-size: 7.5px; }
    .imza .kutu { border: 1px solid #999; height: 58px; margin-top: 4px; position: relative; }
    .imza .kutu img { max-height: 52px; max-width: 90%; position: absolute; top: 3px; left: 50%; margin-left: -45%; }
    .yasal { margin-top: 9px; font-size: 7.6px; color: #666; }
    .foto-sayfa { page-break-before: always; }
    .foto-sayfa img { max-width: 100%; max-height: 860px; }
</style>
</head>
<body>
<div class="sayfa">

    @include('pdf.partials.mehse-antet-serit')
    <div class="baslik">
        <h1>İŞ KAZASI İNCELEME VE KÖK NEDEN ANALİZ RAPORU</h1>
        <div class="alt">Zaman Çizelgesi • 5 Neden Analizi • Balık Kılçığı (Ishikawa 6M) • 5 Basamaklı Kontrol Hiyerarşisi (DÖF)</div>
        <div class="firma">{{ $firma?->unvan }}</div>
    </div>

    {{-- 1. GENEL BİLGİLER --}}
    <h2>1. GENEL BİLGİLER</h2>
    <table class="kunye">
        <tr>
            <td class="e">İşyeri SGK Sicil No</td><td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
            <td class="e">Tehlike Sınıfı</td><td>{{ $firma?->tehlikeSinifiEtiketi() ?? '—' }}</td>
        </tr>
        <tr>
            <td class="e">Kaza Tarihi</td><td>{{ $rapor->kaza_tarihi?->format('d.m.Y') ?: '—' }} {{ $rapor->kaza_saati ?: '' }}</td>
            <td class="e">Kaza Yeri</td><td>{{ $rapor->kaza_yeri ?: '—' }}</td>
        </tr>
        <tr>
            <td class="e">Kazazede</td><td>{{ $rapor->kazazede_ad_soyad ?: '—' }}@if ($rapor->kazazede_tc) (T.C.: {{ $rapor->kazazede_tc }})@endif</td>
            <td class="e">Görev</td><td>{{ $rapor->kazazede_gorev ?: '—' }}</td>
        </tr>
        <tr>
            <td class="e">Kıdem</td><td>{{ $rapor->kazazede_kidem ?: '—' }}</td>
            <td class="e">Durum</td><td>{{ $rapor->durumEtiketi() }}</td>
        </tr>
        <tr>
            <td class="e">Kaza Türü</td><td>{{ $rapor->kazaTuruEtiketi() }}</td>
            <td class="e">Ağırlık / Kayıp Gün</td><td>{{ $rapor->agirlikDerecesiEtiketi() }} @if ($rapor->kayip_gun_sayisi) · {{ $rapor->kayip_gun_sayisi }} gün @endif</td>
        </tr>
        <tr>
            <td class="e">Belge No</td><td>{{ $rapor->belge_no }}</td>
            <td class="e">SGK Bildirimi</td>
            <td>{{ $rapor->sgk_bildirimi_yapildi ? 'Yapıldı' : 'Yapılmadı' }}@if ($rapor->sgk_bildirimi_yapildi && $rapor->sgk_bildirim_tarihi) ({{ $rapor->sgk_bildirim_tarihi->format('d.m.Y') }}) @endif
                @if ($rapor->sgkSonTarih())
                    <br><span style="font-size:7.2px;color:{{ $rapor->sgkBildirimiGecikti() ? '#c8102e' : '#555' }}">Yasal son gün: {{ $rapor->sgkSonTarih()->format('d.m.Y') }} (3 iş günü){{ $rapor->sgkBildirimiGecikti() ? ' · SÜRE AŞILDI' : '' }}</span>
                @endif
            </td>
        </tr>
    </table>
    <div style="font-weight:bold;font-size:8.2px;color:#555;margin:5px 0 2px">KAZA ÖZETİ</div>
    <p class="ozet">{{ $rapor->kaza_tanimi ?: '—' }}</p>

    @if ($rapor->yaralanmaSatirlari())
        <div style="font-weight:bold;font-size:8.2px;color:#555;margin:5px 0 2px">YARALANMA(LAR)</div>
        <table class="tbl">
            <tr><th style="width:28%">Vücut Bölgesi</th><th style="width:28%">Yaralanma Türü</th><th>Açıklama</th></tr>
            @foreach ($rapor->yaralanmaSatirlari() as $y)
                <tr><td>{{ $y['bolge'] }}</td><td>{{ $y['tur'] }}</td><td>{{ $y['aciklama'] ?: '—' }}</td></tr>
            @endforeach
        </table>
    @endif

    @if ($rapor->kinneyDoluMu())
        @php $kinney = $rapor->kinneySonucu() @endphp
        <div style="font-weight:bold;font-size:8.2px;color:#555;margin:5px 0 2px">KAZANIN RİSK PUANI (FINE-KINNEY)</div>
        <table class="tbl">
            <tr><th>Olasılık</th><th>Frekans</th><th>Şiddet</th><th>Puan</th><th>Düzey</th></tr>
            <tr>
                <td>{{ $rapor->kinney_olasilik }}</td>
                <td>{{ $rapor->kinney_frekans }}</td>
                <td>{{ $rapor->kinney_siddet }}</td>
                <td>{{ $kinney['puan'] }}</td>
                <td>{{ $kinney['duzey'] }}</td>
            </tr>
        </table>
    @endif

    {{-- ZAMAN ÇİZELGESİ --}}
    @php $zamanlar = $rapor->zamanCizelgesiSatirlari(); @endphp
    @if ($zamanlar !== [])
        <h2>KRONOLOJİK OLAY ZAMAN ÇİZELGESİ</h2>
        <table class="tbl">
            <tr><th style="width:55px">Saat</th><th style="width:72px">Aşama</th><th>Olay Adımı / Açıklama</th></tr>
            @foreach ($zamanlar as $z)
                <tr class="{{ $z['olay_ani'] ? 'olay-ani' : '' }}">
                    <td>{{ $z['saat'] ?: '—' }}</td>
                    <td>@if ($z['olay_ani'])<span class="badge-olay">OLAY ANI</span>@else Adım @endif</td>
                    <td>{{ $z['aciklama'] ?: '—' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- 2. 5 NEDEN & PARALEL KÖK NEDEN ZİNCİRLERİ --}}
    <h2>2. KÖK NEDEN ANALİZİ (5 NEDEN)</h2>
    <table class="tbl">
        <tr><th style="width:22px">#</th><th style="width:36%">Soru</th><th>Yanıt</th></tr>
        @foreach ($rapor->besNedenSatirlari() as $s)
            <tr class="{{ $s['no'] === 5 ? 'kok' : '' }}">
                <td>{{ $s['no'] }}</td>
                <td>{{ $s['soru'] }}</td>
                <td>{{ $s['yanit'] ?: '—' }}</td>
            </tr>
        @endforeach
    </table>

    @foreach ($rapor->ekKokNedenZincirleri() as $zIdx => $zincir)
        <div style="font-weight:bold;font-size:8.2px;color:#991b1b;margin:5px 0 2px">PARALEL KÖK NEDEN ZİNCİRİ #{{ $zIdx + 1 }}: {{ $zincir['baslangic'] }}</div>
        <table class="tbl">
            <tr><th style="width:76px">Katman</th><th>Açıklama</th></tr>
            @foreach ($zincir['adimlar'] as $aIdx => $adim)
                @php $sonMu = $aIdx === count($zincir['adimlar']) - 1; @endphp
                <tr class="{{ $sonMu ? 'kok' : '' }}">
                    <td>{{ $sonMu ? 'Kök Neden' : ($aIdx + 1).'. Neden?' }}</td>
                    <td>{{ $adim }}</td>
                </tr>
            @endforeach
        </table>
    @endforeach

    {{-- 3. BALIK KILÇIĞI (CANLI SVG + 6M TABLO) --}}
    <h2>3. BALIK KILÇIĞI (ISHIKAWA) — 6M MODELİ</h2>
    <div class="fb-svg-wrap">
        <img src="{{ \App\Support\KokNedenAnalizMotoru::balikKilcigiDataUri($rapor->balikKilcigiSaf(), $rapor->kaza_tanimi) }}" alt="Balık Kılçığı Diyagramı">
    </div>
    @php
        $kats = collect($rapor->balikKilcigiKategorileri())->keyBy('anahtar');
        $blok = function ($k) use ($kats) {
            $c = $kats[$k] ?? ['etiket' => $k, 'nedenler' => []];
            $h = '<div class="kat"><h3>'.e($c['etiket']).'</h3>';
            if (empty($c['nedenler'])) { $h .= '<div class="bos">— neden girilmedi —</div>'; }
            else { $h .= '<ul>'; foreach ($c['nedenler'] as $n) { $h .= '<li>'.e($n).'</li>'; } $h .= '</ul>'; }
            return $h.'</div>';
        };
    @endphp
    <table class="fb">
        <tr>
            <td style="width:33.3%">{!! $blok('insan') !!}</td>
            <td style="width:33.3%">{!! $blok('makine') !!}</td>
            <td style="width:33.3%">{!! $blok('metot') !!}</td>
        </tr>
        <tr>
            <td>{!! $blok('malzeme') !!}</td>
            <td>{!! $blok('olcum') !!}</td>
            <td>{!! $blok('cevre') !!}</td>
        </tr>
    </table>

    {{-- 4. DÖF & 5 BASAMAKLI KONTROL HİYERARŞİSİ --}}
    @php $hiyerarsi = $rapor->kontrolHiyerarsisiOzeti(); @endphp
    <h2>4. DÜZELTİCİ VE ÖNLEYİCİ FAALİYETLER (DÖF)</h2>
    @if ($hiyerarsi['toplam'] > 0)
        <div class="hiyerarsi-kutu {{ $hiyerarsi['durum'] }}">
            <strong>Kontrol Hiyerarşisi (5 Basamak):</strong> {{ $hiyerarsi['baslik'] }} — {{ $hiyerarsi['mesaj'] }}
        </div>
    @endif
    <table class="tbl">
        <tr><th style="width:20px">#</th><th style="width:115px">Kontrol Hiyerarşisi</th><th>Açıklama</th><th style="width:78px">Sorumlu</th><th style="width:58px">Hedef Tarih</th><th style="width:56px">Durum</th></tr>
        @forelse ($rapor->dofSatirlari() as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $rapor->dofTipEtiketi($d['tip'] ?? null) }}</td>
                <td>{{ $d['aciklama'] ?? '' }}</td>
                <td>{{ $d['sorumlu'] ?? '—' }}</td>
                <td>{{ !empty($d['hedef_tarih']) ? \Illuminate\Support\Carbon::parse($d['hedef_tarih'])->format('d.m.Y') : '—' }}</td>
                <td class="durum-{{ $d['durum'] ?? 'acik' }}">{{ $rapor->dofDurumEtiketi($d['durum'] ?? null) }}</td>
            </tr>
        @empty
            <tr><td colspan="6" style="color:#888">Düzeltici faaliyet tanımlanmadı.</td></tr>
        @endforelse
    </table>

    {{-- 5. FOTOĞRAF VE KRİTİK NOTLAR --}}
    <h2>5. FOTOĞRAF VE KRİTİK NOTLAR</h2>
    @if ($rapor->kritik_notlar)
        <p class="ozet">{{ $rapor->kritik_notlar }}</p>
    @endif
    @if ($rapor->taniklar)
        <table class="tbl">
            <tr><th style="width:22px">#</th><th>Tanık Ad Soyad</th><th style="width:35%">Görevi</th></tr>
            @foreach ($rapor->taniklar as $i => $t)
                <tr><td>{{ $i + 1 }}</td><td>{{ $t['ad_soyad'] ?? '' }}</td><td>{{ $t['gorev'] ?? '—' }}</td></tr>
            @endforeach
        </table>
    @endif
    @if (empty($rapor->kritik_notlar) && empty($rapor->taniklar) && empty($rapor->fotograflar))
        <p style="font-size:8.6px;color:#888">Ek not / tanık / fotoğraf girilmemiş.</p>
    @endif

    <table class="imza">
        <tr>
            <td>
                <div class="rol">HAZIRLAYAN</div><div class="unvan">İş Güvenliği Uzmanı</div>
                <div class="kutu">
                    @if ($rapor->rapor_hazirlayan_kase && is_file(storage_path('app/public/'.$rapor->rapor_hazirlayan_kase)))
                        @if ($imzali ?? true)<img src="{{ storage_path('app/public/'.$rapor->rapor_hazirlayan_kase) }}">@endif
                    @endif
                </div>
                <div style="font-size:8px;margin-top:2px">{{ $rapor->rapor_hazirlayan ?: ($firma?->igu?->ad_soyad ?: '') }}</div>
            </td>
            <td>
                <div class="rol">ONAYLAYAN</div><div class="unvan">İşyeri Hekimi</div>
                <div class="kutu">
                    @if ($rapor->isyeri_hekimi_dahil && $rapor->isyeri_hekimi_kase && is_file(storage_path('app/public/'.$rapor->isyeri_hekimi_kase)))
                        @if ($imzali ?? true)<img src="{{ storage_path('app/public/'.$rapor->isyeri_hekimi_kase) }}">@endif
                    @endif
                </div>
                <div style="font-size:8px;margin-top:2px">{{ $rapor->isyeri_hekimi_dahil ? ($rapor->isyeri_hekimi_adi ?: ($firma?->isyeriHekimi?->ad_soyad ?: '')) : '' }}</div>
            </td>
            <td>
                <div class="rol">İŞVEREN / VEKİLİ</div><div class="unvan">&nbsp;</div>
                <div class="kutu"></div>
                <div style="font-size:8px;margin-top:2px">{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '') }}</div>
            </td>
        </tr>
    </table>

    <p class="yasal">6331 Sayılı İş Sağlığı ve Güvenliği Kanunu Madde 14 ve İSG Risk Değerlendirmesi Yönetmeliği Madde 12 uyarınca düzenlenmiştir; bu olay sonrasında risk değerlendirmesi gözden geçirilir ve çalışanlar bilgilendirilir. Oluşturulma: {{ now()->format('d.m.Y') }}</p>

</div>

@foreach (($rapor->fotograflar ?? []) as $i => $foto)
    @if (is_file(storage_path('app/public/'.$foto)) || \Illuminate\Support\Facades\Storage::disk('public')->exists($foto))
        <div class="sayfa foto-sayfa">
            <div class="baslik"><h1>İŞ KAZASI İNCELEME RAPORU</h1><div class="firma">{{ $firma?->unvan }}</div></div>
            <div style="font-weight:bold;font-size:10px;margin-bottom:6px">KAZA YERİ FOTOĞRAFI {{ $i + 1 }}</div>
            <img src="{{ storage_path('app/public/'.$foto) }}">
        </div>
    @endif
@endforeach

</body>
</html>
