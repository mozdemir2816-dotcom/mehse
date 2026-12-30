@php
    /** Firma seçiliyse "Hazırlayan" imza satırına firmanın İSG Uzmanı + kaşesi basılır. */
    $uzman = $uzman ?? $firma?->igu;
    /** Toplu çıktıda ilk analiz hariç her JSA yeni sayfada başlar. */
    $yeniSayfa = $yeniSayfa ?? false;
    $mod = \App\Support\JsaUretici::modCoz($sablon, $belgeTuru ?? null);
    $rams = $sablon->ramsMeta();
    $ramsVar = $sablon->ramsVarMi();
    $temizNotlar = $sablon->temizNotlar();
    $kkdEtiketler = collect($rams['kkd'])->map(fn ($k) => \App\Support\JsaRamsMotoru::KKD_LISTESI[$k] ?? $k)->all();
    $izinEtiketler = collect($rams['izinler'])->map(fn ($k) => \App\Support\JsaRamsMotoru::IZIN_LISTESI[$k]['ad'] ?? $k)->all();
@endphp
<div class="sayfa"@if ($yeniSayfa) style="page-break-before: always"@endif>

    <table class="ust">
        <tr>
            @if ($firma?->logo && is_file(storage_path('app/public/'.$firma->logo)))
                <td class="logo"><img src="{{ storage_path('app/public/'.$firma->logo) }}"></td>
            @endif
            <td>
                <h1>{{ $sablon->baslik }}</h1>
                <div class="kunye">
                    @if ($firma){{ $firma->unvan }} &nbsp;•&nbsp; @endif
                    @if ($sablon->dokuman_ref)Doküman Ref: {{ $sablon->dokuman_ref }} &nbsp;•&nbsp; @endif
                    @if ($sablon->revizyon)Rev: {{ $sablon->revizyon }} &nbsp;•&nbsp; @endif
                    Tarih: {{ $sablon->belge_tarihi ?: now()->format('d.m.Y') }}
                    @if ($ramsVar) &nbsp;•&nbsp; {{ \App\Support\JsaRamsMotoru::BELGE_TURLERI[$mod] ?? '' }} @endif
                </div>
            </td>
            @if ($firma?->logo)<td class="logo"></td>@endif
        </tr>
    </table>

    @if ($sablon->kapsam)
        <div class="kapsam"><strong>Kapsam:</strong> {{ $sablon->kapsam }}</div>
    @endif

    {{-- RAMS / İŞ YAPIM METODU ÜST BİLGİ & KKD / İZİN KUTUSU --}}
    @if ($ramsVar)
        <table class="jsa" style="margin-bottom:8px">
            <tr>
                <th style="width:14%">Yapılacağı Yer</th>
                <td style="width:36%">{{ $rams['yer'] ?: '—' }}</td>
                <th style="width:14%">İş Sorumlusu / Ekip</th>
                <td style="width:36%">{{ $rams['sorumlu'] ?: '—' }}@if ($rams['ekip_sayisi']) · {{ $rams['ekip_sayisi'] }} kişi @endif</td>
            </tr>
            <tr>
                <th>Gerekli İş İzinleri</th>
                <td>{{ $izinEtiketler !== [] ? implode(' · ', $izinEtiketler) : 'Özel izin belirtilmedi' }}</td>
                <th>Koruyucu Donanım (KKD)</th>
                <td>{{ $kkdEtiketler !== [] ? implode(', ', $kkdEtiketler) : '—' }}</td>
            </tr>
            @if ($rams['ekipman'] !== '')
                <tr>
                    <th>Ekipman ve Malzeme</th>
                    <td colspan="3">{{ $rams['ekipman'] }}</td>
                </tr>
            @endif
        </table>
    @endif

    {{-- 1. İŞ YAPIM METODU (METHOD STATEMENT) --}}
    @if (in_array($mod, ['ikisi', 'metot'], true))
        <h2>İŞ YAPIM METODU (İŞİN YAPILIŞI)</h2>
        <table class="jsa" style="margin-bottom:8px">
            <thead>
                <tr>
                    <th class="no">#</th>
                    <th style="width:20%">İş Adımı</th>
                    <th style="width:38%">Nasıl Yapılır?</th>
                    <th style="width:29%">Güvenlik Kuralı / Kontrol Tedbiri</th>
                    <th>Sorumlu</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sablon->adimlar ?? [] as $i => $a)
                    <tr>
                        <td class="no">{{ $a['sira'] ?? ($i + 1) }}</td>
                        <td><strong>{{ $a['is_adimi'] ?? '' }}</strong></td>
                        <td class="cok-satir">{{ $a['nasil_yapilir'] ?? '—' }}</td>
                        <td class="cok-satir">{{ $a['kontrol_tedbirleri'] ?? '—' }}</td>
                        <td class="cok-satir">{{ $a['sorumlu'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" style="color:#888">İş adımı yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    {{-- 2. İŞ TEHLİKE ANALİZİ (JSA) --}}
    @if (in_array($mod, ['ikisi', 'jsa'], true))
        @if ($mod === 'ikisi')
            <h2>İŞ TEHLİKE ANALİZİ (JSA — 5×5 RİSK DEĞERLENDİRMESİ)</h2>
        @endif
        <table class="jsa">
            <thead>
                <tr>
                    <th class="no">#</th>
                    <th style="width:15%">İş Adımı / Faaliyet</th>
                    <th style="width:17%">Olası Tehlikeler</th>
                    <th style="width:15%">Olası Sonuçlar / Riskler</th>
                    <th style="width:8%">Başlangıç Risk</th>
                    <th style="width:21%">Kontrol Tedbirleri (KKD Dahil)</th>
                    <th style="width:8%">Kalıntı Risk</th>
                    <th>Sorumlu</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($sablon->adimlar ?? [] as $a)
                    @php
                        $bas = \App\Models\JsaSablonu::riskRengi($a['baslangic_risk'] ?? null);
                        $kal = \App\Models\JsaSablonu::riskRengi($a['kalinti_risk'] ?? null);
                    @endphp
                    <tr>
                        <td class="no">{{ $a['sira'] ?? '' }}</td>
                        <td>{{ $a['is_adimi'] ?? '' }}</td>
                        <td class="cok-satir">{{ $a['tehlikeler'] ?? '' }}</td>
                        <td class="cok-satir">{{ $a['sonuclar'] ?? '' }}</td>
                        <td class="risk">
                            @if (($a['baslangic_risk'] ?? '') !== '')<span class="rozet r-{{ $bas }}">{{ $a['baslangic_risk'] }}</span>@endif
                        </td>
                        <td class="cok-satir">{{ $a['kontrol_tedbirleri'] ?? '' }}</td>
                        <td class="risk">
                            @if (($a['kalinti_risk'] ?? '') !== '')<span class="rozet r-{{ $kal }}">{{ $a['kalinti_risk'] }}</span>@endif
                        </td>
                        <td class="cok-satir">{{ $a['sorumlu'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="color:#888">İş adımı yok.</td></tr>
                @endforelse
            </tbody>
        </table>
        @if ($ramsVar)
            <div style="font-size:7.4px;color:#475569;margin-top:4px">
                <strong>5×5 Risk Matrisi:</strong> Risk = Olasılık (1–5) × Şiddet (1–5) · 1–6 Düşük, 8–12 Orta, 15–25 Yüksek. <strong>Yüksek kalıntı risk varken işe başlanmaz.</strong>
            </div>
        @endif
    @endif

    @if ($ramsVar && $rams['acil_durum'] !== '')
        <h2>ACİL DURUMDA NE YAPILACAK?</h2>
        <div style="border:1px solid #ef4444;background:#fef2f2;padding:5px 7px;font-size:8px;color:#7f1d1d">{{ $rams['acil_durum'] }}</div>
    @endif

    @if ($temizNotlar !== [])
        <h2>Notlar ve Ek Gereksinimler</h2>
        <ul class="notlar">
            @foreach ($temizNotlar as $not)
                <li>{{ $not }}</li>
            @endforeach
        </ul>
    @endif

    <h2>Onay ve İmza</h2>
    <table class="imza">
        <tr>
            <th style="width:34%">Görevi / Rolü</th>
            <th style="width:26%">Adı Soyadı</th>
            <th style="width:20%">İmza</th>
            <th style="width:20%">Tarih</th>
        </tr>
        @foreach (($sablon->imza_rolleri ?: \App\Models\JsaSablonu::VARSAYILAN_IMZA_ROLLERI) as $rol)
            @php
                $hazirlayan = $uzman && \App\Models\JsaSablonu::hazirlayanRoluMu($rol['rol'] ?? null);
                $kaseBasiliyor = ($imzali ?? true) && $hazirlayan && $uzman->kase_gorseli && is_file(storage_path('app/public/'.$uzman->kase_gorseli));
            @endphp
            <tr>
                <td>{{ $rol['rol'] ?? '' }}</td>
                <td>
                    {{ $kaseBasiliyor ? '' : ($hazirlayan ? ($uzman->name ?? '') : ($rol['ad'] ?? '')) }}
                    @if ($hazirlayan && $uzman->unvan)<br><span style="color:#555;font-size:7px">{{ $uzman->unvan }}</span>@endif
                </td>
                <td class="kase">
                    @if ($kaseBasiliyor)
                        <img src="{{ storage_path('app/public/'.$uzman->kase_gorseli) }}" style="max-height:38px;max-width:95%">
                    @endif
                </td>
                <td>{{ $rol['tarih'] ?? '' }}</td>
            </tr>
        @endforeach
    </table>

    @if ($ramsVar)
        <h2>BİLGİLENDİRME VE TEBLİĞ: OKUDUM, ANLADIM, UYGULAYACAĞIM</h2>
        <table class="imza">
            <tr>
                <th style="width:7%">No</th>
                <th style="width:45%">Çalışan Adı Soyadı</th>
                <th style="width:22%">Tarih</th>
                <th style="width:26%">İmza</th>
            </tr>
            @php $ekip = $rams['ekip_uyeleri'] ?: ['', '', '', '']; @endphp
            @foreach ($ekip as $idx => $adSoyad)
                <tr>
                    <td style="text-align:center">{{ $idx + 1 }}</td>
                    <td>{{ $adSoyad }}</td>
                    <td></td>
                    <td></td>
                </tr>
            @endforeach
        </table>
    @endif

</div>
