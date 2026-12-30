{{-- Ortam Ölçümleri Değerlendirme ve Takip Raporu — İş Hijyeni Ölçüm, Test ve Analizleri
     Hakkında Yönetmelik (RG 27.01.2023/32086). A4 yatay. --}}
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; }
    @page { margin: 20px 24px; }
    body { margin: 0; color: #111; font-size: 8px; line-height: 1.35; }
    h1 { font-size: 13px; text-align: center; margin: 0 0 2px; color: #0f172a; }
    h2 { font-size: 9px; margin: 9px 0 4px; color: #0f766e; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; }
    .alt { text-align: center; color: #475569; font-size: 7.8px; margin-bottom: 8px; }
    .uyari-kirmizi { background: #fef2f2; border: 1px solid #dc2626; color: #991b1b; padding: 5px 8px; margin-bottom: 8px; font-weight: bold; font-size: 8px; }
    .uyari-sari { background: #fffbeb; border: 1px solid #d97706; color: #92400e; padding: 5px 8px; margin-bottom: 8px; font-size: 7.8px; }
    .gorus { background: #f8fafc; border-left: 3px solid #0f766e; padding: 5px 8px; margin-bottom: 8px; font-size: 7.8px; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.8px; }
    .kunye td { border: 1px solid #94a3b8; padding: 3px 6px; }
    .kunye td.e { background: #f1f5f9; font-weight: bold; width: 12%; }
    table.liste { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    table.liste th, table.liste td { border: 1px solid #777; padding: 3px 4px; vertical-align: top; }
    table.liste th { background: #e2e8f0; text-align: left; font-size: 7.3px; }
    .s-uygun { color: #15803d; font-weight: bold; }
    .s-asim { color: #b91c1c; font-weight: bold; }
    .s-sinir { color: #b45309; font-weight: bold; }
    .s-bekliyor { color: #6b7280; }
    .yasal { margin-top: 8px; font-size: 7.2px; color: #475569; }
    .imza { margin-top: 20px; width: 100%; border-collapse: collapse; font-size: 8px; page-break-inside: avoid; }
    .imza td { border-top: 1px solid #111; padding-top: 4px; text-align: center; width: 33%; }
</style>
</head>
<body>

@include('pdf.partials.mehse-antet-serit')
@include('pdf.partials.belge-no', ['belgeNo' => \App\Support\BelgeNo::uret('OOL', now(), $firma?->id)])
<h1>İŞ HİJYENİ / ORTAM ÖLÇÜMLERİ DEĞERLENDİRME VE TAKİP RAPORU</h1>
<div class="alt">İş Hijyeni Ölçüm, Test ve Analizleri Hakkında Yönetmelik (RG 27.01.2023/32086) · 6331 Sayılı Kanun m.10</div>

@if (! empty($labYetkiBilgi['uyari'] ?? null))
    <div class="{{ ($labYetkiDurumu ?? 'evet') === 'hayir' ? 'uyari-kirmizi' : 'uyari-sari' }}">
        {{ $labYetkiBilgi['uyari'] }}
    </div>
@endif

<table class="kunye">
    <tr>
        <td class="e">İşyeri</td><td>{{ $firma?->unvan ?: '—' }}</td>
        <td class="e">SGK Sicil No</td><td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
        <td class="e">Rapor Tarihi</td><td>{{ now()->format('d.m.Y') }}</td>
    </tr>
    <tr>
        <td class="e">Lab. Yetki</td>
        <td colspan="3">{{ $labYetkiBilgi['etiket'] ?? 'İSGÜM / TÜRKAK Yeterlik Belgesi Doğrulandı' }}</td>
        <td class="e">Saklama Süresi</td>
        <td>En az 10 yıl (özel mevzuat saklıdır)</td>
    </tr>
    @if ($olcum->genel_not)
        <tr><td class="e">Genel Not</td><td colspan="5">{{ $olcum->genel_not }}</td></tr>
    @endif
</table>

@if (! empty($degerlendirmeGorusu))
    <div class="gorus">
        <strong>Değerlendirme Görüşü:</strong> {{ $degerlendirmeGorusu }}
    </div>
@endif

@if (! empty($kategoriOzeti))
    <h2>1. Kategori Bazlı Uygunluk Özeti</h2>
    <table class="liste">
        <thead>
            <tr>
                <th>Kategori</th>
                <th style="width:55px;text-align:center">Toplam</th>
                <th style="width:55px;text-align:center">Uygun</th>
                <th style="width:75px;text-align:center">Önlem Gerekli</th>
                <th style="width:65px;text-align:center">Sınır Dışı</th>
                <th style="width:65px;text-align:center">Bekliyor</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($kategoriOzeti as $ko)
                <tr>
                    <td><strong>{{ $ko['ad'] }}</strong></td>
                    <td style="text-align:center">{{ $ko['toplam'] }}</td>
                    <td style="text-align:center" class="s-uygun">{{ $ko['uygun'] }}</td>
                    <td style="text-align:center" class="s-sinir">{{ $ko['sinir'] }}</td>
                    <td style="text-align:center" class="s-asim">{{ $ko['asim'] }}</td>
                    <td style="text-align:center" class="s-bekliyor">{{ $ko['bekliyor'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if (! empty($kimyasalSinerji))
    @foreach ($kimyasalSinerji as $sin)
        <div class="{{ $sin['asim'] ? 'uyari-kirmizi' : 'uyari-sari' }}">
            Çoklu Kimyasal Toplam Etki Oranı (∑ Ci/OELi = {{ number_format($sin['toplam_oran'], 2, ',', '.') }}): {{ $sin['mesaj'] }}
        </div>
    @endforeach
@endif

<h2>2. Ölçüm Sonuçları ve Termin Takip Listesi</h2>
<table class="liste">
    <thead>
        <tr>
            <th style="width:16px">#</th>
            <th>Ölçüm Parametresi</th>
            <th style="width:72px">Grup</th>
            <th style="width:78px">Bölge / Nokta</th>
            <th style="width:28px">Periyot</th>
            <th style="width:48px">Ölçüm Tarihi</th>
            <th style="width:98px">Laboratuvar / Yetki &amp; Rapor No</th>
            <th style="width:82px">Ölçülen / Sınır-Eylem Değeri</th>
            <th style="width:68px">Sonuç</th>
            <th style="width:48px">Sonraki Ölçüm</th>
            <th style="width:48px">Durum</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($olcum->olcumler ?? [] as $i => $m)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>
                    <strong>{{ $m['parametre'] ?? '' }}</strong>
                    @if (! empty($m['not']))
                        <br><span style="color:#475569;font-size:6.8px">{{ $m['not'] }}</span>
                    @endif
                </td>
                <td>{{ $m['grup'] ?? '' }}</td>
                <td>
                    {{ $m['bolge'] ?? '—' }}
                    @if (!empty($m['calisan_ad'])) <br><span style="color:#475569">Kişi: {{ $m['calisan_ad'] }}</span> @endif
                </td>
                <td style="text-align:center">{{ $m['periyot_ay'] ?? '' }} ay</td>
                <td>{{ !empty($m['olcum_tarihi']) ? \Illuminate\Support\Carbon::parse($m['olcum_tarihi'])->format('d.m.Y') : '—' }}</td>
                <td>
                    {{ $m['laboratuvar'] ?? '—' }}
                    @if (!empty($m['yetki_no'])) <br><span style="color:#1e40af">Yetki/TÜRKAK: {{ $m['yetki_no'] }}</span> @endif
                    @if (!empty($m['rapor_no'])) <br><span style="color:#555">{{ $m['rapor_no'] }}</span> @endif
                </td>
                <td>
                    {{ $m['olculen_deger'] ?? '—' }}{{ !empty($m['belirsizlik']) ? ' ± '.$m['belirsizlik'] : '' }}{{ !empty($m['birim']) ? ' '.$m['birim'] : '' }}
                    @if (!empty($m['sinir_deger']))
                        @php $gurultuEylem = str_contains(\App\Support\TurkceMetin::kucuk((string) ($m['parametre'] ?? '')), 'gürültü') && is_numeric($m['sinir_deger']) && (float) $m['sinir_deger'] <= 85; @endphp
                        <br><span style="color:#555">{{ $gurultuEylem ? 'Eylem: '.$m['sinir_deger'].' (Sınır: 87)' : 'Sınır: '.$m['sinir_deger'] }}{{ !empty($m['birim']) ? ' '.$m['birim'] : '' }}</span>
                    @endif
                </td>
                <td class="s-{{ $m['sonuc'] ?? 'bekliyor' }}">
                    {{ $sonuclar[$m['sonuc'] ?? 'bekliyor'] ?? ($m['sonuc'] ?? '') }}
                    @php
                        $gurultuParam = str_contains(\App\Support\TurkceMetin::kucuk((string) ($m['parametre'] ?? '')), 'gürültü')
                            || str_contains(\App\Support\TurkceMetin::kucuk((string) ($m['birim'] ?? '')), 'db');
                        $gurultuSeviye = $gurultuParam ? \App\Models\OrtamOlcumu::gurultuEylemSeviyesi($m['olculen_deger'] ?? null) : null;
                    @endphp
                    @if ($gurultuSeviye && $gurultuSeviye['kod'] !== 'uygun')
                        <br><span style="font-size:6.5px;font-weight:normal;color:#334155">{{ $gurultuSeviye['etiket'] }}</span>
                    @endif
                </td>
                <td>{{ !empty($m['sonraki_olcum_tarihi']) ? \Illuminate\Support\Carbon::parse($m['sonraki_olcum_tarihi'])->format('d.m.Y') : '—' }}</td>
                <td>{{ config('isg.ortam_olcum.termin_durumlari.'.\App\Models\OrtamOlcumu::terminDurumu($m)) }}@if (!empty($m['gecmis']))<br><span style="color:#555">{{ count($m['gecmis']) }} önceki</span>@endif</td>
            </tr>
        @empty
            <tr><td colspan="11" style="text-align:center;color:#888">Ölçüm girilmemiş.</td></tr>
        @endforelse
    </tbody>
</table>

@php
    $aksiyonlar = array_values(array_filter($olcum->olcumler ?? [], fn (array $m) => in_array($m['sonuc'] ?? '', ['asim', 'sinir'], true) || ! empty($m['eylem_onlemler'])));
@endphp

@if ($aksiyonlar !== [])
    <h2>3. Yapılacaklar ve Düzeltici Faaliyet Planı</h2>
    <table class="liste">
        <thead>
            <tr>
                <th style="width:18px">No</th>
                <th style="width:155px">Yer ve Ölçüm</th>
                <th style="width:85px">Ölçülen / Sınır</th>
                <th>Alınacak Önlemler</th>
                <th style="width:80px">Sorumlu</th>
                <th style="width:55px">Bitiş Tarihi</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($aksiyonlar as $idx => $a)
                <tr>
                    <td>{{ $idx + 1 }}</td>
                    <td><strong>{{ $a['bolge'] ?? '—' }}</strong> · {{ $a['parametre'] ?? '' }}</td>
                    <td>{{ $a['olculen_deger'] ?? '—' }} / {{ $a['sinir_deger'] ?? '—' }} {{ $a['birim'] ?? '' }}</td>
                    <td>{{ ! empty($a['eylem_onlemler']) ? $a['eylem_onlemler'] : ($a['not'] ?? 'Kaynakta mühendislik önlemi + uygun KKD + doğrulama ölçümü') }}</td>
                    <td>{{ $a['eylem_sorumlu'] ?? 'İşveren / İSG' }}</td>
                    <td>{{ ! empty($a['eylem_termin']) ? \Illuminate\Support\Carbon::parse($a['eylem_termin'])->format('d.m.Y') : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

<p class="yasal">
    <strong>Dayanak Mevzuat ve Standartlar:</strong>
    {{ implode(' · ', $dayanaklar ?? ['6331 sayılı Kanun m.10', 'İş Hijyeni Ölçüm, Test ve Analizleri Hakkında Yönetmelik (RG 27.01.2023/32086)']) }}.
    <em>* "Sınıra Yakın" kimyasal ve toz ölçümlerinde %50 erken uyarı eşiğini gösterir; yasal sınır değildir, erken önlem için kullanılır.</em>
</p>

<table class="imza">
    <tr>
        <td>İş Güvenliği Uzmanı<br>{{ $firma?->igu?->ad_soyad ?: '' }}</td>
        <td>İşyeri Hekimi<br>{{ $firma?->isyeriHekimi?->ad_soyad ?: '' }}</td>
        <td>İşveren / İşveren Vekili<br>{{ $firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '') }}</td>
    </tr>
</table>

</body>
</html>
