<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 10.5px; }
    .sayfa { padding: 26px 32px; }
    .baslik { text-align: center; border-bottom: 3px double #111; padding-bottom: 10px; margin-bottom: 12px; }
    .baslik h1 { font-size: 15px; margin: 0 0 4px; }
    h2 { font-size: 11.5px; margin: 14px 0 5px; color: #7c3aed; border-bottom: 1px solid #7c3aed; padding-bottom: 3px; }
    table { width: 100%; border-collapse: collapse; font-size: 10px; margin-bottom: 8px; }
    td, th { border: 1px solid #999; padding: 5px 7px; vertical-align: top; text-align: left; }
    td.k { background: #f3f4f6; font-weight: bold; width: 22%; }
    .rozet { display: inline-block; padding: 2px 8px; border-radius: 8px; color: #fff; font-weight: bold; }
    .foto { width: 48%; display: inline-block; margin: 0 1% 8px 0; vertical-align: top; }
    .foto img { width: 100%; max-height: 280px; }
    .karsilastirma { width: 100%; border-collapse: collapse; page-break-inside: avoid; margin-bottom: 10px; }
    .karsilastirma th { text-align: center; font-size: 9.5px; padding: 5px; }
    .karsilastirma th.oncesi { background: #fef2f2; color: #991b1b; border-color: #fca5a5; }
    .karsilastirma th.sonrasi { background: #f0fdf4; color: #166534; border-color: #86efac; }
    .karsilastirma td { width: 50%; text-align: center; vertical-align: middle; padding: 8px; }
    .karsilastirma img { max-width: 100%; max-height: 230px; }
    .imza { page-break-inside: avoid; }
    .imza td { height: 52px; border: none; width: 50%; text-align: center; vertical-align: bottom; }
    .imza span { display: block; border-top: 1px solid #111; margin: 0 24px; padding-top: 3px; }
</style>
</head>
<body>
@php
    $skor = $b->skor();
    $renk = $b->oncelikRengi();

    $fotoCoz = static function (?string $yol): ?string {
        if (blank($yol)) {
            return null;
        }
        if (\Illuminate\Support\Facades\Storage::disk('local')->exists($yol)) {
            $tam = \Illuminate\Support\Facades\Storage::disk('local')->path($yol);
            if (is_file($tam)) {
                return $tam;
            }
        }
        if (\Illuminate\Support\Facades\Storage::disk('public')->exists($yol)) {
            $tam = \Illuminate\Support\Facades\Storage::disk('public')->path($yol);
            if (is_file($tam)) {
                return $tam;
            }
        }
        $pub = storage_path('app/public/'.$yol);

        return is_file($pub) ? $pub : null;
    };

    $tespitFotolari = collect($b->fotograflar ?? [])
        ->map(fn ($f) => $fotoCoz(is_string($f) ? $f : null))
        ->filter()
        ->values();

    $sonrasiYol = $fotoCoz($b->employer_proof_photo_path)
        ?: $fotoCoz($b->kapanis_kaniti_dosya)
        ?: $fotoCoz($b->isveren_kapanis_dosya);

    $oncesiYol = $tespitFotolari->first();
@endphp
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
    <div class="baslik">
        <h1>SAHA TESPİT TUTANAĞI / DÖF ARŞİV BELGESİ</h1>
        <div>{{ $firma?->unvan }}</div>
        <div style="font-size:9.5px;color:#555;margin-top:2px">Bulgu No: {{ $b->bulgu_no }} · {{ $b->created_at?->format('d.m.Y H:i') }}</div>
    </div>

    <h2>1. YER VE TEHLİKE</h2>
    <table>
        <tr><td class="k">Bölüm / Saha Alanı</td><td>{{ $b->bolum ?: '—' }}</td><td class="k">Gözlem Konumu</td><td>{{ $b->gozlem_konumu ?: '—' }}</td></tr>
        <tr><td class="k">Tehlike Kategorisi</td><td>{{ $b->kategori ?: '—' }}</td><td class="k">Tehlike</td><td>{{ $b->tehlike ?: '—' }}</td></tr>
        @if ($b->konumLinki())
            <tr><td class="k">GPS</td><td colspan="3">{{ $b->enlem }}, {{ $b->boylam }}</td></tr>
        @endif
    </table>

    <h2>2. UYGUNSUZLUK</h2>
    <p>{{ $b->uygunsuzluk }}</p>
    @if (filled($b->mevcut_onlemler))
        <p><strong>Mevcut önlemler:</strong> {{ $b->mevcut_onlemler }}</p>
    @endif

    <h2>3. RİSK (5×5)</h2>
    <table>
        <tr>
            <td class="k">Olasılık</td><td>{{ $b->olasilik }} — {{ config('isg.saha_bulgu.olasilik.'.$b->olasilik) }}</td>
            <td class="k">Şiddet</td><td>{{ $b->siddet }} — {{ config('isg.saha_bulgu.siddet.'.$b->siddet) }}</td>
        </tr>
        <tr><td class="k">Risk Skoru</td><td colspan="3"><span class="rozet" style="background:{{ $renk }}">{{ $skor }} — {{ $b->oncelikEtiketi() }}</span></td></tr>
    </table>

    <h2>4. DÜZELTİCİ FAALİYET</h2>
    <table>
        <tr><td class="k">Aksiyon</td><td colspan="3">{{ $b->aksiyon ?: '—' }}</td></tr>
        <tr><td class="k">Sorumlu</td><td>{{ $b->sorumlu ?: '—' }}</td><td class="k">Termin</td><td>{{ $b->termin?->format('d.m.Y') ?? '—' }}</td></tr>
        @php $kapZaman = ($b->closed_at ?? $b->kapanis_tarihi)?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i'); @endphp
        <tr>
            <td class="k">Durum</td><td>{{ $b->kapaliMi() ? 'Kapatıldı (CLOSED — Kilitli Arşiv)' : (\App\Models\SahaBulgusu::DURUMLAR[$b->durum] ?? config('isg.saha_bulgu.durumlar.'.$b->durum, $b->durum)) }}</td>
            <td class="k">Kapanış Zamanı</td><td>{{ $kapZaman ? $kapZaman.' (TRT)' : '—' }}</td>
        </tr>
        @if (filled($b->employer_note))
            <tr><td class="k">İşveren Düzeltme Notu</td><td colspan="3">{{ $b->employer_note }}</td></tr>
        @endif
        @if ($b->kapaliMi())
            <tr>
                <td class="k">Kapatan Yetkili</td><td>{{ $b->closed_by_name ?: ($b->closedBy?->name ?: '—') }}</td>
                <td class="k">Artık Risk / Etkinlik</td><td>{{ $b->artikRiskSkoru() ? 'Artık Risk: '.$b->artikRiskSkoru() : '—' }}{{ $b->etkinlik_puani ? ' · Etkinlik: '.$b->etkinlik_puani.'/5' : '' }}</td>
            </tr>
            @if (filled($b->kapanis_notu))
                <tr><td class="k">Kapanış Doğrulama Notu</td><td colspan="3">{{ $b->kapanis_notu }}</td></tr>
            @endif
        @endif
    </table>

    @if ($sonrasiYol)
        <h2>5. ÖNCESİ / SONRASI KANIT KARŞILAŞTIRMASI</h2>
        <table class="karsilastirma">
            <tr>
                <th class="oncesi">ÖNCESİ (İLK TESPİT FOTOĞRAFI)</th>
                <th class="sonrasi">SONRASI (İŞVEREN DÜZELTME / KAPANIŞ KANITI)</th>
            </tr>
            <tr>
                <td>
                    @if ($oncesiYol)
                        <img src="{{ $oncesiYol }}" alt="Öncesi">
                    @else
                        <span style="color:#666;font-size:9px">İlk tespit fotoğrafı eklenmemiş</span>
                    @endif
                </td>
                <td>
                    <img src="{{ $sonrasiYol }}" alt="Sonrası">
                </td>
            </tr>
        </table>

        @if ($tespitFotolari->count() > 1)
            <h2>6. EK TESPİT FOTOĞRAFLARI</h2>
            @foreach ($tespitFotolari->slice(1) as $ekFoto)
                <div class="foto"><img src="{{ $ekFoto }}" alt="Ek Tespit"></div>
            @endforeach
        @endif
    @elseif ($tespitFotolari->isNotEmpty())
        <h2>5. TESPİT FOTOĞRAF KANITI</h2>
        @foreach ($tespitFotolari as $foto)
            <div class="foto"><img src="{{ $foto }}" alt="Tespit"></div>
        @endforeach
    @endif

    <table class="imza">
        <tr>
            <td><span>&nbsp;<br>Tespit Eden / Onaylayan İSG Uzmanı</span></td>
            <td><span>{{ $b->sorumlu ?: 'İşveren / Sorumlu' }}<br>İşveren / Bölüm Sorumlusu</span></td>
        </tr>
    </table>
</div>
</body>
</html>
