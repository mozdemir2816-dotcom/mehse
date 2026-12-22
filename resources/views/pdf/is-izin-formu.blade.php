<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    @page { margin: 18px 26px; }
    body { margin: 0; color: #111; font-size: 8.5px; line-height: 1.2; }
    .baslik { width: 100%; border-collapse: collapse; border-bottom: 3px double #111; margin-bottom: 5px; }
    .baslik td { padding: 0 0 4px; vertical-align: middle; }
    .onaysiz { border: 2px solid #b91c1c; background: #fee2e2; color: #991b1b; text-align: center; font-weight: bold; font-size: 12px; padding: 4px; margin-bottom: 5px; }
    .baslik h1 { font-size: 13px; margin: 0 0 2px; }
    .kunye { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
    .kunye td { border: 1px solid #999; padding: 2px 6px; }
    .kunye td.k { background: #f0f0f0; font-weight: bold; width: 22%; }
    h2 { font-size: 9px; margin: 4px 0 2px; padding: 2px 6px; color: #fff; border-radius: 3px; }
    .turler span { display: inline-block; background: #f59e0b; color: #fff; padding: 1px 6px; border-radius: 3px; margin: 0 3px 2px 0; }
    table.liste { width: 100%; border-collapse: collapse; margin-bottom: 3px; }
    table.liste td { border: 1px solid #999; padding: 1.5px 6px; vertical-align: top; }
    .uyari { border: 1px solid #dc2626; background: #fdeaea; color: #991b1b; padding: 2px 6px; border-radius: 3px; margin-bottom: 2px; }
    .onay { width: 100%; border-collapse: collapse; }
    .onay td, .onay th { border: 1px solid #999; padding: 2px 6px; text-align: left; }
    .onay th { background: #f0f0f0; }
    .imza { margin-top: 8px; width: 100%; page-break-inside: avoid; }
    .imza td { text-align: center; vertical-align: top; padding: 3px 4px 26px; border: 1px solid #999; }
    .yasal { margin: 4px 0 0; font-size: 7px; color: #555; }
    .damga { display: inline-block; padding: 1px 8px; border: 2px solid #111; border-radius: 4px; font-weight: bold; font-size: 9px; }
</style>
</head>
<body>
<div class="sayfa">

    @include('pdf.partials.mehse-antet-serit')
    <table class="baslik">
        <tr>
            <td>
                <h1>İŞ İZİN FORMU (PERMIT TO WORK)</h1>
                <div>{{ $firma?->unvan }} — İzin No: {{ $form->izin_no }}</div>
                <div style="margin-top:3px"><span class="damga">DURUM — {{ $form->durumEtiketi() }}</span></div>
            </td>
            <td style="width:62px;text-align:right"><img src="{{ \App\Support\IsIzinFormuUretici::qrDataUri($form) }}" style="width:58px;height:58px"></td>
        </tr>
    </table>

    @if (! in_array($form->durum, ['onaylandi', 'is_tamamlandi', 'kapatildi'], true) || $form->kontrolAdlari('bekliyor', 'uygun_degil') !== [])
        <div class="onaysiz">TASLAK — ONAYSIZ / ÇALIŞMAYA BAŞLANAMAZ</div>
    @endif

    <table class="kunye">
        <tr>
            <td class="k">Geçerlilik</td><td>{{ $form->gecerlilik_saat ? $form->gecerlilik_saat.' saat' : '—' }}</td>
            <td class="k">Kütüphane Şablonu</td><td>{{ $form->sablon_kaynak ?: '—' }}</td>
        </tr>
        <tr><td class="k">Çalışma Alanı / Lokasyon</td><td colspan="3">{{ $form->calisma_alani ?: '—' }}</td></tr>
        <tr><td class="k">Yapılacak İşin Detayı</td><td colspan="3">{{ $form->is_detayi ?: '—' }}</td></tr>
        <tr>
            <td class="k">Başlangıç</td><td>{{ $form->baslangic?->format('d.m.Y H:i') ?: '—' }}</td>
            <td class="k">Bitiş</td><td>{{ $form->bitis?->format('d.m.Y H:i') ?: '—' }}</td>
        </tr>
        @if ($form->taseron || $form->sahaDenetimi)
            <tr>
                <td class="k">Taşeron</td><td>{{ $form->taseron ?: '—' }}</td>
                <td class="k">Bağlı Saha Denetimi</td>
                <td>{{ $form->sahaDenetimi ? ($form->sahaDenetimi->denetim_tarihi?->format('d.m.Y') ?? '').' '.($form->sahaDenetimi->santiye_adi ?: $form->sahaDenetimi->is_tanimi) : '—' }}</td>
            </tr>
        @endif
    </table>

    @if ($form->calisanlar)
        <h2 style="background:#0ea5e9">İZİNDE ÇALIŞACAK PERSONEL ({{ count($form->calisanlar) }})</h2>
        <table class="liste">
            <tr style="background:#f0f0f0;font-weight:bold"><td style="width:6%">#</td><td>Ad Soyad</td><td>Görevi</td><td style="width:22%">İmza</td></tr>
            @foreach ($form->calisanlar as $i => $c)
                <tr><td>{{ $i + 1 }}</td><td>{{ $c['ad_soyad'] }}</td><td>{{ $c['gorev'] ?? '—' }}</td><td></td></tr>
            @endforeach
        </table>
    @endif

    <h2 style="background:#f59e0b">İZİN TÜRÜ</h2>
    <div class="turler">
        @forelse ($form->izinTurEtiketleri() as $t)
            <span>{{ $t }}</span>
        @empty
            <span style="background:#6b7280">Belirtilmedi</span>
        @endforelse
    </div>

    <h2 style="background:#10b981">GÜVENLİK ÖNLEMLERİ KONTROL LİSTESİ</h2>
    <table class="liste">
        @forelse (array_chunk($form->guvenlik_onlemleri ?? [], 2) as $cift)
            <tr><td style="width:50%">☑ {{ $cift[0] }}</td><td style="width:50%">{{ isset($cift[1]) ? '☑ '.$cift[1] : '' }}</td></tr>
        @empty
            <tr><td style="color:#888">İşaretlenen önlem yok.</td></tr>
        @endforelse
    </table>

    <h2 style="background:#8b5cf6">GEREKLİ KİŞİSEL KORUYUCU DONANIMLAR</h2>
    <div class="turler">
        @forelse (($form->gerekli_kkdler ?? []) as $kkd)
            <span style="background:#8b5cf6">{{ $kkd }}</span>
        @empty
            <span style="background:#6b7280">Belirtilmedi</span>
        @endforelse
    </div>

    @if ($form->kontroller !== null)
        <h2 style="background:#0f766e">PTW OPERASYON KONTROLLERİ</h2>
        <table class="liste">
            @foreach (array_chunk($form->kontrolSatirlari(), 2) as $cift)
                <tr>
                    @foreach ($cift as $k)
                        @php $renk = ['uygun' => '#047857', 'uygun_degil' => '#b91c1c', 'bekliyor' => '#b45309'][$k['durum']] ?? '#555'; @endphp
                        <td style="width:30%;background:#f7f7f7;font-weight:bold">{{ $k['ad'] }}</td>
                        <td style="width:20%;color:{{ $renk }}">{{ $k['etiket'] }}</td>
                    @endforeach
                    @if (count($cift) === 1)
                        <td style="width:30%"></td>
                        <td style="width:20%"></td>
                    @endif
                </tr>
            @endforeach
        </table>

        @php $olcum = $form->olcumVerileri(); @endphp
        @if ($olcum !== [])
            <table class="liste">
                @if (isset($olcum['gaz_o2']) || isset($olcum['gaz_lel']) || isset($olcum['gaz_co']) || isset($olcum['gaz_h2s']) || isset($olcum['gaz_saat']))
                    <tr>
                        <td style="width:24%;background:#fef3c7;font-weight:bold">Gaz Ölçümü</td>
                        <td>
                            {{ collect([
                                isset($olcum['gaz_o2']) ? 'O₂: '.$olcum['gaz_o2'].'%' : null,
                                isset($olcum['gaz_lel']) ? 'LEL: '.$olcum['gaz_lel'].'%' : null,
                                isset($olcum['gaz_co']) ? 'CO: '.$olcum['gaz_co'].' ppm' : null,
                                isset($olcum['gaz_h2s']) ? 'H₂S: '.$olcum['gaz_h2s'].' ppm' : null,
                                isset($olcum['gaz_saat']) ? 'Saat: '.$olcum['gaz_saat'] : null,
                                isset($olcum['gaz_kalibrasyon']) ? 'Kalibrasyon: '.$olcum['gaz_kalibrasyon'] : null,
                            ])->filter()->implode(' · ') }}
                        </td>
                    </tr>
                @endif
                @if (isset($olcum['loto_kilit_no']) || isset($olcum['loto_cihaz']))
                    <tr>
                        <td style="width:24%;background:#e0f2fe;font-weight:bold">LOTO Kaydı</td>
                        <td>
                            {{ collect([
                                isset($olcum['loto_kilit_no']) ? 'Kilit/Etiket No: '.$olcum['loto_kilit_no'] : null,
                                isset($olcum['loto_cihaz']) ? 'İzole Ekipman: '.$olcum['loto_cihaz'] : null,
                            ])->filter()->implode(' · ') }}
                        </td>
                    </tr>
                @endif
                @if (isset($olcum['yangin_gozcusu']) || isset($olcum['yangin_gozetim_dk']) || isset($olcum['alan_gozcusu']) || isset($olcum['periyodik_gaz']))
                    <tr>
                        <td style="width:24%;background:#fef2f2;font-weight:bold">Gözcü &amp; Gözetim</td>
                        <td>
                            {{ collect([
                                isset($olcum['yangin_gozcusu']) ? 'Yangın Gözcüsü: '.$olcum['yangin_gozcusu'] : null,
                                isset($olcum['yangin_gozetim_dk']) ? 'İş Sonrası Yangın Gözetimi: '.$olcum['yangin_gozetim_dk'].' dk' : null,
                                isset($olcum['alan_gozcusu']) ? 'Kapalı Alan Gözcüsü: '.$olcum['alan_gozcusu'] : null,
                                isset($olcum['periyodik_gaz']) ? 'Periyodik Gaz Kayıtları: '.$olcum['periyodik_gaz'] : null,
                            ])->filter()->implode(' · ') }}
                        </td>
                    </tr>
                @endif
            </table>
        @endif
    @endif

    @if ($form->uyarilar || $form->ozel_kosullar)
        <h2 style="background:#dc2626">UYARILAR VE ÖZEL KOŞULLAR</h2>
        @foreach (($form->uyarilar ?? []) as $u)
            <div class="uyari">⚠ {{ $u }}</div>
        @endforeach
        @if ($form->ozel_kosullar)
            <p style="margin:3px 0 0">{{ $form->ozel_kosullar }}</p>
        @endif
    @endif

    <h2 style="background:#374151">ONAY DURUMU</h2>
    <table class="onay">
        <tr><th style="width:28%">Onaycı</th><th style="width:26%">Ad Soyad</th><th style="width:22%">Durum</th><th style="width:24%">Tarih</th></tr>
        <tr>
            <td>{{ $form->onay1_baslik ?: 'Saha Sorumlusu / Formen' }}</td>
            <td>{{ $form->onay1_ad ?: '—' }}</td>
            <td>{{ $form->onay1Etiketi() }}</td>
            <td>{{ $form->onay1_tarih?->format('d.m.Y H:i') ?: '—' }}</td>
        </tr>
        <tr>
            <td>{{ $form->onay2_baslik ?: 'İSG Uzmanı / İşveren Vekili' }}</td>
            <td>{{ $form->onay2_ad ?: '—' }}</td>
            <td>{{ $form->onay2Etiketi() }}</td>
            <td>{{ $form->onay2_tarih?->format('d.m.Y H:i') ?: '—' }}</td>
        </tr>
        @if ($form->red_gerekcesi)
            <tr><td colspan="4" style="color:#991b1b">Ret Gerekçesi: {{ $form->red_gerekcesi }}</td></tr>
        @endif
    </table>

    @if (in_array($form->durum, ['is_tamamlandi', 'kapatildi']))
        <h2 style="background:#6b7280">İŞ TAMAMLAMA / SAHA TESLİM</h2>
        <table class="onay">
            <tr>
                <td class="k" style="background:#f0f0f0;font-weight:bold;width:28%">İş Bitiş Tarihi</td>
                <td>{{ $form->is_bitis_tarihi?->format('d.m.Y H:i') ?: '—' }}</td>
                <td class="k" style="background:#f0f0f0;font-weight:bold;width:28%">Saha Teslim Alındı</td>
                <td>{{ $form->saha_teslim_alindi ? 'Evet' : 'Hayır' }}</td>
            </tr>
            @if ($form->kapanis_notu)
                <tr><td colspan="4">Kapanış Notu: {{ $form->kapanis_notu }}</td></tr>
            @endif
            @if ($form->kapatan)
                <tr><td colspan="4">Kapatan: {{ $form->kapatan }}</td></tr>
            @endif
            @if ($form->kapanis_fotografi && is_file(storage_path('app/public/'.$form->kapanis_fotografi)))
                <tr><td colspan="4">Saha kapanış kanıtı:<br><img src="{{ storage_path('app/public/'.$form->kapanis_fotografi) }}" style="max-width:60%;max-height:130px;margin-top:2px"></td></tr>
            @endif
        </table>
    @endif

    <table class="imza">
        <tr>
            <td style="width:25%"><strong>İşi Talep Eden / Ekip Sorumlusu</strong><br>{{ $form->ekip_lideri ?: ($form->taseron ?: ($form->calisanlar[0]['ad_soyad'] ?? '—')) }}<br>(İmza)</td>
            <td style="width:25%"><strong>{{ $form->onay1_baslik ?: '1. Onaycı (Saha Sorumlusu)' }}</strong><br>{{ $form->onay1_ad ?: '—' }}<br>(İmza)</td>
            <td style="width:25%"><strong>{{ $form->onay2_baslik ?: '2. Onaycı (İGU / İşveren V.)' }}</strong><br>{{ $form->onay2_ad ?: '—' }}<br>(İmza)</td>
            <td style="width:25%"><strong>İş Bitimi / Saha Güvenli Teslim</strong><br>{{ $form->kapatan ?: '—' }}<br>(Kapanış İmzası)</td>
        </tr>
    </table>

    <p class="yasal">
        İş İzin Formu (Permit to Work); sıcak iş, yüksekte çalışma, kapalı alan, elektrik, kazı ve
        kaldırma gibi yüksek riskli faaliyetlerde güvenlik önlemlerini, gerekli KKD donanımlarını,
        yetkili onaylarını ve iş tamamlama/saha teslim kaydını içeren iş güvenliği dokümanıdır.
    </p>

</div>
</body>
</html>
