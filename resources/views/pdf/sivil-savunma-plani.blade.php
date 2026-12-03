<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: DejaVu Sans, sans-serif; }
    body { margin: 0; color: #111; font-size: 9.5px; line-height: 1.48; }
    .sayfa { padding: 22px 28px; }
    .kapak { border: 2px solid #1e3a8a; padding: 14px 16px; margin-bottom: 12px; background: #eff6ff; }
    .kapak .kurum { font-size: 10.5px; font-weight: bold; color: #1e3a8a; }
    .kapak h1 { font-size: 15px; margin: 4px 0 3px; color: #111; }
    .kapak .alt { font-size: 8.5px; color: #374151; }
    .bolum { font-size: 9.8px; font-weight: bold; background: #1e3a8a; color: #fff; padding: 4px 8px; margin: 11px 0 5px; }
    .metin { text-align: justify; white-space: pre-line; margin: 0 0 6px; font-size: 9.3px; }
    table.tablo { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 8.8px; }
    table.tablo th, table.tablo td { border: 1px solid #9ca3af; padding: 4px 6px; vertical-align: top; }
    table.tablo th { background: #e5e7eb; text-align: left; font-weight: bold; }
    table.tablo td.etiket { background: #f3f4f6; font-weight: bold; width: 24%; }
    table.imza { width: 100%; border-collapse: collapse; margin-top: 16px; page-break-inside: avoid; }
    table.imza td { width: 33.3%; text-align: center; font-size: 8.8px; padding: 6px; border: 1px solid #cbd5e1; vertical-align: bottom; }
    table.imza .alan { height: 42px; border-bottom: 1px solid #111; margin: 4px 10px; }
    .altnot { margin-top: 10px; font-size: 7.8px; color: #555; }
</style>
</head>
<body>
<div class="sayfa">
    @include('pdf.partials.mehse-antet-serit')
<div class="kapak">
        <div class="kurum">{{ $plan->tesis_adi ?: ($firma?->unvan ?: 'İŞYERİ') }}</div>
        <h1>SİVİL SAVUNMA PLANI</h1>
        <div class="alt">
            7126 Sayılı Sivil Savunma Kanunu ve 6/3150 Sayılı Tüzük Uyarınca &nbsp;·&nbsp;
            <strong>Belge No:</strong> {{ $plan->belge_no }} &nbsp;·&nbsp;
            <strong>Revizyon:</strong> {{ $plan->revizyon_no }} &nbsp;·&nbsp;
            <strong>Durum:</strong> {{ $plan->durumEtiketi() }}
        </div>
    </div>

    <table class="tablo">
        <tr>
            <td class="etiket">İşyeri / Tesis Adı</td>
            <td><strong>{{ $plan->tesis_adi ?: ($firma?->unvan ?: '—') }}</strong></td>
            <td class="etiket">SGK Sicil / Tehlike Sınıfı</td>
            <td>{{ $firma?->sgk_sicil_no ?: '—' }} / {{ $firma?->tehlikeSinifiEtiketi() ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">İşyeri Adresi</td>
            <td colspan="3">{{ $firma?->adres ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Faaliyet Konusu</td>
            <td>{{ $plan->faaliyet_konusu ?: ($firma?->faaliyet_alani ?: '—') }}</td>
            <td class="etiket">Çalışan / Vardiya</td>
            <td>{{ $plan->calisan_sayisi ?: ($firma?->calisan_sayisi ?: '—') }} çalışan · {{ $plan->vardiya_sayisi }} vardiya</td>
        </tr>
        <tr>
            <td class="etiket">Sivil Savunma Amiri</td>
            <td>{{ $plan->sivil_savunma_amiri ?: '—' }}</td>
            <td class="etiket">Sivil Savunma Uzmanı / İGU</td>
            <td>{{ $plan->sivil_savunma_uzmani ?: '—' }} / {{ $plan->igu_adi ?: '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Hazırlama / Geçerlilik</td>
            <td>{{ $plan->hazirlama_tarihi?->format('d.m.Y') ?? '—' }} — {{ $plan->gecerlilik_tarihi?->format('d.m.Y') ?? '—' }}</td>
            <td class="etiket">Onay Tarihi</td>
            <td>{{ $plan->onay_tarihi?->format('d.m.Y') ?? '—' }}</td>
        </tr>
        <tr>
            <td class="etiket">Sığınak Durumu</td>
            <td>{{ $plan->siginak_durumu ?: '—' }}</td>
            <td class="etiket">Toplanma Alanı</td>
            <td>{{ $plan->toplanma_alani ?: '—' }}</td>
        </tr>
    </table>

    <div class="bolum">1. BÖLÜM — TESİSİN GENEL DURUMU VE AMAÇ</div>
    <div class="metin">{{ $plan->bolum_1_tesis_bilgileri ?: '—' }}</div>

    <div class="bolum">2. BÖLÜM — İKAZ, ALARM İŞARETLERİ VE KARARTMA</div>
    <div class="metin">{{ $plan->bolum_2_ikaz_alarm ?: '—' }}</div>

    <div class="bolum">3. BÖLÜM — TAHLİYE, SEYRELTME VE SIĞINAK KULLANIMI</div>
    <div class="metin">{{ $plan->bolum_3_tahliye_siginak ?: '—' }}</div>

    <div class="bolum">4. BÖLÜM — KORUMA, GÜVENLİK VE ENERJİ KESME</div>
    <div class="metin">{{ $plan->bolum_4_koruma_guvenlik ?: '—' }}</div>

    <div class="bolum">5. BÖLÜM — YANGIN, KURTARMA, İLKYARDIM VE KBRN MÜDAHALESİ</div>
    <div class="metin">{{ $plan->bolum_5_yangin_kurtarma ?: '—' }}</div>

    <div class="bolum">6. BÖLÜM — EĞİTİM, TATBİKAT VE PLAN GÜNCELLEME</div>
    <div class="metin">{{ $plan->bolum_6_egitim_tatbikat ?: '—' }}</div>

    <div class="bolum">7. SİVİL SAVUNMA SERVİSLERİ VE PERSONEL GÖREVLENDİRME TABLOSU</div>
    <table class="tablo">
        <thead>
            <tr>
                <th style="width:24%">Servis Adı</th>
                <th style="width:18%">Servis Amiri</th>
                <th style="width:24%">Görevli Personel</th>
                <th>Görev ve Sorumluluklar</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($plan->servisler ?: [] as $srv)
                <tr>
                    <td><strong>{{ $srv['ad'] ?? '—' }}</strong></td>
                    <td>{{ ($srv['amiri'] ?? '') !== '' ? $srv['amiri'] : '—' }}</td>
                    <td>{{ ($srv['personel'] ?? '') !== '' ? $srv['personel'] : '—' }}</td>
                    <td>{{ $srv['gorev'] ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Servis tanımlanmamış.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if (! empty($plan->onemli_evraklar))
        <div class="bolum">8. ÖNCELİKLİ KURTARILACAK EVRAK VE MALZEMELER</div>
        <table class="tablo">
            <thead>
                <tr>
                    <th style="width:36%">Evrak / Malzeme</th>
                    <th style="width:24%">Bulunduğu Yer</th>
                    <th style="width:20%">Öncelik Derecesi</th>
                    <th style="width:20%">Sorumlu</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($plan->onemli_evraklar as $ev)
                    <tr>
                        <td>{{ $ev['ad'] ?? '—' }}</td>
                        <td>{{ $ev['konum'] ?? '—' }}</td>
                        <td>{{ $ev['oncelik'] ?? '—' }}</td>
                        <td>{{ $ev['sorumlu'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if (! empty($plan->acil_telefonlar))
        <div class="bolum">9. ACİL HABERLEŞME VE KURUM TELEFONLARI</div>
        <table class="tablo">
            <thead>
                <tr>
                    <th style="width:45%">Kurum / Birim</th>
                    <th style="width:18%">Telefon</th>
                    <th>Açıklama</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($plan->acil_telefonlar as $tel)
                    <tr>
                        <td>{{ $tel['kurum'] ?? '—' }}</td>
                        <td><strong>{{ $tel['telefon'] ?? '—' }}</strong></td>
                        <td>{{ $tel['aciklama'] ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($plan->notlar)
        <div class="bolum">10. İLAVE NOTLAR</div>
        <div class="metin">{{ $plan->notlar }}</div>
    @endif

    <table class="imza">
        <tr>
            <td>
                <strong>HAZIRLAYAN (İGU / Sivil Savunma)</strong>
                <div class="alan"></div>
                {{ $plan->igu_adi ?: ($firma?->igu?->ad_soyad ?: '........................') }}<br>İmza
            </td>
            <td>
                <strong>SİVİL SAVUNMA AMİRİ</strong>
                <div class="alan"></div>
                {{ $plan->sivil_savunma_amiri ?: '........................' }}<br>İmza
            </td>
            <td>
                <strong>ONAYLAYAN (İŞVEREN / VEKİLİ)</strong>
                <div class="alan"></div>
                {{ $plan->isveren_adi ?: ($firma?->isveren_vekili ?: ($firma?->isveren_ad ?: '........................')) }}<br>Kaşe / İmza
            </td>
        </tr>
    </table>

    <div class="altnot">
        Yasal Dayanak: 7126 sayılı Sivil Savunma Kanunu, 6/3150 sayılı Sivil Savunma ile İlgili Şahsi Mükellefiyet, Tahliye ve Seyrekleştirme, Planlama ve Diğer Hizmetler Tüzüğü ve 6331 sayılı İş Sağlığı ve Güvenliği Kanunu m.11.
    </div>
</div>
</body>
</html>
