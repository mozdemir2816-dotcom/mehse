<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Salt-Okunur İSG Teftiş Dosyası | Mehse İSG</title>
    <style>
        body { margin:0; font-family:system-ui,-apple-system,Segoe UI,Roboto,sans-serif; background:#f8fafc; color:#0f172a; padding:1.25rem; }
        .kap { max-width:1040px; margin:0 auto; }
        .kart { background:#fff; border:1px solid #cbd5e1; border-radius:14px; padding:1.1rem 1.25rem; margin-bottom:1rem; }
        .ust { background:linear-gradient(135deg,#0f172a,#1e3a8a); color:#fff; border:none; }
        .rozet { display:inline-block; font-size:.72rem; font-weight:700; padding:.2rem .6rem; border-radius:999px; }
        .ok { background:#dcfce7; color:#166534; }
        .eksik { background:#fee2e2; color:#991b1b; }
        .uyari { background:#fef3c7; color:#92400e; }
        .muaf { background:#e2e8f0; color:#475569; }
        .btn { display:inline-flex; align-items:center; gap:.4rem; padding:.5rem .9rem; border-radius:9px; font-size:.82rem; font-weight:700; text-decoration:none; }
        .btn-zip { background:#10b981; color:#fff; }
        .btn-zip:hover { background:#059669; }
        .btn-pdf { background:#eff6ff; color:#1d4ed8; border:1px solid #bfdbfe; padding:.28rem .6rem; font-size:.76rem; }
        .btn-pdf:hover { background:#dbeafe; }
        table { width:100%; border-collapse:collapse; font-size:.85rem; }
        th, td { text-align:left; padding:.5rem .6rem; border-bottom:1px solid #e2e8f0; }
        th { font-size:.74rem; color:#64748b; text-transform:uppercase; }
        .izgara { display:grid; grid-template-columns:repeat(auto-fit,minmax(195px,1fr)); gap:.7rem; margin-top:.75rem; }
        .kutu { background:rgb(255 255 255/.1); border-radius:10px; padding:.6rem .75rem; font-size:.83rem; }
        .ozet-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(180px,1fr)); gap:.7rem; }
        .ozet-kutu { background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:.7rem .85rem; }
        .ozet-kutu .et { font-size:.74rem; color:#64748b; }
        .ozet-kutu .dg { font-size:1.05rem; font-weight:700; margin-top:.2rem; }
    </style>
</head>
<body>
<div class="kap">
    @if (! $gecerli)
        <div class="kart" style="text-align:center;padding:2.5rem">
            <div style="font-size:2.4rem">🔒</div>
            <h1 style="font-size:1.25rem">Teftiş Bağlantısı Geçersiz veya Süresi Dolmuş</h1>
            <p style="color:#64748b;font-size:.92rem">Bu salt-okunur teftiş linkinin süresi dolmuş veya İSG uzmanı tarafından iptal edilmiştir.</p>
        </div>
    @else
        <div class="kart ust">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">
                <div>
                    <span class="rozet" style="background:rgb(255 255 255/.18);color:#fff">🔍 SALT-OKUNUR 6331 TEFTİŞ DOSYASI</span>
                    <h1 style="margin:.45rem 0 .2rem;font-size:1.45rem">{{ $firma->unvan }}</h1>
                    <div style="opacity:.85;font-size:.88rem">{{ $paylasim->baslik }}</div>
                </div>
                <div style="text-align:right;font-size:.8rem;opacity:.95;display:flex;flex-direction:column;align-items:flex-end;gap:.45rem">
                    <a class="btn btn-zip" href="{{ route('mufettis.teftis.zip', ['token' => $paylasim->token]) }}">
                        📦 Tek Tık Denetim Klasörü İndir (ZIP)
                    </a>
                    <div>Geçerlilik Sonu: <strong>{{ $paylasim->bitis_tarihi->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}</strong></div>
                    <div>Erişim Sayısı: <strong>{{ $paylasim->erisim_sayisi }}</strong>@if ($paylasim->mufettis_adi) · Yetkili: <strong>{{ $paylasim->mufettis_adi }}</strong>@endif</div>
                </div>
            </div>
            <div class="izgara">
                <div class="kutu"><div style="opacity:.7;font-size:.75rem">NACE / Tehlike Sınıfı</div><strong>{{ $firma->nace_kodu ?: '—' }} · {{ $firma->tehlikeSinifiEtiketi() }}</strong></div>
                <div class="kutu"><div style="opacity:.7;font-size:.75rem">Çalışan Sayısı / SGK Sicil</div><strong>{{ $firma->calisan_sayisi ?: '—' }} kişi · {{ $firma->sgk_sicil_no ?: '—' }}</strong></div>
                <div class="kutu"><div style="opacity:.7;font-size:.75rem">İş Güvenliği Uzmanı</div><strong>{{ $firma->igu?->ad_soyad ?? $paylasim->user?->name ?? '—' }}</strong></div>
                <div class="kutu"><div style="opacity:.7;font-size:.75rem">İşyeri Hekimi</div><strong>{{ $firma->isyeriHekimi?->ad_soyad ?? '—' }}</strong></div>
            </div>
        </div>

        @if ($paylasim->notlar)
            <div class="kart" style="border-left:4px solid #2563eb">
                <strong>Uzman Notu:</strong> {{ $paylasim->notlar }}
            </div>
        @endif

        <div class="kart">
            <h2 style="margin:0 0 .75rem;font-size:1.05rem">1. 6331 Sayılı Kanun Yasal Uyum Kontrol Listesi</h2>
            <table>
                <thead><tr><th>Yasal Kriter</th><th>Durum</th></tr></thead>
                <tbody>
                    @foreach ($checklist as $k)
                        <tr>
                            <td>{{ $k['ad'] }}</td>
                            <td>
                                @if ($k['muaf'] ?? false)
                                    <span class="rozet muaf">Kapsam Dışı / Muaf</span>
                                @elseif ($k['tamam'] ?? false)
                                    <span class="rozet ok">✓ Mevcut / Uyumlu</span>
                                @else
                                    <span class="rozet eksik">Eksik / Bekliyor</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="kart">
            <h2 style="margin:0 0 .75rem;font-size:1.05rem">2. Risk Değerlendirmeleri ({{ $riskler->count() }}) &amp; ADEP / Tatbikatlar</h2>
            @forelse ($riskler as $r)
                <div style="padding:.45rem 0;border-bottom:1px solid #e2e8f0;font-size:.87rem">
                    <strong>{{ $r->belge_no ?: 'Risk Değerlendirmesi #'.$r->id }}</strong>
                    · Yöntem: {{ $r->yontem ?: '5x5' }}
                    · Tarih: {{ ($r->rapor_tarihi ?? $r->created_at)?->format('d.m.Y') }}
                    @if ($r->gecerlilik_tarihi) · Geçerlilik: {{ $r->gecerlilik_tarihi->format('d.m.Y') }} @endif
                </div>
            @empty
                <p style="font-size:.86rem;color:#64748b">Kayıtlı risk değerlendirmesi yok.</p>
            @endforelse

            <div class="ozet-grid" style="margin-top:.8rem">
                <div class="ozet-kutu">
                    <div class="et">Acil Durum Eylem Planı (ADEP)</div>
                    <div class="dg">{{ $adepler->count() ? ($adepler->first()->gecerlilik_tarihi?->format('d.m.Y') ?? 'Mevcut') : 'Kayıt yok' }}</div>
                </div>
                <div class="ozet-kutu">
                    <div class="et">Acil Durum Tatbikatı</div>
                    <div class="dg">{{ $tatbikatlar->count() }} kayıt @if ($tatbikatlar->first()?->tatbikat_tarihi) ({{ $tatbikatlar->first()->tatbikat_tarihi->format('d.m.Y') }}) @endif</div>
                </div>
                <div class="ozet-kutu">
                    <div class="et">Çalışan Temsilcisi Seçimi</div>
                    <div class="dg">{{ $temsilciSecim?->gorevlendirme_tarihi ? 'Atandı ('.$temsilciSecim->gorevlendirme_tarihi->format('d.m.Y').')' : 'Kayıt yok' }}</div>
                </div>
                <div class="ozet-kutu">
                    <div class="et">Aktif KKD Zimmet Kaydı</div>
                    <div class="dg">{{ $kkdSayisi }} zimmet</div>
                </div>
            </div>
        </div>

        <div class="kart">
            <h2 style="margin:0 0 .75rem;font-size:1.05rem">3. Periyodik Kontrol &amp; İş Ekipmanları ({{ $ekipmanlar->count() }}) · Ortam Ölçümleri ({{ $ortamOlcumleri->count() }})</h2>
            <table>
                <thead><tr><th>Ekipman</th><th>Son Muayene</th><th>Sonraki Muayene</th><th>Kontrol Kuruluşu / Sonuç</th></tr></thead>
                <tbody>
                    @forelse ($ekipmanlar as $e)
                        <tr>
                            <td><strong>{{ $e->ekipman_adi }}</strong></td>
                            <td>{{ $e->son_muayene_tarihi?->format('d.m.Y') ?: '—' }}</td>
                            <td>{{ $e->sonraki_vize_tarihi?->format('d.m.Y') ?: '—' }}</td>
                            <td>{{ $e->muayene_yapan ?: '—' }} @if ($e->sonuc === 'uygun_degil') <span class="rozet eksik">Uygun Değil</span> @endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="color:#64748b">Kayıtlı ekipman bulunmuyor.</td></tr>
                    @endforelse
                </tbody>
            </table>

            @if ($ortamOlcumleri->isNotEmpty())
                <table style="margin-top:.8rem">
                    <thead><tr><th>Ortam Ölçümü</th><th>Bölüm</th><th>Ölçüm Tarihi</th><th>Sonuç</th></tr></thead>
                    <tbody>
                        @foreach ($ortamOlcumleri as $o)
                            <tr>
                                <td><strong>{{ $o['parametre'] ?? 'Ortam Ölçümü' }}</strong></td>
                                <td>{{ $o['bolum'] ?: '—' }}</td>
                                <td>{{ $o['olcum_tarihi'] ?: '—' }}</td>
                                <td><span class="rozet {{ ($o['sonuc'] ?? '') === 'uygun_degil' || ($o['sonuc'] ?? '') === 'asim' ? 'eksik' : (($o['sonuc'] ?? '') === 'sinirda' ? 'uyari' : 'ok') }}">{{ $o['sonuc_etiketi'] ?? '—' }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="kart">
            <h2 style="margin:0 0 .75rem;font-size:1.05rem">4. İSG Eğitim Oturumları ({{ $egitimler->count() }}) · Kurul Toplantıları ({{ $kurullar->count() }}) · Yıllık Planlar ({{ $yillikPlanlar->count() }})</h2>
            @if ($egitimler->isNotEmpty())
                <table>
                    <thead><tr><th>Eğitim Konusu / Başlık</th><th>Tarih</th><th>Süre</th><th>Katılımcı</th></tr></thead>
                    <tbody>
                        @foreach ($egitimler as $eg)
                            <tr>
                                <td><strong>{{ $eg['baslik'] }}</strong></td>
                                <td>{{ $eg['tarih'] }}</td>
                                <td>{{ $eg['sure'] }}</td>
                                <td>{{ $eg['katilimci'] }} kişi</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p style="font-size:.86rem;color:#64748b">Kayıtlı yüz yüze eğitim oturumu bulunmuyor.</p>
            @endif
            @if ($kurullar->isNotEmpty())
                <table style="margin-top:.75rem">
                    <thead><tr><th>İSG Kurulu Toplantısı</th><th>Toplantı Tarihi</th><th>Durum</th></tr></thead>
                    <tbody>
                        @foreach ($kurullar as $kr)
                            <tr>
                                <td><strong>{{ $kr->toplanti_no ?: 'Toplantı #'.$kr->id }}</strong></td>
                                <td>{{ ($kr->tarih ?? $kr->created_at)?->format('d.m.Y') ?: '—' }}</td>
                                <td>{{ $kr->durum ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            @if ($yillikPlanlar->isNotEmpty())
                <table style="margin-top:.75rem">
                    <thead><tr><th>Yıllık Plan / Rapor</th><th>Yıl</th><th>Güncelleme</th></tr></thead>
                    <tbody>
                        @foreach ($yillikPlanlar as $yp)
                            <tr>
                                <td><strong>{{ $yp->yil }} Yılı Çalışma, Eğitim &amp; Değerlendirme Planı</strong></td>
                                <td>{{ $yp->yil ?: '—' }}</td>
                                <td>{{ ($yp->updated_at ?? $yp->created_at)?->format('d.m.Y') ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="kart">
            <h2 style="margin:0 0 .75rem;font-size:1.05rem">5. Saha DÖF · İş Kazaları · Onaylı Defter · Resmi İşveren Tebliğleri</h2>
            <div class="ozet-grid" style="margin-bottom:.75rem">
                <div class="ozet-kutu"><div class="et">Açık Saha Bulgusu / DÖF</div><div class="dg">{{ $acikDofSayisi }}</div></div>
                <div class="ozet-kutu"><div class="et">Kapatılan DÖF (Arşiv)</div><div class="dg">{{ $kapaliDofSayisi }}</div></div>
                <div class="ozet-kutu"><div class="et">Kayıtlı İş Kazası</div><div class="dg">{{ $kazalar->count() }}</div></div>
                <div class="ozet-kutu"><div class="et">Onaylı Defter Nüshası</div><div class="dg">{{ $onayliDefterler->count() }}</div></div>
            </div>

            @if ($tebligler->isNotEmpty())
                <table>
                    <thead><tr><th>Tebliğ No / Başlık</th><th>Kategori</th><th>Gönderim</th><th>Durum</th></tr></thead>
                    <tbody>
                        @foreach ($tebligler as $tb)
                            <tr>
                                <td><strong>{{ $tb->teblig_no }}</strong> — {{ $tb->title }}</td>
                                <td>{{ \App\Models\Teblig::KATEGORILER[$tb->category] ?? $tb->category }}</td>
                                <td>{{ $tb->sent_at?->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?: '—' }}</td>
                                <td><span class="rozet {{ $tb->status === 'ACKNOWLEDGED' ? 'ok' : ($tb->status === 'DISPUTED' ? 'eksik' : 'uyari') }}">{{ \App\Models\Teblig::DURUMLAR[$tb->status] ?? $tb->status }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="kart">
            <h2 style="margin:0 0 .75rem;font-size:1.05rem">6. İndirilebilir Resmi PDF Belgeleri ({{ count($indirilebilirEvraklar) }}) &amp; Yasal Arşiv ({{ $arsivler->count() }})</h2>
            @if (! empty($indirilebilirEvraklar))
                <table>
                    <thead><tr><th>Belge Türü</th><th>Tarih</th><th>İndir</th></tr></thead>
                    <tbody>
                        @foreach ($indirilebilirEvraklar as $ev)
                            @php $kodluAnahtar = rtrim(strtr(base64_encode($ev['anahtar']), '+/', '-_'), '='); @endphp
                            <tr>
                                <td><strong>{{ $ev['tip'] }}</strong></td>
                                <td>{{ $ev['tarih']->format('d.m.Y H:i') }}</td>
                                <td>
                                    <a class="btn btn-pdf" href="{{ route('mufettis.teftis.pdf', ['token' => $paylasim->token, 'anahtar' => $kodluAnahtar]) }}">PDF İndir</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            @if ($arsivler->isNotEmpty())
                <table style="margin-top:.8rem">
                    <thead><tr><th>Yüklü Arşiv Belgesi</th><th>Kategori</th><th>Başlangıç</th><th>Geçerlilik Bitiş</th></tr></thead>
                    <tbody>
                        @foreach ($arsivler as $a)
                            <tr>
                                <td><strong>{{ $a->etiket() }}</strong></td>
                                <td>{{ $a->kategori }}</td>
                                <td>{{ $a->baslangic_tarihi?->format('d.m.Y') ?: '—' }}</td>
                                <td>{{ $a->gecerlilik_sonu?->format('d.m.Y') ?: 'Süresiz' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <p style="text-align:center;font-size:.76rem;color:#64748b">
            KVKK m.6 &amp; 6331 m.15/5 gereği çalışanların kişisel sağlık ve tetkik verileri bu teftiş ekranında ve Denetim Klasörü ZIP paketinde gizlenmektedir. Tüm erişimler ve indirmeler tarih ve IP ile kayıt altına alınır.
        </p>
    @endif
</div>
</body>
</html>
