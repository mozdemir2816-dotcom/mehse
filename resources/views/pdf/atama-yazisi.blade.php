<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 28px 36px; }
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 11px; }
    .sayfa { position: relative; height: 1048px; }
    .sayfa + .sayfa { page-break-before: always; }
    .alt-blok { position: absolute; left: 0; right: 0; bottom: 0; }
    .baslik { text-align: center; border-bottom: 3px double #111; padding-bottom: 10px; margin-bottom: 18px; }
    .baslik h1 { font-size: 16px; margin: 0 0 4px; }
    .kunye { width: 100%; border-collapse: collapse; font-size: 10.5px; margin-bottom: 18px; }
    .kunye td { border: 1px solid #999; padding: 6px 9px; }
    .kunye td:first-child { background: #f0f0f0; font-weight: bold; width: 24%; }
    .govde { font-size: 11.5px; line-height: 1.75; text-align: justify; margin-bottom: 20px; }
    .imza { margin-top: 24px; width: 100%; page-break-inside: avoid; }
    .imza td { width: 50%; text-align: center; padding-top: 42px; border-top: 1px solid #111; font-size: 10px; }
    .imza img { max-height: 40px; display: block; margin: 0 auto -32px auto; }
    .yasal { margin-top: 12px; margin-bottom: 0; font-size: 8.5px; color: #666; }
</style>
</head>
<body>
@forelse (($kayit->uyeler ?? []) as $u)
    <div class="sayfa">

        @include('pdf.partials.mehse-antet-serit')
<div class="baslik">
            <h1>{{ \App\Support\TurkceMetin::buyuk(($rol['ad'] ?? $kayit->rolEtiketi()).' Görevlendirme Yazısı') }}</h1>
            <div style="font-size:11px">{{ $firma?->unvan }}</div>
        </div>

        <table class="kunye">
            <tr>
                <td>Doküman No</td><td>{{ $kayit->dokuman_no }}</td>
                <td>Tarih</td><td>{{ $kayit->tarih?->format('d.m.Y') ?? '..... / ..... / ..........' }}</td>
            </tr>
            <tr>
                <td>Ad Soyad</td><td>{{ $u['ad_soyad'] ?? '—' }}</td>
                <td>T.C. Kimlik No</td><td>{{ $u['tc'] ?? '—' }}</td>
            </tr>
            <tr>
                <td>Görev / Unvan</td><td>{{ $u['gorev'] ?? '—' }}</td>
                <td>İşveren / İşveren Vekili</td><td>Kaşe / İmza</td>
            </tr>
            @if (! empty($u['ekip_gorevi']))
                <tr>
                    <td>Ekipteki Görevi</td><td colspan="3"><strong>{{ $u['ekip_gorevi'] }}</strong></td>
                </tr>
            @endif
            @if ($kayit->gorev_baslangic)
                <tr>
                    <td>Görev Başlangıç</td><td>{{ $kayit->gorev_baslangic->format('d.m.Y') }}</td>
                    <td>Görev Bitiş</td><td>{{ $kayit->gorev_bitis?->format('d.m.Y') ?: 'Belirsiz süreli' }}</td>
                </tr>
            @endif
        </table>

        @php
            $mehseSembol = \App\Support\MarkaLogosu::sembolDataUri();
            $basMetin = match ($kayit->rol_anahtari) {
                'calisan_temsilcisi' => 'Adı geçen personel 6331 sayılı Kanun m.20/2 uyarınca Baş Temsilci olarak görevlendirilmiştir.',
                'isg_kurulu' => 'Adı geçen personel İSG Kurulu Başkanı olarak görevlendirilmiştir.',
                default => 'Adı geçen personel ekibin baş üyesi olarak görevlendirilmiştir.',
            };
        @endphp
        <div class="govde">
            {{ $firma?->unvan }} işyerinde görevli <strong>{{ $u['ad_soyad'] ?? '' }}</strong>,
            {{ $kayit->tarih?->format('d.m.Y') ?? '..... / ..... / ..........' }} tarihinden itibaren
            <strong>{{ $rol['ad'] ?? $kayit->rolEtiketi() }}</strong>@if (! empty($u['ekip_gorevi'])) içinde <strong>{{ $u['ekip_gorevi'] }}</strong>@endif olarak görevlendirilmiştir.
            @if ($u['bas_uye'] ?? false)
                {{ $basMetin }}
            @endif
        </div>

        @if (! empty($rol['aciklama']))
            <div style="font-size:9.5px;line-height:1.5;color:#334155;background:#f8fafc;border:1px solid #cbd5e1;padding:7px 9px;margin-bottom:14px">
                <strong>Yasal Dayanak ve Görev Kapsamı:</strong> {{ $rol['aciklama'] }}
            </div>
        @endif

        <div class="alt-blok">
            <div style="font-size:9.5px;color:#334155;margin-bottom:6px">
                Yukarıda belirtilen görevi ve 6331 sayılı Kanun ile ilgili yönetmelikler kapsamındaki yetki ve sorumlulukları okudum, tebellüğ ettim. &nbsp;&nbsp; <strong>Tebellüğ Tarihi:</strong> … / … / 20…
            </div>

            <table class="imza">
                <tr>
                    <td><strong>Tebliğ Eden</strong><br>İşveren / İşveren Vekili<br>(İmza – Kaşe)</td>
                    <td>
                        @if (($imzali ?? true) && ! empty($u['kase_gorseli']))
                            <img src="{{ storage_path('app/public/'.$u['kase_gorseli']) }}">
                        @endif
                        <strong>Tebellüğ Eden</strong><br>{{ $u['ad_soyad'] ?? '' }}<br>(Görevlendirilen Personel – İmza)
                    </td>
                </tr>
            </table>

            <p class="yasal">6331 Sayılı İş Sağlığı ve Güvenliği Kanunu ve ilgili yönetmelikler uyarınca düzenlenmiştir.</p>
            <div style="margin-top:4px;text-align:right;font-size:7.2px;color:#64748b;font-family:DejaVu Sans Mono, monospace">
                @if ($mehseSembol)<img src="{{ $mehseSembol }}" alt="MEHSE" style="height:10px;vertical-align:middle;margin-right:6px">&nbsp;·&nbsp;@endif
                {{ $kayit->dokuman_no ?: 'ATM' }} · SHA-256: {{ strtoupper($kayit->belgeHash()) }}
            </div>
        </div>

    </div>
@empty
    <div class="sayfa"><p style="color:#888">Üye eklenmedi.</p></div>
@endforelse
</body>
</html>
