{{--
    Tek Sayfa Birleşik "Makine Güvenlik Kartı" — A4 veya A5 dikey, TR / EN / Çift Dilli
    (App\Support\MakineGuvenlikKartiUretici).
    Mevcut Afiş (A4) + QR Emniyet Pasaportu (A5) bilgilerini tek kompakt sayfada birleştirir:
    Künye + Periyodik Kontrol Vizesi / Otomatik Kırmızı Etiket + Gerçek ISO 7010 SVG Piktogramları
    + Yapın / Yapmayın Kuralları + LOTO / Enerji İzolasyonu + Canlı Operatör QR Kodu.
--}}
@php
    $a5 = ($boyut ?? 'a4') === 'a5';
    $dil = $dil ?? 'tr';
    $t = fn (string $tr, string $en): string => match ($dil) {
        'en' => $en,
        'bi' => "{$tr} / {$en}",
        default => $tr,
    };

    $kirmizi = (bool) ($kirmiziEtiket ?? false);
    $baslikBg = $kirmizi ? '#B91C1C' : '#0F172A';
    $baslikVurgu = $kirmizi ? '#FEE2E2' : '#FFC72C';
    $durumBg = match ($vizeDurumu ?? 'bekliyor') {
        'gecerli', 'muaf' => '#15803D',
        'yaklasan' => '#B45309',
        'uygun_degil', 'dolmus' => '#DC2626',
        default => '#475569',
    };
    $durumMetni = match ($vizeDurumu ?? 'bekliyor') {
        'gecerli' => $t('VİZESİ GEÇERLİ · KULLANILABİLİR', 'INSPECTION VALID · SAFE TO USE'),
        'muaf' => $t('KULLANIMA UYGUN', 'SAFE TO OPERATE'),
        'yaklasan' => $t('VİZE YAKLAŞIYOR', 'INSPECTION DUE SOON'),
        'dolmus' => $t('VİZE SÜRESİ DOLMUŞ · KULLANILAMAZ', 'EXPIRED · DO NOT OPERATE'),
        'uygun_degil' => $t('AĞIR KUSUR / UYGUN DEĞİL · KULLANILAMAZ', 'DEFECTIVE · LOCKED OUT'),
        default => $t('PERİYODİK KONTROL BEKLİYOR', 'PENDING INSPECTION'),
    };
    $ikonMm = $a5 ? 8.4 : 11.8;
    $qrMm = $a5 ? 19 : 25;
