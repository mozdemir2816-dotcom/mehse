<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Acil Durum &amp; Tahliye Planı · {{ $firma->unvan }}</title>
<style>
    * { box-sizing: border-box; }
    body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Arial, sans-serif; background: #f1f5f9; color: #0f172a; line-height: 1.45; }
    .ust { background: #0f294a; color: #fff; padding: 14px 16px; border-bottom: 4px solid #008B45; }
    .ust-satir { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
    .ust h1 { margin: 0; font-size: 17px; letter-spacing: .2px; }
    .ust .firma { font-size: 13px; color: #cbd5e1; margin-top: 3px; font-weight: 600; }
    .dil-btn { background: rgba(255,255,255,.14); color: #fff; border: 1px solid rgba(255,255,255,.35); border-radius: 999px; padding: 5px 12px; font-size: 12px; font-weight: 700; cursor: pointer; }
    .wrap { max-width: 820px; margin: 0 auto; padding: 12px; display: grid; gap: 12px; }
    .acil-bant { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 8px; }
    .tel-btn { display: flex; align-items: center; justify-content: space-between; gap: 8px; text-decoration: none; padding: 12px 14px; border-radius: 10px; font-weight: 700; background: #fff; color: #0f172a; border: 1px solid #cbd5e1; box-shadow: 0 1px 2px rgba(0,0,0,.05); }
    .tel-btn.ana { background: #dc2626; color: #fff; border-color: #b91c1c; }
    .tel-btn small { display: block; font-size: 11px; font-weight: 500; opacity: .88; }
    .tel-no { font-size: 17px; white-space: nowrap; }
    .kart { background: #fff; border-radius: 12px; padding: 14px; border: 1px solid #cbd5e1; box-shadow: 0 1px 3px rgba(0,0,0,.04); }
    .kart h2 { margin: 0 0 8px; font-size: 14px; color: #0f294a; display: flex; align-items: center; gap: 6px; border-bottom: 1px solid #e2e8f0; padding-bottom: 6px; }
    .toplanma { background: #ecfdf5; border: 1.5px solid #008B45; color: #065f46; border-radius: 10px; padding: 10px 12px; font-weight: 600; font-size: 13.5px; }
    .kroki-img { width: 100%; height: auto; border-radius: 8px; border: 1px solid #cbd5e1; cursor: zoom-in; background: #fff; display: block; }
    .ekip-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px; }
    .ekip { border: 1px solid #e2e8f0; border-left: 4px solid #1d4e89; border-radius: 8px; padding: 9px 11px; background: #f8fafc; font-size: 12.5px; }
    .ekip.sondurme { border-left-color: #dc2626; }
    .ekip.kurtarma { border-left-color: #d97706; }
    .ekip.ilk_yardim { border-left-color: #008B45; }
    .ekip b { display: block; font-size: 13px; margin-bottom: 3px; }
    .ekip a { color: #0f294a; font-weight: 700; text-decoration: none; }
    .lejant { display: flex; flex-wrap: wrap; gap: 6px; }
    .lej { display: inline-flex; align-items: center; gap: 6px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 5px 8px; font-size: 12px; }
    .lej img { width: 22px; height: 22px; object-fit: contain; }
    ol.adim { margin: 0; padding-left: 18px; font-size: 13px; display: grid; gap: 5px; }
    .dip { text-align: center; font-size: 11px; color: #64748b; padding: 6px 0 18px; }
    .en { display: none; }
    body.lang-en .tr { display: none; }
    body.lang-en .en { display: inline; }
    body.lang-en .en-block { display: block; }
    .en-block { display: none; }
    body.lang-en .tr-block { display: none; }
</style>
</head>
<body>
<header class="ust">
    <div class="ust-satir">
        <div>
            <h1>
                <span class="tr">ACİL DURUM VE YANGIN TAHLİYE PLANI</span>
                <span class="en">EMERGENCY &amp; FIRE EVACUATION PLAN</span>
            </h1>
            <div class="firma">{{ $firma->unvan }}@if ($kat) · {{ $kat }}@endif</div>
        </div>
        <button type="button" class="dil-btn" onclick="document.body.classList.toggle('lang-en')">TR / EN</button>
    </div>
</header>

<main class="wrap">
    <section class="acil-bant" aria-label="Acil Telefonlar">
        @foreach ($telefonlar as $t)
            @php $temizTel = preg_replace('/[^0-9+]/', '', $t['tel']); @endphp
            <a class="tel-btn {{ $t['oncelikli'] ? 'ana' : '' }}" href="tel:{{ $temizTel }}">
                <span>
                    <small>{{ $t['ad'] }}</small>
                    <span class="tr">Aramak için dokunun</span>
                    <span class="en">Tap to call</span>
                </span>
                <span class="tel-no">📞 {{ $t['tel'] }}</span>
            </a>
        @endforeach
    </section>

    @if ($toplanmaYeri)
        <section class="toplanma">
            <span class="tr">🟢 ACİL TOPLANMA ALANI:</span>
            <span class="en">🟢 ASSEMBLY POINT:</span>
            {{ $toplanmaYeri }}
        </section>
    @endif

    @if ($gorselUrl)
        <section class="kart">
            <h2>
                <span class="tr">🗺️ Tahliye Krokisi (Büyütmek için dokunun)</span>
                <span class="en">🗺️ Evacuation Plan (Tap to zoom)</span>
            </h2>
            <a href="{{ $gorselUrl }}" target="_blank" rel="noopener">
                <img class="kroki-img" src="{{ $gorselUrl }}" alt="Acil Durum Tahliye Krokisi">
            </a>
        </section>
    @endif

    <section class="kart">
        <h2>
            <span class="tr">🔥 Acil Durum ve Yangın Anında Yapılacaklar</span>
            <span class="en">🔥 In Case of Fire or Emergency</span>
        </h2>
        <ol class="adim tr-block">
            <li>Sakin olun; en yakın <strong>yangın ihbar butonuna</strong> basarak alarm verin ve çevrenizi uyarın.</li>
            <li><strong>112 Acil Çağrı Merkezini</strong> arayın; işyeri adresini ve olay yerini net bildirin.</li>
            <li>Yalnızca eğitimliyseniz ve başlangıç aşamasındaysa uygun söndürücü (YSC) ile müdahale edin.</li>
            <li><strong>Asansör kullanmayın</strong>; yeşil acil çıkış yönlendirme oklarını izleyerek tahliye olun.</li>
            <li><strong>Acil Toplanma Alanında</strong> sayım yapılana kadar bekleyin; yetkili izin vermeden binaya dönmeyin.</li>
        </ol>
        <ol class="adim en-block">
            <li>Stay calm; press the nearest <strong>fire alarm call point</strong> and alert people nearby.</li>
            <li>Call <strong>112</strong> (single emergency number) and state the location and incident clearly.</li>
            <li>Attempt to extinguish only if trained and the fire is small; otherwise evacuate immediately.</li>
            <li><strong>Do not use elevators</strong>; follow green emergency exit signs and arrows.</li>
            <li>Proceed to the <strong>Assembly Point</strong> for headcount; do not re-enter until cleared.</li>
        </ol>
    </section>

    @if (count($ekipler) > 0)
        <section class="kart">
            <h2>
                <span class="tr">🦺 Güncel Acil Durum Ekipleri</span>
                <span class="en">🦺 Emergency Response Teams</span>
            </h2>
            <div class="ekip-grid">
                @foreach ($ekipler as $e)
                    <div class="ekip {{ $e['tur'] }}">
                        <b>{{ $e['ad'] }}</b>
                        @if ($e['lider'])<div><span class="tr">Lider:</span><span class="en">Leader:</span> {{ $e['lider'] }}</div>@endif
                        @if (count($e['uyeler']) > 0)<div><span class="tr">Üyeler:</span><span class="en">Members:</span> {{ implode(', ', $e['uyeler']) }}</div>@endif
                        @if ($e['telefon'])<div><a href="tel:{{ preg_replace('/[^0-9+]/', '', $e['telefon']) }}">📞 {{ $e['telefon'] }}</a></div>@endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if (count($lejant) > 0)
        <section class="kart">
            <h2>
                <span class="tr">📌 Krokideki Güvenlik İşaretleri (TS EN ISO 7010)</span>
                <span class="en">📌 Safety Symbols Legend (ISO 7010)</span>
            </h2>
            <div class="lejant">
                @foreach ($lejant as $l)
                    <span class="lej">
                        @if (! empty($l['svg_data_uri']))<img src="{{ $l['svg_data_uri'] }}" alt="{{ $l['ad'] }}">@endif
                        <span>
                            @if (! empty($l['kod']) && ! str_starts_with((string) $l['kod'], 'TS '))<strong>{{ $l['kod'] }}</strong> · @endif
                            <span class="tr">{{ $l['ad'] }}</span>
                            <span class="en">{{ $l['ad_en'] ?: $l['ad'] }}</span>
                            ({{ $l['adet'] }})
                        </span>
                    </span>
                @endforeach
            </div>
        </section>
    @endif

    <div class="dip">
        {{ $kroki->belgeNo() }} · {{ $firma->adres ?: '' }} ·
        <span class="tr">Güncelleme:</span><span class="en">Updated:</span> {{ $kroki->hazirlanma_tarihi?->format('d.m.Y') ?? '—' }} · TS ISO 23601 / TS EN ISO 7010
    </div>
</main>
</body>
</html>
