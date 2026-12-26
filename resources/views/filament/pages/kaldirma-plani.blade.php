@php
    $kutu = 'border:1px solid rgb(107 114 128 / .25);border-radius:.75rem;padding:.85rem;background:var(--mt-yuzey, #fff)';
    $girdi = 'width:100%;padding:.42rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $etiket = 'display:block;font-size:.74rem;font-weight:600;color:rgb(71 85 105);margin-bottom:.2rem';
    $btn = 'padding:.35rem .65rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .3);font-size:.78rem;background:transparent;cursor:pointer;white-space:nowrap';
    $hesap = $this->hesap;
    $riskRenk = match ($hesap['risk_seviyesi']) {
        'kirmizi' => '#b91c1c',
        'sari' => '#b45309',
        default => '#15803d',
    };
    $riskBg = match ($hesap['risk_seviyesi']) {
        'kirmizi' => '#fef2f2',
        'sari' => '#fffbeb',
        default => '#f0fdf4',
    };
@endphp

<x-filament-panels::page>
    <div style="display:flex;gap:.75rem;align-items:flex-end;flex-wrap:wrap">
        <div style="flex:1;min-width:260px;max-width:540px">
            <label style="{{ $etiket }}">İşyeri / Firma</label>
            <select wire:model.live="firmaId" style="{{ $girdi }}">
                <option value="">Firma seçin...</option>
                @foreach ($this->firmalar as $id => $unvan)
                    <option value="{{ $id }}">{{ $unvan }}</option>
                @endforeach
            </select>
        </div>
        @if ($this->firma)
            <div style="font-size:.78rem;color:rgb(100 116 139)">
                Tek vinçli kaldırma planı · 1–4 kollu sapan açı hesabı · Tek sayfa A4 saha formu
            </div>
        @endif
    </div>

    @if ($this->firma)
        <div style="display:grid;grid-template-columns:minmax(0,1.25fr) minmax(320px,0.95fr);gap:1rem;align-items:start">
            {{-- SOL: FORM --}}
            <div style="display:flex;flex-direction:column;gap:.85rem">
                {{-- 1. Operasyon & Vinç --}}
                <div style="{{ $kutu }}">
                    <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">1. Operasyon &amp; Vinç Bilgileri</div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
                        <div style="grid-column:1/-1">
                            <label style="{{ $etiket }}">Plan Adı *</label>
                            <input type="text" wire:model.live="planAdi" placeholder="Örn. B Blok Çatı Çelik Kiriş Montajı" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Çalışma Alanı / Lokasyon</label>
                            <input type="text" wire:model.live="calismaAlani" placeholder="Örn. Üretim Holü — Kuzey Kapısı" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Plan Tarihi</label>
                            <input type="date" wire:model.live="planTarihi" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Envanterden Vinç Seç (Ek-III Kaldırma &amp; İletme)</label>
                            <select wire:model.live="isEkipmaniId" style="{{ $girdi }}">
                                <option value="">— Manuel / Kiralık Vinç —</option>
                                @foreach ($this->vincEkipmanlari as $ek)
                                    <option value="{{ $ek->id }}">
                                        {{ $ek->ekipman_adi }}@if ($ek->kapasite) ({{ $ek->kapasite }})@endif — {{ $ek->vizeDurumEtiketi() }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Vinç Tipi</label>
                            <select wire:model.live="vincTipi" style="{{ $girdi }}">
                                @foreach (\App\Models\KaldirmaPlani::VINC_TIPLERI as $k => $ad)
                                    <option value="{{ $k }}">{{ $ad }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Vinç Adı / Marka-Model</label>
                            <input type="text" wire:model.live="vincAdi" placeholder="Örn. Liebherr LTM 1040 (40 t)" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Seri No / Plaka</label>
                            <input type="text" wire:model.live="vincSeriNo" placeholder="Örn. 16 ABC 123 / SN-4821" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Periyodik Muayene Vize Tarihi</label>
                            <input type="date" wire:model.live="vincVizeTarihi" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Plan Durumu</label>
                            <select wire:model.live="durum" style="{{ $girdi }}">
                                @foreach (\App\Models\KaldirmaPlani::DURUMLAR as $k => $ad)
                                    <option value="{{ $k }}" @disabled($k === 'onaylandi' && $hesap['kaldirma_yasak'])>
                                        {{ $ad }}@if ($k === 'onaylandi' && $hesap['kaldirma_yasak']) (Kapasite >%100 — Engelli)@endif
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- 2. Yük, Kapasite & Geometri --}}
                <div style="{{ $kutu }}">
                    <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">2. Yük, Vinç Kapasitesi &amp; Geometri</div>
                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem">
                        <div style="grid-column:1/-1">
                            <label style="{{ $etiket }}">Kaldırılacak Yük Tanımı</label>
                            <input type="text" wire:model.live="yukTanimi" placeholder="Örn. CNC İşleme Merkezi Gövdesi / IPE 300 Çelik Kiriş" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Net Yük Ağırlığı (kg)</label>
                            <input type="number" step="10" min="0" wire:model.live="yukAgirligiKg" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Dara (Kanca + Travers + Sapan, kg)</label>
                            <input type="number" step="10" min="0" wire:model.live="daraAgirligiKg" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Vinç Kapasitesi (R'de, kg) *</label>
                            <input type="number" step="50" min="0" wire:model.live="vincKapasitesiKg" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Çalışma Yarıçapı R (m)</label>
                            <input type="number" step="0.5" min="0" wire:model.live="calismaYaricapiM" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Bom Uzunluğu L (m)</label>
                            <input type="number" step="0.5" min="0" wire:model.live="bomUzunluguM" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Kaldırma Yüksekliği H (m)</label>
                            <input type="number" step="0.5" min="0" wire:model.live="kaldirmaYuksekligiM" style="{{ $girdi }}">
                        </div>
                    </div>
                </div>

                {{-- 3. Sapan & Aksesuar (1-4 kol açı hesabı) --}}
                <div style="{{ $kutu }}">
                    <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">3. Sapan &amp; Kaldırma Aksesuarı (1–4 Kol Açı Hesabı)</div>
                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem">
                        <div style="grid-column:span 2">
                            <label style="{{ $etiket }}">Sapan Tipi</label>
                            <select wire:model.live="sapanTip" style="{{ $girdi }}">
                                @foreach (\App\Models\KaldirmaPlani::SAPAN_TIPLERI as $k => $ad)
                                    <option value="{{ $k }}">{{ $ad }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Kol Sayısı</label>
                            <select wire:model.live="sapanKolSayisi" style="{{ $girdi }}">
                                <option value="1">1 Kol (M = 1.0)</option>
                                <option value="2">2 Kol (M = 1.4 / 1.0)</option>
                                <option value="3">3 Kol (M = 2.1 / 1.5)</option>
                                <option value="4">4 Kol (M = 2.1 / 1.5)</option>
                            </select>
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Sapan Düşey Açısı (β°)</label>
                            <select wire:model.live="sapanAci" style="{{ $girdi }}" @disabled($sapanKolSayisi <= 1)>
                                <option value="0">0° (Düşey)</option>
                                <option value="30">30° (≤45°)</option>
                                <option value="45">45° (≤45°)</option>
                                <option value="60">60° (45°–60°)</option>
                                <option value="70">70° (>60° Yasak!)</option>
                            </select>
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Tek Kol WLL Kapasitesi (kg)</label>
                            <input type="number" step="50" min="0" wire:model.live="sapanTekKolWll" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Kilit / Mapa WLL (kg)</label>
                            <input type="number" step="50" min="0" wire:model.live="sapanKilitWll" style="{{ $girdi }}">
                        </div>
                    </div>
                </div>

                {{-- 4. Saha Ön Kontrol Listesi --}}
                <div style="{{ $kutu }}">
                    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.6rem;gap:.5rem;flex-wrap:wrap">
                        <span style="font-weight:700;font-size:.88rem;color:#0f294a">4. Rüzgar, Zemin, Enerji Hattı &amp; Saha Kontrol Listesi</span>
                        <div style="display:flex;align-items:center;gap:.4rem">
                            <label style="font-size:.74rem;font-weight:600;color:rgb(71 85 105)">Rüzgar Hızı (m/s):</label>
                            <input type="number" step="0.5" min="0" max="60" wire:model.live="kontrolListesi.ruzgar_hizi_ms" placeholder="Örn. 6" style="{{ $girdi }};width:84px">
                        </div>
                    </div>
                    <div style="display:flex;flex-direction:column;gap:.4rem">
                        @foreach (\App\Models\KaldirmaPlani::KONTROL_MADDELERI as $anahtar => $metin)
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:.6rem;padding:.32rem .5rem;border:1px solid rgb(107 114 128 / .18);border-radius:.45rem">
                                <span style="font-size:.78rem">{{ $metin }}</span>
                                <select wire:model.live="kontrolListesi.{{ $anahtar }}" style="{{ $girdi }};width:130px;flex-shrink:0">
                                    <option value="uygun">✓ Uygun</option>
                                    <option value="uygun_degil">✗ Uygun Değil</option>
                                    <option value="muaf">— Muaf</option>
                                </select>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- 5. Görevliler & İmzalar --}}
                <div style="{{ $kutu }}">
                    <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">5. Operasyon Görevlileri &amp; İmzalar</div>
                    <datalist id="kaldirma-calisanlar">
                        @foreach ($this->calisanAdlari as $cAd)<option value="{{ $cAd }}">@endforeach
                    </datalist>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
                        <div>
                            <label style="{{ $etiket }}">Vinç Operatörü</label>
                            <input type="text" list="kaldirma-calisanlar" wire:model.live="imzalar.operator_ad" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Operatör Belge No (G / MYK)</label>
                            <input type="text" wire:model.live="imzalar.operator_belge" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">İşaretçi / Sapan Bağlayıcı</label>
                            <input type="text" list="kaldirma-calisanlar" wire:model.live="imzalar.isaretci_ad" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">Kaldırma Sorumlusu</label>
                            <input type="text" list="kaldirma-calisanlar" wire:model.live="imzalar.sorumlu_ad" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">İSG Uzmanı (İGU)</label>
                            <input type="text" wire:model.live="imzalar.igu_ad" style="{{ $girdi }}">
                        </div>
                        <div>
                            <label style="{{ $etiket }}">İşveren / Şantiye Şefi</label>
                            <input type="text" wire:model.live="imzalar.isveren_ad" style="{{ $girdi }}">
                        </div>
                        <div style="grid-column:1/-1">
                            <label style="{{ $etiket }}">Özel Notlar / Ek Önlemler</label>
                            <textarea rows="2" wire:model.live="ozelNotlar" style="{{ $girdi }}"></textarea>
                        </div>
                    </div>

                    <div style="display:flex;gap:.5rem;margin-top:.85rem;flex-wrap:wrap">
                        <button type="button" wire:click="kaydet"
                            style="{{ $btn }};background:#15803d;color:#fff;border-color:#15803d;font-weight:700;padding:.45rem 1rem">
                            ✔ {{ $seciliId ? 'Değişiklikleri Kaydet' : 'Kaldırma Planını Kaydet' }}
                        </button>
                        @if ($seciliId)
                            <button type="button" wire:click="pdfIndir"
                                style="{{ $btn }};background:#1d4ed8;color:#fff;border-color:#1d4ed8;font-weight:700;padding:.45rem 1rem">
                                📄 A4 Saha Formu PDF İndir
                            </button>
                        @endif
                    </div>
                </div>
            </div>

            {{-- SAĞ: CANLI HESAP + 2B SVG ŞEMA + KAYITLI PLANLAR --}}
            <div style="display:flex;flex-direction:column;gap:.85rem;position:sticky;top:1rem">
                {{-- Canlı Doluluk & Risk Özeti --}}
                <div style="{{ $kutu }};background:{{ $riskBg }};border-color:{{ $riskRenk }}">
                    <div style="display:flex;justify-content:space-between;align-items:baseline;gap:.5rem">
                        <span style="font-size:.76rem;font-weight:700;color:{{ $riskRenk }}">VİNÇ DOLULUK ORANI</span>
                        <span style="font-size:1.55rem;font-weight:800;color:{{ $riskRenk }}">
                            %{{ number_format($hesap['doluluk_orani'], 1, ',', '.') }}
                        </span>
                    </div>
                    <div style="font-size:.78rem;font-weight:700;color:{{ $riskRenk }};margin-top:.15rem">
                        {{ $hesap['risk_etiketi'] }}
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:.4rem;margin-top:.6rem;font-size:.76rem">
                        <div>Toplam Brüt Yük: <strong>{{ number_format($hesap['toplam_yuk_kg'], 0, ',', '.') }} kg</strong></div>
                        <div>Vinç Kapasitesi: <strong>{{ number_format($hesap['vinc_kapasitesi_kg'], 0, ',', '.') }} kg</strong></div>
                        <div>Sapan Katsayısı: <strong>M = {{ number_format((float) $hesap['sapan']['aci_katsayisi'], 1, ',', '.') }}</strong></div>
                        <div>Etkin Sapan WLL: <strong>{{ number_format((float) $hesap['sapan']['etkin_kapasite_kg'], 0, ',', '.') }} kg</strong> (%{{ number_format((float) $hesap['sapan']['sapan_doluluk_orani'], 1, ',', '.') }})</div>
                    </div>

                    @if (! empty($hesap['uyarilar']))
                        <div style="margin-top:.6rem;display:flex;flex-direction:column;gap:.3rem">
                            @foreach ($hesap['uyarilar'] as $u)
                                <div style="font-size:.75rem;padding:.35rem .5rem;border-radius:.4rem;background:{{ $u['seviye'] === 'kirmizi' ? '#fee2e2' : '#fef3c7' }};color:{{ $u['seviye'] === 'kirmizi' ? '#991b1b' : '#92400e' }};font-weight:600">
                                    {{ $u['seviye'] === 'kirmizi' ? '⛔' : '⚠' }} {{ $u['mesaj'] }}
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Canlı 2B SVG Yan Kesit Şeması --}}
                <div style="{{ $kutu }};padding:.5rem">
                    <div style="width:100%;overflow:hidden">{!! $this->semaSvg !!}</div>
                </div>

                {{-- Firmanın Kayıtlı Kaldırma Planları --}}
                <div style="{{ $kutu }}">
                    <div style="font-weight:700;font-size:.84rem;margin-bottom:.5rem;color:#0f294a">
                        Kayıtlı Kaldırma Planları ({{ $this->planlar->count() }})
                    </div>
                    @forelse ($this->planlar as $p)
                        @php
                            $pRenk = match ($p->risk_seviyesi) {
                                'kirmizi' => '#b91c1c',
                                'sari' => '#b45309',
                                default => '#15803d',
                            };
                        @endphp
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.4rem;padding:.45rem;border:1px solid {{ $seciliId === $p->id ? '#2563eb' : 'rgb(107 114 128 / .2)' }};border-radius:.5rem;margin-bottom:.4rem">
                            <div style="min-width:0">
                                <div style="font-size:.78rem;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                                    {{ $p->plan_adi }}
                                </div>
                                <div style="font-size:.71rem;color:rgb(100 116 139)">
                                    {{ $p->belgeNo() }} · {{ $p->plan_tarihi?->format('d.m.Y') }} ·
                                    <strong style="color:{{ $pRenk }}">%{{ number_format((float) $p->doluluk_orani, 1, ',', '.') }}</strong> ·
                                    {{ \App\Models\KaldirmaPlani::DURUMLAR[$p->durum] ?? $p->durum }}
                                </div>
                            </div>
                            <div style="display:flex;gap:.25rem;flex-shrink:0">
                                <button type="button" wire:click="planYukle({{ $p->id }})" style="{{ $btn }};font-size:.71rem;padding:.2rem .45rem">Aç</button>
                                <button type="button" wire:click="pdfIndir({{ $p->id }})" style="{{ $btn }};font-size:.71rem;padding:.2rem .45rem">PDF</button>
                                <button type="button" wire:click="planCogalt({{ $p->id }})" style="{{ $btn }};font-size:.71rem;padding:.2rem .45rem" title="Çoğalt">⧉</button>
                                <button type="button" wire:click="planSil({{ $p->id }})" wire:confirm="Bu kaldırma planı silinsin mi?" style="{{ $btn }};font-size:.71rem;padding:.2rem .45rem;color:#b91c1c">✕</button>
                            </div>
                        </div>
                    @empty
                        <div style="font-size:.76rem;color:rgb(100 116 139)">Bu firma için henüz kayıtlı kaldırma planı yok.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @else
        <p style="color:rgb(107 114 128);margin-top:1rem">Kaldırma planı hazırlamak için önce bir firma seçin.</p>
    @endif
</x-filament-panels::page>