@endphp
<!DOCTYPE html>
<html lang="{{ $dil === 'en' ? 'en' : 'tr' }}">
<head>
<meta charset="utf-8">
<title>{{ $baslik }}</title>
<style>
    @page { margin: {{ $a5 ? '5.5mm 6mm 5.5mm' : '8mm 9mm 7.5mm' }}; }
    * { font-family: DejaVu Sans, sans-serif; box-sizing: border-box; }
    body { margin: 0; color: #0F172A; font-size: {{ $a5 ? '6.6pt' : '8.4pt' }}; line-height: 1.24; }
    table { border-collapse: collapse; width: 100%; }

    /* ÜST BAŞLIK BANDI */
    .ust-bant { background: {{ $baslikBg }}; color: #FFFFFF; border-bottom: {{ $a5 ? '1.6mm' : '2.2mm' }} solid {{ $baslikVurgu }}; }
    .ust-bant td { padding: {{ $a5 ? '2.2mm 3mm' : '3.2mm 4.2mm' }}; vertical-align: middle; }
    .ust-bant .etiket { font-size: {{ $a5 ? '5.8pt' : '7.4pt' }}; font-weight: bold; letter-spacing: 0.6pt; color: {{ $baslikVurgu }}; text-transform: uppercase; }
    .ust-bant .ad { font-size: {{ $a5 ? '12.5pt' : '17.5pt' }}; font-weight: bold; line-height: 1.06; margin-top: 0.5mm; color: #FFFFFF; }
    .ust-bant .firma { font-size: {{ $a5 ? '6.2pt' : '8pt' }}; color: #E2E8F0; margin-top: 0.6mm; }
    .ust-bant .logo { width: {{ $a5 ? '22mm' : '32mm' }}; text-align: right; }
    .ust-bant .logo img { max-height: {{ $a5 ? '11mm' : '15mm' }}; max-width: {{ $a5 ? '21mm' : '30mm' }}; background: #fff; padding: 1mm; border-radius: 1mm; }

    /* DURUM / KIRMIZI ETİKET ŞERİDİ */
    .durum-serit { background: {{ $durumBg }}; color: #FFFFFF; padding: {{ $a5 ? '1.2mm 2.8mm' : '1.8mm 3.8mm' }}; font-weight: bold; font-size: {{ $a5 ? '6.8pt' : '8.8pt' }}; letter-spacing: 0.3pt; }
    .durum-serit .sag { float: right; font-weight: normal; font-size: {{ $a5 ? '6pt' : '7.8pt' }}; }

    /* KÜNYE + VİZE */
    .bolum { margin-top: {{ $a5 ? '1.8mm' : '2.8mm' }}; }
    .kunye-tablo { border: 0.35mm solid #CBD5E1; }
    .kunye-tablo td { padding: {{ $a5 ? '1mm 1.8mm' : '1.4mm 2.4mm' }}; border: 0.25mm solid #E2E8F0; vertical-align: top; }
    .kunye-tablo .k { font-size: {{ $a5 ? '5.4pt' : '6.8pt' }}; font-weight: bold; color: #475569; text-transform: uppercase; letter-spacing: 0.2pt; }
    .kunye-tablo .v { font-size: {{ $a5 ? '6.6pt' : '8.4pt' }}; font-weight: bold; color: #0F172A; margin-top: 0.3mm; }
    .kunye-tablo .v-mono { font-family: DejaVu Sans Mono, monospace; }
    .ex-rozet { display: inline-block; background: #FACC15; color: #1E293B; font-size: {{ $a5 ? '5.5pt' : '7pt' }}; font-weight: bold; padding: 0.4mm 1.4mm; border-radius: 0.8mm; margin-left: 1.5mm; }
    .resim-hucre { width: {{ $a5 ? '26mm' : '36mm' }}; text-align: center; vertical-align: middle !important; background: #F8FAFC; }
    .resim-hucre img { max-width: {{ $a5 ? '24mm' : '34mm' }}; max-height: {{ $a5 ? '20mm' : '28mm' }}; }

    /* ISO 7010 PİKTOGRAM ŞERİDİ */
    .iso-kutu { border: 0.35mm solid #CBD5E1; background: #F8FAFC; padding: {{ $a5 ? '1.3mm 1.8mm' : '2mm 2.6mm' }}; border-radius: 1.2mm; }
    .iso-tablo td { vertical-align: top; }
    .iso-tablo td.c-kkd { width: 46%; padding-right: 1.5mm; border-right: 0.25mm solid #CBD5E1; }
    .iso-tablo td.c-uyari { width: 27%; padding: 0 1.5mm; border-right: 0.25mm solid #CBD5E1; }
    .iso-tablo td.c-yasak { width: 27%; padding-left: 1.5mm; }
    .iso-alt-baslik { font-size: {{ $a5 ? '5.5pt' : '7pt' }}; font-weight: bold; text-transform: uppercase; letter-spacing: 0.25pt; margin-bottom: {{ $a5 ? '0.8mm' : '1.2mm' }}; }
    .iso-alt-baslik.mavi { color: #0052A5; }
    .iso-alt-baslik.sari { color: #92400E; }
    .iso-alt-baslik.kirmizi { color: #B91C1C; }
    .pikt { display: inline-block; width: {{ $a5 ? '12.5mm' : '16.5mm' }}; text-align: center; vertical-align: top; margin: 0 {{ $a5 ? '0.4mm 0.5mm' : '0.7mm 0.8mm' }} 0; }
    .pikt img { width: {{ $ikonMm }}mm; height: {{ $ikonMm }}mm; display: block; margin: 0 auto; }
    .pikt .plbl { font-size: {{ $a5 ? '4.8pt' : '6pt' }}; font-weight: bold; line-height: 1.1; color: #1E293B; margin-top: 0.5mm; }
    .pikt .pkod { font-size: {{ $a5 ? '4.3pt' : '5.2pt' }}; color: #64748B; }

    /* YAPIN / YAPMAYIN */
    .kurallar td.sutun { width: 49%; vertical-align: top; }
    .kurallar td.ara { width: 2%; }
    .kurallar .kbas { color: #FFFFFF; font-size: {{ $a5 ? '7.2pt' : '9.4pt' }}; font-weight: bold; padding: {{ $a5 ? '1.1mm 2mm' : '1.5mm 2.8mm' }}; }
    .kurallar .yap .kbas { background: #00843D; }
    .kurallar .yapma .kbas { background: #C8102E; }
    .kurallar ul { list-style: none; margin: 0; padding: 0; border-right: 0.25mm solid #E2E8F0; border-bottom: 0.25mm solid #E2E8F0; }
    .kurallar .yap ul { border-left: {{ $a5 ? '0.9mm' : '1.2mm' }} solid #00843D; }
    .kurallar .yapma ul { border-left: {{ $a5 ? '0.9mm' : '1.2mm' }} solid #C8102E; }
    .kurallar li { font-size: {{ $a5 ? '6.2pt' : '8pt' }}; line-height: 1.22; padding: {{ $a5 ? '0.95mm 1.5mm 0.95mm 4.8mm' : '1.35mm 2.2mm 1.35mm 6.6mm' }}; border-bottom: 0.22mm solid #E2E8F0; position: relative; }
    .kurallar li:last-child { border-bottom: none; }
    .kurallar li .ic { position: absolute; left: {{ $a5 ? '1.3mm' : '1.8mm' }}; top: {{ $a5 ? '0.9mm' : '1.2mm' }}; font-weight: bold; }
    .kurallar .yap li .ic { color: #00843D; }
    .kurallar .yapma li .ic { color: #C8102E; }

    /* LOTO / ENERJİ İZOLASYONU */
    .loto-kutu { border: 0.45mm solid #B45309; border-radius: 1.2mm; overflow: hidden; }
    .loto-baslik { background: #FEF3C7; color: #78350F; font-size: {{ $a5 ? '6.5pt' : '8.2pt' }}; font-weight: bold; padding: {{ $a5 ? '1mm 2mm' : '1.4mm 2.8mm' }}; border-bottom: 0.3mm solid #F59E0B; }
    .loto-tablo td { padding: {{ $a5 ? '0.9mm 1.8mm' : '1.25mm 2.4mm' }}; border-bottom: 0.22mm solid #FDE68A; border-right: 0.22mm solid #FDE68A; vertical-align: top; }
    .loto-tablo tr:last-child td { border-bottom: none; }
    .loto-tablo td:last-child { border-right: none; }
    .loto-k { font-size: {{ $a5 ? '5.2pt' : '6.6pt' }}; font-weight: bold; color: #92400E; text-transform: uppercase; }
    .loto-v { font-size: {{ $a5 ? '6.2pt' : '7.9pt' }}; color: #1E293B; margin-top: 0.25mm; }
    .acil-bant { background: #FEE2E2; color: #991B1B; font-weight: bold; text-align: center; font-size: {{ $a5 ? '6.2pt' : '7.8pt' }}; padding: {{ $a5 ? '0.9mm 1.8mm' : '1.2mm 2.4mm' }}; border-top: 0.3mm solid #FCA5A5; }

    /* ALT CANLI QR VE ONAY ŞERİDİ */
    .dip { position: fixed; left: 0; right: 0; bottom: 0; border-top: 0.6mm solid #0F172A; padding-top: {{ $a5 ? '1.2mm' : '2mm' }}; background: #FFFFFF; }
    .dip td { vertical-align: middle; font-size: {{ $a5 ? '5.8pt' : '7.4pt' }}; }
    .dip td.qr { width: {{ $qrMm + 2 }}mm; }
    .dip td.qr img { width: {{ $qrMm }}mm; height: {{ $qrMm }}mm; border: 0.25mm solid #CBD5E1; padding: 0.5mm; }
    .dip .qr-bas { font-size: {{ $a5 ? '7pt' : '9pt' }}; font-weight: bold; color: #0F172A; }
    .dip .qr-alt { color: #475569; margin-top: 0.4mm; }
    .dip td.sag { text-align: right; color: #475569; width: 38%; }
    .dip .onay-kutu { display: inline-block; text-align: right; line-height: 1.35; }
</style>
</head>
<body>
    {{-- 1. ÜST BAŞLIK BANDI --}}
    <table class="ust-bant">
        <tr>
            <td>
                <div class="etiket">
                    @if ($kirmizi)
                        ⛔ {{ $t('KIRMIZI ETİKET · KULLANIM DIŞI / LOTO', 'RED TAG · OUT OF SERVICE / LOCKED OUT') }}
                    @else
                        {{ $t('MAKİNE GÜVENLİK KARTI · İŞ EKİPMANI KÜNYESİ', 'MACHINE SAFETY CARD · EQUIPMENT PASSPORT') }}
                    @endif
                </div>
                <div class="ad">{{ $baslik }}</div>
                @if ($firma)
                    <div class="firma">{{ $firma->unvan }}</div>
                @endif
            </td>
            @if ($logo)
                <td class="logo"><img src="{{ $logo }}" alt="Logo"></td>
            @endif
        </tr>
    </table>

    {{-- 2. DURUM & PERİYODİK VİZE ŞERİDİ --}}
    <div class="durum-serit">
        <span>{{ $durumMetni }}</span>
        <span class="sag">
            {{ $standartBilgi['kisa'] }} · {{ $standart }}
            @if (($meta['exproof'] ?? '') === 'evet')
                <span class="ex-rozet">⚡ EXPROOF {{ $meta['exproof_etiketi'] ?? '' }}</span>
            @endif
        </span>
    </div>

    {{-- 3. TEKNİK KÜNYE + PERİYODİK KONTROL VİZESİ --}}
    <div class="bolum">
        <table class="kunye-tablo">
            <tr>
                <td style="width:24%">
                    <div class="k">{{ $t('Marka / Model', 'Make / Model') }}</div>
                    <div class="v">{{ $e->marka_model ?: '—' }}</div>
                </td>
                <td style="width:21%">
                    <div class="k">{{ $t('Seri / Demirbaş No', 'Serial / Asset No') }}</div>
                    <div class="v v-mono">{{ $e->seri_no ?: '—' }}</div>
                </td>
                <td style="width:25%">
                    <div class="k">{{ $t('Bölüm / Lokasyon', 'Dept. / Location') }}</div>
                    <div class="v">{{ $e->konum ?: '—' }}</div>
                </td>
                <td style="width:15%">
                    <div class="k">{{ $t('Kapasite / Basınç', 'Capacity / Press.') }}</div>
                    <div class="v">{{ $e->kapasite ?: ($meta['azami_basinc'] ?: '—') }}</div>
                </td>
                @if ($gorsel)
                    <td rowspan="2" class="resim-hucre"><img src="{{ $gorsel }}" alt="{{ $baslik }}"></td>
                @endif
            </tr>
            <tr>
                <td>
                    <div class="k">{{ $t('Son Muayene / Periyot', 'Last Inspection / Cycle') }}</div>
                    <div class="v">{{ $e->son_muayene_tarihi?->format('d.m.Y') ?? '—' }} ({{ $e->muayene_periyodu_ay }} {{ $t('ay', 'mo') }})</div>
                </td>
                <td>
                    <div class="k">{{ $t('Sonraki Vize Tarihi', 'Next Inspection Due') }}</div>
                    <div class="v" style="color: {{ $kirmizi ? '#DC2626' : '#0F172A' }}">{{ $e->sonraki_vize_tarihi?->format('d.m.Y') ?? '—' }}</div>
                </td>
                <td>
                    <div class="k">{{ $t('Muayene Kuruluşu', 'Inspection Body') }}</div>
                    <div class="v">{{ $e->muayene_yapan ?: '—' }}</div>
                </td>
                <td>
                    <div class="k">{{ $t('EKİPNET / TÜRKAK', 'EKIPNET / Accred.') }}</div>
                    <div class="v v-mono">{{ collect([$meta['ekipnet_no'] ?: $e->rapor_no, $meta['akreditasyon_no'] ?? null])->filter()->implode(' · ') ?: '—' }}</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- 4. GERÇEK ISO 7010 PİKTOGRAM ŞERİDİ (KKD + UYARI + YASAK) --}}
    <div class="bolum iso-kutu">
        <table class="iso-tablo">
            <tr>
                <td class="c-kkd">
                    <div class="iso-alt-baslik mavi">{{ $t('Zorunlu KKD (ISO 7010)', 'Mandatory PPE') }}</div>
                    @foreach ($isoKkd as $p)
                        <div class="pikt">
                            <img src="{{ $p['uri'] }}" alt="{{ $p['kod'] }}">
                            <div class="plbl">{{ $p['etiket'] }}</div>
                            <div class="pkod">{{ $p['kod'] }}</div>
                        </div>
                    @endforeach
                </td>
                <td class="c-uyari">
                    <div class="iso-alt-baslik sari">{{ $t('Tehlike Uyarıları', 'Hazard Warnings') }}</div>
                    @foreach ($isoUyari as $p)
                        <div class="pikt">
                            <img src="{{ $p['uri'] }}" alt="{{ $p['kod'] }}">
                            <div class="plbl">{{ $p['etiket'] }}</div>
                            <div class="pkod">{{ $p['kod'] }}</div>
                        </div>
                    @endforeach
                </td>
                <td class="c-yasak">
                    <div class="iso-alt-baslik kirmizi">{{ $t('Yasak İşaretleri', 'Prohibitions') }}</div>
                    @foreach ($isoYasak as $p)
                        <div class="pikt">
                            <img src="{{ $p['uri'] }}" alt="{{ $p['kod'] }}">
                            <div class="plbl">{{ $p['etiket'] }}</div>
                            <div class="pkod">{{ $p['kod'] }}</div>
                        </div>
                    @endforeach
                </td>
            </tr>
        </table>
    </div>

    {{-- 5. YAPIN / YAPMAYIN GÜVENLİK KURALLARI --}}
    <div class="bolum">
        <table class="kurallar">
            <tr>
                <td class="sutun yap">
                    <div class="kbas">✔ {{ $t('YAPIN · Güvenli Kullanım Kuralları', 'DO · Safe Operating Rules') }}</div>
                    <ul>
                        @foreach ($yapin as $m)
                            <li><span class="ic">✔</span>{{ $m }}</li>
                        @endforeach
                    </ul>
                </td>
                <td class="ara"></td>
                <td class="sutun yapma">
                    <div class="kbas">✖ {{ $t('YAPMAYIN · Yasak Davranışlar', "DON'T · Prohibited Actions") }}</div>
                    <ul>
                        @foreach ($yapmayin as $m)
                            <li><span class="ic">✖</span>{{ $m }}</li>
                        @endforeach
                    </ul>
                </td>
            </tr>
        </table>
    </div>

    {{-- 6. LOTO / ENERJİ İZOLASYONU & YETKİLİ PERSONEL --}}
    @if ($lotoGoster ?? true)
        <div class="bolum loto-kutu">
            <div class="loto-baslik">🔒 {{ $t('LOTO · Enerji İzolasyonu, Acil Durdurma ve Yetkili Personel', 'LOTO · Energy Isolation, Emergency Stop & Authorized Personnel') }}</div>
            <table class="loto-tablo">
                <tr>
                    <td style="width:34%">
                        <div class="loto-k">{{ $t('Enerji Kaynakları', 'Energy Sources') }}</div>
                        <div class="loto-v">{{ $loto['enerji_kaynaklari'] }}</div>
                    </td>
                    <td style="width:38%">
                        <div class="loto-k">{{ $t('İzolasyon / Şalter / Vana Noktası', 'Isolation / Lockout Point') }}</div>
                        <div class="loto-v">{{ $loto['izolasyon_noktasi'] }}</div>
                    </td>
                    <td style="width:28%">
                        <div class="loto-k">{{ $t('Acil Durdurma (E-Stop)', 'Emergency Stop') }}</div>
                        <div class="loto-v">{{ $loto['acil_durdurma'] }}</div>
                    </td>
                </tr>
                <tr>
                    <td colspan="2">
                        <div class="loto-k">{{ $t('Yetkili Operatörler', 'Authorized Operators') }}</div>
                        <div class="loto-v">{{ $loto['yetkili_operatorler'] }}</div>
                    </td>
                    <td>
                        <div class="loto-k">{{ $t('Yetkili Bakım / LOTO Sorumlusu', 'Authorized Maintenance') }}</div>
                        <div class="loto-v">{{ $loto['yetkili_bakim'] }}</div>
                    </td>
                </tr>
            </table>
            <div class="acil-bant">
                🚨 {{ $t('ACİL DURUMDA 112 · ARIZA / ANORMAL SES / SIZINTI HALİNDE MAKİNEYİ DURDURUN VE İSG BİRİMİNE BİLDİRİN', 'EMERGENCY CALL 112 · STOP MACHINE ON FAULT / LEAK / ABNORMAL NOISE AND NOTIFY HSE') }}
            </div>
        </div>
    @endif

    {{-- 7. ALT CANLI OPERATÖR QR KODU & ONAY BİLGİSİ --}}
    <table class="dip">
        <tr>
            @if (($qrGoster ?? true) && $qr)
                <td class="qr"><img src="{{ $qr }}" alt="QR"></td>
                <td>
                    <div class="qr-bas">{{ $t('Canlı Operatör QR Kodu — Kullanmadan Önce Okutun', 'Live Operator QR — Scan Before Operation') }}</div>
                    <div class="qr-alt">{{ $t('Güncel vize durumu, günlük kontrol formu ve çalışma talimatı mobil cihazınızda açılır.', 'Opens live inspection status, daily check form and work instructions on mobile.') }}</div>
                    <div class="qr-alt" style="font-family: DejaVu Sans Mono, monospace; font-size: {{ $a5 ? '5.2pt' : '6.6pt' }};">{{ $qrUrl }}</div>
                </td>
            @else
                <td>
                    <div class="qr-bas">{{ $t('Kullanmadan önce günlük emniyet kontrolünü tamamlayın', 'Complete daily safety check before use') }}</div>
                </td>
            @endif
            <td class="sag">
                <div class="onay-kutu">
                    <strong>MEHSE · {{ $t('Makine Güvenlik Kartı', 'Machine Safety Card') }}</strong><br>
                    {{ $t('Basım', 'Printed') }}: {{ now()->format('d.m.Y') }} · {{ strtoupper($boyut ?? 'a4') }}<br>
                    {{ $t('İSG Uzmanı / İşveren Onayı', 'HSE Specialist / Employer Approval') }}
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
