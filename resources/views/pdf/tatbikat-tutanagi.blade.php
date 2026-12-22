<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 10px; }
    .sayfa { padding: 22px 30px; }
    .baslik { text-align: center; border-bottom: 3px double #b91c1c; padding-bottom: 8px; margin-bottom: 10px; }
    .baslik h1 { font-size: 14px; margin: 0 0 3px; color: #7f1d1d; letter-spacing: .3px; }
    .baslik .firma { font-size: 11px; font-weight: bold; }
    .baslik .dayanak { font-size: 8px; color: #555; margin-top: 3px; }
    table.kunye { width: 100%; border-collapse: collapse; font-size: 9.5px; margin-bottom: 6px; }
    table.kunye td { border: 1px solid #999; padding: 3px 7px; vertical-align: top; }
    table.kunye td.e { background: #f3f4f6; font-weight: bold; width: 19%; }
    h2 { font-size: 10.5px; margin: 10px 0 4px; color: #fff; background: #b91c1c; padding: 3px 7px; }
    p.metin { font-size: 9.5px; text-align: justify; margin: 0 0 6px; line-height: 1.45; }
    table.liste { width: 100%; border-collapse: collapse; font-size: 9px; margin-bottom: 6px; }
    table.liste th, table.liste td { border: 1px solid #999; padding: 3px 6px; text-align: left; vertical-align: top; }
    table.liste th { background: #f3f4f6; }
    table.krono { width: 100%; border-collapse: collapse; font-size: 9.5px; margin-bottom: 6px; }
    table.krono td { border: 1px solid #999; padding: 5px 4px; text-align: center; width: 16.66%; }
    table.krono .k { font-size: 7.5px; color: #555; font-weight: bold; }
    table.krono .d { font-size: 12px; font-weight: bold; margin-top: 2px; }
    .iyi { color: #15803d; } .kotu { color: #b91c1c; }
    .bos { color: #888; }
    table.imza { margin-top: 18px; width: 100%; border-collapse: collapse; page-break-inside: avoid; }
    table.imza td { text-align: center; vertical-align: top; font-size: 9px; padding: 0 6px; }
    table.imza .alan { height: 52px; border-bottom: 1px solid #111; }
    table.imza .rol { font-weight: bold; margin-top: 3px; }
    .foto-sayfa { page-break-before: always; }
    table.foto { width: 100%; border-collapse: collapse; }
    table.foto td { width: 50%; padding: 4px; text-align: center; vertical-align: top; border: 1px solid #ddd; }
    table.foto img { max-width: 250px; max-height: 300px; }
    table.foto .alt { font-size: 8px; color: #555; margin-top: 2px; }
</style>
</head>
<body>
@php
    $t = $tutanak;
    $toplam = $t->toplamSureDk();
    $hedef = $t->hedefTahliyeDk();
    $tuttu = $t->hedefTuttuMu();
    $tahliye = $t->gerceklesenTahliyeDk();
    $ekipler = $t->raporEkipleri();
    $fotoDetaylari = $t->raporFotoDetaylari();
    $kontrolOzet = $t->kontrolOzeti();
    $belgeNo = $t->belgeNo();
    $belgeHash = $t->belgeHash();
    $sonrakiTatbikat = $t->sonrakiTatbikatTarihi();
    $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
    $sec = config('isg.tatbikat.degerlendirme_secenekleri');
    $temsilciAd = collect($firma?->calisanTemsilcisiSecimi?->secilenAdaylar() ?? [])->pluck('ad_soyad')->filter()->implode(', ');
    if ($temsilciAd === '' && $firma) {
        $tAtama = $firma->atamaYazilari()->where('rol_anahtari', 'calisan_temsilcisi')->latest('tarih')->first();
        $temsilciAd = collect($tAtama?->uyeler ?? [])->pluck('ad_soyad')->filter()->implode(', ');
    }
    $kaseBul = function (?string $yol): ?string {
        if (! $yol) {
            return null;
        }
        $tam = storage_path('app/public/'.$yol);

        return is_file($tam) ? $tam : null;
    };
    $imzalar = array_values(array_filter([
        ['rol' => 'İşveren / İşveren Vekili', 'ad' => $t->isverenAdi(), 'not' => 'İmza – Kaşe', 'kase' => $kaseBul($firma?->isveren_kase_gorseli)],
        ['rol' => 'İş Güvenliği Uzmanı', 'ad' => $t->iguAdi(), 'not' => 'İmza – Kaşe', 'kase' => $kaseBul($firma?->igu?->kase_gorseli)],
        $t->isyeri_hekimi_imzasi ? ['rol' => 'İşyeri Hekimi', 'ad' => $t->hekimAdi(), 'not' => 'İmza – Kaşe', 'kase' => $kaseBul($firma?->isyeriHekimi?->kase_gorseli)] : null,
        ['rol' => 'Çalışan Temsilcisi', 'ad' => $temsilciAd, 'not' => 'İmza', 'kase' => null],
        ['rol' => 'Tatbikat Koordinatörü', 'ad' => $t->tatbikat_koordinatoru, 'not' => 'İmza', 'kase' => null],
    ]));
@endphp
<div class="sayfa">

    @include('pdf.partials.mehse-antet-serit')
<div class="baslik">
        <h1>ACİL DURUM TATBİKAT TUTANAĞI</h1>
        <div class="firma">{{ $firma?->unvan }}</div>
        <div style="font-size:{{ $t->bilesikMi() ? '11px;font-weight:bold;color:#7f1d1d' : '10px' }};margin-top:2px">{{ \App\Models\TatbikatTutanagi::buyukHarf($t->senaryoEtiketi()) }}</div>
        <div class="dayanak">
            Belge No: <strong>{{ $belgeNo }}</strong> &nbsp;·&nbsp;
            İşyerlerinde Acil Durumlar Hakkında Yönetmelik Md. 13 ({{ \App\Support\TatbikatPeriyodu::periyotEtiketi($firma) }})
            @if ($sonrakiTatbikat) &nbsp;·&nbsp; Sonraki Zorunlu Tatbikat: <strong>{{ $sonrakiTatbikat->format('d.m.Y') }}</strong>@endif
        </div>
    </div>

    <h2>1. İŞYERİ KÜNYESİ</h2>
    <table class="kunye">
        <tr><td class="e">İşyeri Unvanı</td><td colspan="3">{{ $firma?->unvan ?: '—' }}</td></tr>
        <tr><td class="e">Adres</td><td colspan="3">{{ $firma?->adres ?: '—' }}</td></tr>
        <tr>
            <td class="e">SGK Sicil No</td><td>{{ $firma?->sgk_sicil_no ?: '—' }}</td>
            <td class="e">Tehlike Sınıfı</td><td>{{ $firma?->tehlike_sinifi ? $firma->tehlikeSinifiEtiketi() : '—' }}</td>
        </tr>
        <tr>
            <td class="e">Çalışan Sayısı</td><td>{{ $firma?->calisan_sayisi ?: '—' }}</td>
            <td class="e">Belge Tarihi</td><td>{{ $t->belge_tarihi?->format('d.m.Y') ?: '—' }}</td>
        </tr>
    </table>

    <h2>2. TATBİKAT BİLGİLERİ</h2>
    <table class="kunye">
        <tr>
            <td class="e">Tatbikat Türü</td><td>{{ $t->senaryoEtiketi() }}</td>
            <td class="e">Tatbikat Tarihi</td><td>{{ $t->tatbikat_tarihi?->format('d.m.Y') ?: '—' }}</td>
        </tr>
        @if ($t->bilesikMi())
            <tr><td class="e">Senaryo Akışı</td><td colspan="3"><b>{{ $t->senaryoAkisi() }}</b></td></tr>
        @endif
        <tr>
            <td class="e">Tatbikat Yeri</td><td>{{ $t->tatbikat_yeri ?: '—' }}</td>
            <td class="e">Toplanma Alanı</td><td>{{ $t->toplanma_alani ?: '—' }}</td>
        </tr>
        <tr>
            <td class="e">Niteliği</td><td>{{ $t->haberli_tatbikat ? 'Haberli' : 'Habersiz' }}, {{ $t->yillik_plan_dahilinde ? 'yıllık plan dahilinde' : 'plan dışı' }}</td>
            <td class="e">Katılımcı Sayısı</td><td>{{ $t->katilimciSayisi() ?: '—' }} kişi</td>
        </tr>
        <tr><td class="e">Tatbikat Koordinatörü</td><td colspan="3">{{ $t->tatbikat_koordinatoru ?: '—' }}</td></tr>
    </table>

    <h2>3. KRONOMETRE VE SÜRELER</h2>
    <table class="krono">
        <tr>
            <td><div class="k">Başlama</div><div class="d">{{ $t->baslama_saati ?: '—' }}</div></td>
            <td><div class="k">Bitiş</div><div class="d">{{ $t->bitis_saati ?: '—' }}</div></td>
            <td><div class="k">Toplam Süre</div><div class="d">{{ $toplam ? $toplam.' dk' : '—' }}</div></td>
            <td><div class="k">Hedef Tahliye</div><div class="d">{{ $hedef ? $hedef.' dk' : '—' }}</div></td>
            <td><div class="k">Gerçekleşen Tahliye</div><div class="d">{{ $tahliye ? $tahliye.' dk' : '—' }}</div>@if (! $t->tahliye_dk && $tahliye)<div class="k" style="text-transform:none">başlama–bitiş farkı</div>@endif</td>
            <td><div class="k">Sonuç</div>
                <div class="d {{ $tuttu === null ? '' : ($tuttu ? 'iyi' : 'kotu') }}" style="font-size:9.5px">
                    {{ $tuttu === null ? '—' : ($tuttu ? 'Hedef içinde' : ($tahliye - $hedef).' dk aşıldı') }}
                </div>
            </td>
        </tr>
    </table>

    <h2>4. TATBİKAT SENARYOSU</h2>
    @foreach (preg_split('/\R+/u', trim((string) $t->raporSenaryoMetni())) ?: [] as $paragraf)
        @if (preg_match('/^(\d+\.\s[^:]{3,90}):\s(.+)$/su', $paragraf, $asama))
            {{-- Bileşik senaryo aşaması: "2. Yangın ve duman — …: metin" --}}
            <p class="metin" style="margin-left:8px"><b style="color:#7f1d1d">{{ $asama[1] }}:</b> {{ $asama[2] }}</p>
        @else
            <p class="metin">{{ $paragraf !== '' ? $paragraf : '—' }}</p>
        @endif
    @endforeach

    <h2>5. GÖREV ALAN ACİL DURUM EKİPLERİ</h2>
    <table class="liste">
        <tr><th style="width:5%">#</th><th>Ad Soyad</th><th style="width:32%">Ekip</th><th style="width:22%">İmza</th></tr>
        @forelse ($ekipler as $i => $e)
            <tr><td>{{ $i + 1 }}</td><td>{{ $e['ad_soyad'] ?? '' }}</td><td>{{ $e['ekip'] ?? '—' }}</td><td></td></tr>
        @empty
            <tr><td colspan="4" class="bos">Ekip üyesi eklenmedi.</td></tr>
        @endforelse
        @if ($eksikEkip = $t->eksikEkipler())
            <tr><td colspan="4" class="kotu">Uyarı: Bu senaryoda {{ implode(', ', $eksikEkip) }} görev almalıdır — firmada tanımlı değil (Acil Durum Ekipleri).</td></tr>
        @endif
    </table>

    <h2>6. DEĞERLENDİRME KONTROL LİSTESİ @if ($kontrolOzet['oran'] !== null)<span style="font-weight:normal;font-size:8.5px"> — Başarı: %{{ $kontrolOzet['oran'] }} ({{ $kontrolOzet['evet'] }} Evet · {{ $kontrolOzet['kismen'] }} Kısmen · {{ $kontrolOzet['hayir'] }} Hayır)</span>@endif</h2>
    <table class="liste">
        <tr><th style="width:5%">#</th><th>Kontrol Sorusu</th><th style="width:14%">Sonuç</th></tr>
        @forelse (($t->degerlendirmeler ?? []) as $i => $d)
            @php $c = $d['cevap'] ?? null; @endphp
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $d['soru'] ?? '' }}</td>
                <td class="{{ $c === 'evet' ? 'iyi' : ($c === 'hayir' ? 'kotu' : '') }}" style="font-weight:bold">{{ $sec[$c] ?? '—' }}</td>
            </tr>
        @empty
            <tr><td colspan="3" class="bos">Değerlendirme yapılmadı.</td></tr>
        @endforelse
    </table>

    <h2>7. GÖZLEMLER VE GENEL DEĞERLENDİRME</h2>
    <p class="metin">{{ $t->gozlem ?: '—' }}</p>

    <h2>8. TESPİT EDİLEN EKSİKLİKLER VE DÜZELTİCİ / ÖNLEYİCİ FAALİYETLER (DÖF)</h2>
    <table class="liste">
        <tr><th style="width:5%">#</th><th>Tespit Edilen Eksiklik</th></tr>
        @forelse (($t->eksiklikler ?? []) as $i => $e)
            <tr><td>{{ $i + 1 }}</td><td>{{ $e }}</td></tr>
        @empty
            <tr><td colspan="2" class="bos">Eksiklik tespit edilmedi.</td></tr>
        @endforelse
    </table>
    <table class="liste">
        <tr><th style="width:5%">#</th><th>Yapılacak Düzeltici / Önleyici Faaliyet</th><th style="width:22%">Sorumlu</th><th style="width:13%">Termin</th><th style="width:10%">Durum</th></tr>
        @forelse (($t->dof_onerileri ?? []) as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $d['faaliyet'] ?? '' }}</td><td>{{ $d['sorumlu'] ?: '—' }}</td>
                <td>{{ filled($d['tarih'] ?? null) ? \Illuminate\Support\Carbon::parse($d['tarih'])->format('d.m.Y') : '—' }}</td>
                <td style="text-align:center;font-size:8px">{{ filled($d['bulgu_id'] ?? null) ? 'DÖF #'.$d['bulgu_id'] : '' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="bos">Düzeltici / önleyici faaliyet önerisi eklenmedi.</td></tr>
        @endforelse
    </table>

    <h2>9. KATILIMCILAR</h2>
    <table class="liste">
        <tr><th style="width:5%">#</th><th>Ad Soyad</th><th style="width:18%">T.C. No</th><th style="width:24%">Görevi</th><th style="width:16%">İmza</th></tr>
        @forelse (($t->katilimcilar ?? []) as $i => $k)
            <tr><td>{{ $i + 1 }}</td><td>{{ $k['ad_soyad'] ?? '' }}</td><td>{{ $k['tc'] ?? '—' }}</td><td>{{ $k['gorev'] ?? '—' }}</td><td></td></tr>
        @empty
            <tr><td colspan="5" class="bos">Katılımcı listesi eklenmedi{{ $t->katilimci_sayisi ? ' (toplam '.$t->katilimci_sayisi.' kişi katıldı)' : '' }}.</td></tr>
        @endforelse
    </table>

    <table class="imza">
        <tr>
            @foreach ($imzalar as $idx => $im)
                <td style="width:{{ round(100 / count($imzalar), 2) }}%">
                    <div class="alan">
                        @if ($idx === 0 && ! empty($canliImza))
                            <img src="{{ $canliImza }}" style="max-height:46px;display:block;margin:2px auto">
                        @elseif (! empty($im['kase']))
                            <img src="{{ $im['kase'] }}" style="max-height:46px;display:block;margin:2px auto">
                        @endif
                    </div>
                    <div class="rol">{{ $im['rol'] }}</div>
                    <div>{{ $im['ad'] ?: '.............................' }}</div>
                    <div style="color:#666;font-size:8px">({{ $im['not'] }})</div>
                </td>
            @endforeach
        </tr>
    </table>

    <div style="margin-top:8px;font-size:7px;color:#64748b;text-align:right;font-family:DejaVu Sans Mono, monospace">
        @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;@endif
        {{ $belgeNo }} · SHA-256: {{ strtoupper($belgeHash) }}
    </div>
</div>

@if ($fotoDetaylari !== [])
    <div class="sayfa foto-sayfa">
        <div class="baslik">
            <h1>TATBİKAT FOTOĞRAFLARI</h1>
            <div class="firma">{{ $firma?->unvan }}</div>
            <div style="font-size:10px;margin-top:2px">{{ $t->senaryoEtiketi() }} — {{ $t->tatbikat_tarihi?->format('d.m.Y') }} · {{ $belgeNo }}</div>
        </div>
        <table class="foto">
            @foreach (array_chunk($fotoDetaylari, 2) as $s => $cift)
                <tr>
                    @foreach ($cift as $j => $f)
                        <td>
                            <img src="{{ $f['tam_yol'] }}">
                            <div class="alt">Fotoğraf {{ $s * 2 + $j + 1 }}{{ $f['aciklama'] !== '' ? ' — '.$f['aciklama'] : '' }}</div>
                        </td>
                    @endforeach
                    @if (count($cift) === 1)<td></td>@endif
                </tr>
            @endforeach
        </table>
    </div>
@endif

</body>
</html>
