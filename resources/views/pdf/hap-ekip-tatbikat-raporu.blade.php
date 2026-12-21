<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>HAP Acil Durum Ekipleri &amp; Form-45/46/47 Raporu</title>
    <style>
        @page { margin: 13mm 13mm 14mm 13mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #0f172a; line-height: 1.38; }
        .antet { border-bottom: 2.5px solid #0f294a; padding-bottom: 6px; margin-bottom: 9px; text-align: center; }
        .antet-ust { font-size: 8.2pt; font-weight: bold; color: #475569; }
        .antet-baslik { font-size: 11pt; font-weight: bold; color: #0f294a; margin-top: 2px; }
        .meta { font-size: 7.4pt; color: #64748b; margin-top: 2px; }
        .bolum { background: #0f294a; color: #fff; font-weight: bold; padding: 4.5px 8px; margin: 9px 0 5px 0; font-size: 8.4pt; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; font-size: 7.4pt; }
        th, td { border: 1px solid #cbd5e1; padding: 4px 5px; vertical-align: top; text-align: left; }
        th { background: #e2e8f0; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .ok { color: #15803d; font-weight: bold; }
        .warn { color: #b45309; font-weight: bold; }
        .err { color: #dc2626; font-weight: bold; }
        .imza { margin-top: 14px; }
    </style>
</head>
<body>
    @php
        $py = $veri['yillik_ayarlar']['plan_yili'] ?? '2027';
        $basliklar = [
            'ekipler' => "HAP {$py} — BİNA ACİL DURUM EKİPLERİ VE SERTİFİKA TAKİP LİSTESİ",
            'form45' => "EK 1-C FORM-45 (HAP.FR.45) — {$py} YILI EĞİTİM FAALİYETLERİ RAPORU",
            'form46' => "EK 1-C FORM-46 (HAP.FR.46) — {$py} YILI TATBİKAT DEĞERLENDİRME RAPORU",
            'dof' => "YÖNETMELİK MD. 16(4) — TATBİKAT / OLAY SONRASI İYİLEŞTİRME (DÖF) RAPORU",
            'tumu' => "HAP {$py} — ACİL DURUM EKİPLERİ, EĞİTİM (FORM-45), TATBİKAT (FORM-46) VE DÖF PAKETİ",
        ];
    @endphp

    <div class="antet">
        <div class="antet-ust">{{ $veri['hastane_adi'] ?? 'T.C. Sağlık Bakanlığı Bursa Şehir Hastanesi' }}</div>
        <div class="antet-baslik">{{ $basliklar[$tip] ?? $basliklar['tumu'] }}</div>
        <div class="meta">Düzenleme Tarihi: {{ $tarih }} · Yasal Dayanak: 18.03.2020 RG 31072 HAP Yönetmeliği Md. 15–19 &amp; 6331 Sayılı İSG Kanunu</div>
    </div>

    @if ($tip === 'tumu' || $tip === 'ekipler')
        <div class="bolum">1. BİNA ACİL DURUM EKİPLERİ, KBRN &amp; KAT TAHLİYE SORUMLULARI ({{ $analiz['ekipler']['toplam'] }} Görevli)</div>
        <table>
            <thead>
                <tr>
                    <th style="width:17%">Ekip Türü</th>
                    <th style="width:13%">Blok / Kat</th>
                    <th style="width:18%">Ad Soyad</th>
                    <th style="width:16%">Unvan / Birim</th>
                    <th style="width:9%">Görev</th>
                    <th style="width:12%">Sertifika Bitiş</th>
                    <th style="width:15%">Durum</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analiz['ekipler']['satirlar'] as $u)
                    <tr>
                        <td><strong>{{ $u['ekip_turu'] ?? '' }}</strong></td>
                        <td>{{ $u['blok_kat'] ?? '' }}</td>
                        <td><strong>{{ $u['ad_soyad'] ?? '' }}</strong></td>
                        <td>{{ $u['unvan_birim'] ?? '' }}</td>
                        <td>{{ $u['gorev'] ?? '' }}</td>
                        <td>{{ $u['sertifika_bitis'] ?? '—' }}</td>
                        <td class="{{ $u['sertifika_durum'] === 'ok' ? 'ok' : ($u['sertifika_durum'] === 'err' ? 'err' : 'warn') }}">{{ $u['sertifika_etiket'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;color:#64748b">Kayıtlı ekip personeli bulunmamaktadır.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if ($tip === 'tumu' || $tip === 'form45')
        <div class="bolum">2. EK 1-C FORM-45 (HAP.FR.45) — GERÇEKLEŞTİRİLEN EĞİTİMLER (Toplam: {{ number_format($analiz['egitim']['toplam_katilimci'], 0, ',', '.') }} Katılımcı)</div>
        <table>
            <thead>
                <tr>
                    <th style="width:11%">Tarih</th>
                    <th style="width:24%">Eğitim Konusu / Adı</th>
                    <th style="width:19%">Eğitim Türü</th>
                    <th style="width:17%">Eğitmen / Kurum</th>
                    <th style="width:13%">Hedef Grup</th>
                    <th class="num" style="width:8%">Katılımcı</th>
                    <th style="width:8%">Belge</th>
                </tr>
            </thead>
            <tbody>
                @forelse ((array) ($veri['egitim_kayitlari'] ?? []) as $e)
                    <tr>
                        <td>{{ $e['tarih'] ?? '' }}</td>
                        <td><strong>{{ $e['egitim_adi'] ?? '' }}</strong></td>
                        <td>{{ $e['tur'] ?? '' }}</td>
                        <td>{{ $e['egitmen_kurum'] ?? '' }}</td>
                        <td>{{ $e['hedef_grup'] ?? '' }}</td>
                        <td class="num"><strong>{{ number_format((int) ($e['katilimci_sayisi'] ?? 0), 0, ',', '.') }}</strong></td>
                        <td>{{ $e['belge_durumu'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;color:#64748b">Kayıtlı eğitim bulunmamaktadır.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if ($tip === 'tumu' || $tip === 'form46')
        <div class="bolum">3. EK 1-C FORM-46 (HAP.FR.46) — TATBİKAT KAYITLARI VE YÖNETMELİK MD. 16 KONTROLÜ</div>
        <table>
            <thead>
                <tr>
                    <th style="width:7%">Yıl</th>
                    <th style="width:11%">Tarih</th>
                    <th style="width:15%">Tatbikat Türü</th>
                    <th style="width:17%">Senaryo</th>
                    <th style="width:11%">Duyuru (≥5g)</th>
                    <th class="num" style="width:8%">Katılımcı</th>
                    <th style="width:10%">Durum</th>
                    <th style="width:21%">Gözlemci / Sonuç Özeti</th>
                </tr>
            </thead>
            <tbody>
                @forelse ((array) ($veri['tatbikat_kayitlari'] ?? []) as $t)
                    <tr>
                        <td>{{ $t['yil'] ?? '' }}</td>
                        <td>{{ $t['tarih'] ?? '' }}</td>
                        <td><strong>{{ $t['tur'] ?? '' }}</strong></td>
                        <td>{{ $t['senaryo'] ?? '' }}</td>
                        <td>{{ $t['duyuru_tarihi'] ?? '—' }}</td>
                        <td class="num">{{ $t['katilimci_sayisi'] ?? 0 }}</td>
                        <td>{{ $t['durum'] ?? '' }}</td>
                        <td>{{ $t['gozlemci_ozet'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="8" style="text-align:center;color:#64748b">Kayıtlı tatbikat bulunmamaktadır.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    @if ($tip === 'tumu' || $tip === 'dof')
        <div class="bolum">4. YÖNETMELİK MD. 16(4) — TATBİKAT / OLAY SONRASI İYİLEŞTİRME &amp; DÖF TAKİBİ (%{{ $analiz['dof']['kapanma_yuzde'] }} Kapandı)</div>
        <table>
            <thead>
                <tr>
                    <th style="width:8%">Kod</th>
                    <th style="width:15%">Kaynak Tatbikat</th>
                    <th style="width:23%">Tespit Edilen Aksaklık</th>
                    <th style="width:24%">İyileştirme Faaliyeti (DÖF)</th>
                    <th style="width:12%">Sorumlu</th>
                    <th style="width:9%">Termin</th>
                    <th style="width:9%">Durum</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($analiz['dof']['satirlar'] as $d)
                    <tr>
                        <td><strong>{{ $d['kod'] ?? '' }}</strong></td>
                        <td>{{ $d['kaynak_tatbikat'] ?? '' }}</td>
                        <td>{{ $d['tespit_edilen_aksaklik'] ?? '' }}</td>
                        <td>{{ $d['iyilestirme_faaliyeti'] ?? '' }}</td>
                        <td>{{ $d['sorumlu_birim'] ?? '' }}</td>
                        <td>{{ $d['termin'] ?? '' }}</td>
                        <td class="{{ ($d['durum'] ?? '') === 'Kapatıldı' ? 'ok' : ($d['gecikti'] ? 'err' : 'warn') }}">{{ $d['durum'] ?? '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="7" style="text-align:center;color:#64748b">Kayıtlı DÖF bulunmamaktadır.</td></tr>
                @endforelse
            </tbody>
        </table>
    @endif

    <table class="imza">
        <tr>
            <td style="width:33%;text-align:center;height:52px"><strong>Hazırlayan (HAP Ofisi / İSG)</strong><br><span style="color:#64748b">İmza / Tarih</span></td>
            <td style="width:33%;text-align:center;height:52px"><strong>Kontrol Eden (Planlama / Eğitim)</strong><br><span style="color:#64748b">İmza / Tarih</span></td>
            <td style="width:34%;text-align:center;height:52px"><strong>Onaylayan (HAP Başkanı / Başhekim)</strong><br><span style="color:#64748b">{{ $veri['oye_ekibi'][0]['asil_ad'] ?? 'Doç. Dr. Salih METİN' }}</span></td>
        </tr>
    </table>
</body>
</html>
