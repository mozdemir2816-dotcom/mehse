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
    $sekmeStil = fn (string $s): string => $aktifSekme === $s
        ? 'padding:.48rem .85rem;border-radius:.5rem;font-size:.79rem;font-weight:700;background:#0f294a;color:#fff;border:1px solid #0f294a;cursor:pointer'
        : 'padding:.48rem .85rem;border-radius:.5rem;font-size:.79rem;font-weight:600;background:transparent;color:rgb(51 65 85);border:1px solid rgb(107 114 128 / .3);cursor:pointer';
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
                Kaldırma Planı &amp; Metot Beyanı (F01–F06) · 1–4 kollu sapan hesabı · 1s Saha PDF · Tam Paket PDF · Word (.docx)
            </div>
        @endif
    </div>

    @if ($this->firma)
        <div style="display:grid;grid-template-columns:minmax(0,1.25fr) minmax(320px,0.95fr);gap:1rem;align-items:start">
            {{-- SOL: SEKMELİ FORM --}}
            <div style="display:flex;flex-direction:column;gap:.85rem">
                {{-- Form Sekme Şeridi --}}
                <div style="display:flex;gap:.45rem;flex-wrap:wrap">
                    <button type="button" wire:click="$set('aktifSekme', 'plan')" style="{{ $sekmeStil('plan') }}">
                        1. Plan, Yük &amp; Hesap (F06)
                    </button>
                    <button type="button" wire:click="$set('aktifSekme', 'ekipman_sicil')" style="{{ $sekmeStil('ekipman_sicil') }}">
                        2. Aksesuar Sicili &amp; Vinç Kontrolü (F02–F03)
                        @if (count($ekVeriler['aksesuar_sicili'] ?? []) > 0)
                            <span style="margin-left:.25rem;opacity:.85">({{ count($ekVeriler['aksesuar_sicili']) }})</span>
                        @endif
                    </button>
                    <button type="button" wire:click="$set('aktifSekme', 'metot_sepet')" style="{{ $sekmeStil('metot_sepet') }}">
                        3. Metot Beyanı &amp; Personel Sepeti (MS / F04–F05)
                        @if (! empty($ekVeriler['personel_sepeti']['aktif']))
                            <span style="margin-left:.25rem;background:#dc2626;color:#fff;padding:.05rem .35rem;border-radius:999px;font-size:.66rem">SEPET</span>
                        @endif
                    </button>
                </div>

                @if ($aktifSekme === 'plan')
                    {{-- 1. Operasyon & Vinç --}}
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">1. Operasyon &amp; Vinç Bilgileri (F01)</div>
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
                                <label style="{{ $etiket }}">Vinç / İş Makinesi Tipi</label>
                                <select wire:model.live="vincTipi" style="{{ $girdi }}">
                                    @foreach (\App\Models\KaldirmaPlani::VINC_TIPLERI as $k => $ad)
                                        <option value="{{ $k }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="grid-column:1/-1;padding:.45rem .6rem;border-radius:.45rem;background:rgb(15 41 74 / .04);border:1px dashed rgb(15 41 74 / .22);display:flex;align-items:center;justify-content:space-between;gap:.45rem;flex-wrap:wrap">
                                <span style="font-size:.73rem;font-weight:700;color:#0f294a">Adam Kaldırma / Personel Sepeti Hızlı Şablon:</span>
                                <div style="display:flex;gap:.3rem;flex-wrap:wrap">
                                    <button type="button" wire:click="personelMakinesiSec('sepetli_vinc')" style="{{ $btn }};font-size:.72rem;border-color:#0284c7;color:#0369a1">Sepetli Vinç</button>
                                    <button type="button" wire:click="personelMakinesiSec('eklemli_manlift')" style="{{ $btn }};font-size:.72rem;border-color:#ea580c;color:#c2410c">Eklemli Manlift</button>
                                    <button type="button" wire:click="personelMakinesiSec('makasli_platform')" style="{{ $btn }};font-size:.72rem;border-color:#ca8a04;color:#a16207">Makaslı Platform</button>
                                    <button type="button" wire:click="personelMakinesiSec('mobil')" style="{{ $btn }};font-size:.72rem;border-color:#b91c1c;color:#b91c1c">Vinç + Asılı Sepet (≤%50)</button>
                                </div>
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
                                            {{ $ad }}@if ($k === 'onaylandi' && $hesap['kaldirma_yasak']) (Kapasite >%{{ (int) $hesap['maks_izinli_doluluk'] }} — Engelli)@endif
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="grid-column:1/-1;display:flex;align-items:center;justify-content:space-between;gap:.6rem;flex-wrap:wrap;padding:.45rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .25);background:rgb(107 114 128 / .03)">
                                <div style="flex:1;min-width:210px">
                                    <label style="{{ $etiket }}">Saha / Ekipman Referans Fotoğrafı (Opsiyonel · JPG/PNG/WEBP, maks. 4 MB)</label>
                                    <input type="file" wire:model="ekipmanFoto" accept="image/jpeg,image/png,image/webp" style="font-size:.76rem">
                                    @error('ekipmanFoto')<div style="color:#b91c1c;font-size:.72rem;margin-top:.2rem">{{ $message }}</div>@enderror
                                </div>
                                @if ($this->ekipmanFotoOnizlemeUri)
                                    <div style="display:flex;align-items:center;gap:.5rem">
                                        <img src="{{ $this->ekipmanFotoOnizlemeUri }}" alt="Ekipman Fotoğrafı" style="height:46px;width:68px;object-fit:cover;border-radius:.35rem;border:1px solid rgb(107 114 128 / .35)">
                                        <button type="button" wire:click="ekipmanFotoSil" style="{{ $btn }};color:#b91c1c;font-size:.72rem">Fotoğrafı Kaldır</button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>

                    {{-- 2. Yük, Kapasite & Geometri + F06 Yük Değerlendirme --}}
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">2. Yük, Kapasite, Geometri &amp; Zemin Değerlendirmesi (F06)</div>
                        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem">
                            <div style="grid-column:span 2">
                                <label style="{{ $etiket }}">Kaldırılacak Yük Tanımı</label>
                                <input type="text" wire:model.live="yukTanimi" placeholder="Örn. CNC İşleme Merkezi Gövdesi / IPE 300 Çelik Kiriş" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Yük Şekli / Tipi (2B Şema)</label>
                                <select wire:model.live="ekVeriler.yuk_degerlendirme.yuk_sekli" style="{{ $girdi }}">
                                    @foreach (\App\Models\KaldirmaPlani::YUK_SEKILLERI as $k => $ad)
                                        <option value="{{ $k }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="{{ $etiket }}">Şekil / Özel Tarif (Kaldırma Kulağı, Ağırlık Dağılımı vb.)</label>
                                <input type="text" wire:model.live="ekVeriler.yuk_degerlendirme.yuk_tarifi" placeholder="Örn. 12 m uzunluğunda asimetrik çelik makas, sol uç daha ağır, 2 adet kaldırma kulağı kaynaklı" style="{{ $girdi }}">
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
                                <label style="{{ $etiket }}">Vinç Kapasitesi (Etkin R'de, kg) *</label>
                                <input type="number" step="50" min="0" wire:model.live="vincKapasitesiKg" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Ana Yarıçap R (m)</label>
                                <input type="number" step="0.5" min="0" wire:model.live="calismaYaricapiM" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Alış Yarıçapı R1 (m)</label>
                                <input type="number" step="0.5" min="0" wire:model.live="ekVeriler.yuk_degerlendirme.alis_yaricapi_m" placeholder="Opsiyonel" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Bırakış Yarıçapı R2 (m)</label>
                                <input type="number" step="0.5" min="0" wire:model.live="ekVeriler.yuk_degerlendirme.birakis_yaricapi_m" placeholder="Opsiyonel" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Bom Uzunluğu L (m)</label>
                                <input type="number" step="0.5" min="0" wire:model.live="bomUzunluguM" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Kaldırma Yüksekliği H (m)</label>
                                <input type="number" step="0.5" min="0" wire:model.live="kaldirmaYuksekligiM" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Bom Açısı (° — boşsa otomatik)</label>
                                <input type="number" step="0.5" min="0" max="89" wire:model.live="bomAcisiDerece" placeholder="{{ $hesap['bom_acisi_derece'] !== null ? $hesap['bom_acisi_derece'].'°' : 'Otomatik' }}" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Yük Uzunluğu U (m)</label>
                                <input type="number" step="0.1" min="0" wire:model.live="ekVeriler.yuk_degerlendirme.uzunluk_m" placeholder="Örn. 3.2" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Yük Genişliği G (m)</label>
                                <input type="number" step="0.1" min="0" wire:model.live="ekVeriler.yuk_degerlendirme.genislik_m" placeholder="Örn. 1.8" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Yük Yüksekliği Y (m)</label>
                                <input type="number" step="0.1" min="0" wire:model.live="ekVeriler.yuk_degerlendirme.yukseklik_m" placeholder="Örn. 2.1" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Ağırlık Merkezi (COG)</label>
                                <select wire:model.live="ekVeriler.yuk_degerlendirme.agirlik_merkezi" style="{{ $girdi }}">
                                    @foreach (\App\Models\KaldirmaPlani::AGIRLIK_MERKEZI_SECENEKLERI as $k => $ad)
                                        <option value="{{ $k }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="grid-column:span 2">
                                <label style="{{ $etiket }}">COG / Kaldırma Noktası Notu (Opsiyonel)</label>
                                <input type="text" wire:model.live="ekVeriler.yuk_degerlendirme.cog_notu" placeholder="Örn. Sol uçta redüktör mevcut, sol kol kısaltılacak" style="{{ $girdi }}">
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="display:flex;align-items:center;gap:.45rem;font-size:.78rem;font-weight:600;color:{{ ! empty($ekVeriler['yuk_degerlendirme']['keskin_kenar']) ? '#b45309' : 'rgb(51 65 85)' }};cursor:pointer;padding:.38rem .55rem;border-radius:.45rem;background:{{ ! empty($ekVeriler['yuk_degerlendirme']['keskin_kenar']) ? '#fffbeb' : 'rgb(107 114 128 / .04)' }};border:1px solid {{ ! empty($ekVeriler['yuk_degerlendirme']['keskin_kenar']) ? '#fbbf24' : 'rgb(107 114 128 / .2)' }}">
                                    <input type="checkbox" wire:model.live="ekVeriler.yuk_degerlendirme.keskin_kenar">
                                    <span>Keskin Kenar Mevcut — Sapan Koruyucu / Köşe Pedi Zorunludur (F03 &amp; F06 PDF'e işlenir)</span>
                                </label>
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Kaldırma Noktası / Mapa Adedi</label>
                                <input type="number" min="1" max="16" wire:model.live="ekVeriler.yuk_degerlendirme.kaldirma_noktasi_adedi" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Zemin Tipi</label>
                                <select wire:model.live="ekVeriler.yuk_degerlendirme.zemin_tipi" style="{{ $girdi }}">
                                    @foreach (\App\Models\KaldirmaPlani::ZEMIN_TIPLERI as $k => $ad)
                                        <option value="{{ $k }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="{{ $etiket }}">Denge Ayağı Takoz / Dağıtıcı Plaka Özelliği</label>
                                <input type="text" wire:model.live="ekVeriler.yuk_degerlendirme.takoz_plaka_ebat" placeholder="Örn. 100 × 100 × 5 cm çelik / sert ahşap plaka" style="{{ $girdi }}">
                            </div>
                        </div>

                        <div style="margin-top:.65rem;padding-top:.6rem;border-top:1px dashed rgb(107 114 128 / .25)">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:.45rem;flex-wrap:wrap;margin-bottom:.4rem">
                                <div style="font-size:.75rem;font-weight:700;color:#0f294a">
                                    Kaldırma Grafiği / Yük Diyagramı ({{ $vincTipi === 'makasli_platform' ? 'Yükseklik H → Kapasite' : 'Yarıçap R → Kapasite' }})
                                </div>
                                <div style="display:flex;gap:.3rem;flex-wrap:wrap">
                                    <button type="button" wire:click="grafiktenKapasiteAl" style="{{ $btn }};font-size:.72rem;border-color:#15803d;color:#15803d;font-weight:600">Grafikten Kapasiteyi Al</button>
                                    <button type="button" wire:click="diyagramVarsayilanYukle" style="{{ $btn }};font-size:.72rem">Makine Varsayılanı</button>
                                    <button type="button" wire:click="diyagramSatirEkle" style="{{ $btn }};font-size:.72rem">+ Nokta</button>
                                </div>
                            </div>
                            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.35rem">
                                @foreach ($ekVeriler['yuk_diyagrami'] ?? [] as $dIdx => $dn)
                                    <div wire:key="dg-{{ $dIdx }}" style="display:flex;gap:.25rem;align-items:center;padding:.25rem .35rem;border-radius:.38rem;background:rgb(107 114 128 / .05)">
                                        <input type="number" step="0.5" min="0.5" wire:model.live="ekVeriler.yuk_diyagrami.{{ $dIdx }}.yaricap_m" title="{{ $vincTipi === 'makasli_platform' ? 'Yükseklik (m)' : 'Yarıçap (m)' }}" placeholder="m" style="width:54px;padding:.22rem .3rem;border-radius:.32rem;border:1px solid rgb(107 114 128 / .35);font-size:.74rem">
                                        <span style="font-size:.7rem;color:rgb(100 116 139)">m:</span>
                                        <input type="number" step="50" min="50" wire:model.live="ekVeriler.yuk_diyagrami.{{ $dIdx }}.kapasite_kg" title="Kapasite (kg)" placeholder="kg" style="flex:1;min-width:58px;padding:.22rem .3rem;border-radius:.32rem;border:1px solid rgb(107 114 128 / .35);font-size:.74rem">
                                        <span style="font-size:.68rem;color:rgb(100 116 139)">kg</span>
                                        @if (count($ekVeriler['yuk_diyagrami'] ?? []) > 2)
                                            <button type="button" wire:click="diyagramSatirSil({{ $dIdx }})" style="border:0;background:transparent;color:#b91c1c;cursor:pointer;font-size:.76rem;padding:0 .15rem">×</button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            @if ($hesap['diyagram_kapasitesi_kg'] !== null)
                                <div style="margin-top:.32rem;font-size:.72rem;color:rgb(71 85 105)">
                                    Diyagramda mevcut çalışma noktası için okunan kapasite:
                                    <strong>{{ $hesap['diyagram_kapasitesi_kg'] > 0 ? number_format((float) $hesap['diyagram_kapasitesi_kg'], 0, ',', '.').' kg' : 'Erişim Dışı (0 kg)' }}</strong>
                                </div>
                            @endif
                        </div>

                        <div style="margin-top:.65rem;padding-top:.6rem;border-top:1px dashed rgb(107 114 128 / .25)">
                            <div style="font-size:.75rem;font-weight:700;color:#0f294a;margin-bottom:.35rem">İlave Kritik Kaldırma Kriterleri (Seçiliyse Plan Otomatik KRİTİK Olur)</div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:.35rem">
                                @foreach (\App\Models\KaldirmaPlani::KRITIK_KRITERLER as $k => $ad)
                                    <label style="display:flex;align-items:center;gap:.4rem;font-size:.76rem;cursor:pointer">
                                        <input type="checkbox" value="{{ $k }}" wire:model.live="ekVeriler.yuk_degerlendirme.kritik_kriterler">
                                        <span>{{ $ad }}</span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- 3. Sapan & Aksesuar Açı Hesabı --}}
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">3. Ana Sapan / Aksesuar Açı Hesabı (EN 818 / EN 1492 / EN 13414)</div>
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
                                <label style="{{ $etiket }}">Kol Sayısı (1–4)</label>
                                <select wire:model.live="sapanKolSayisi" style="{{ $girdi }}">
                                    <option value="1">1 Kol (Düşey · M=1,0)</option>
                                    <option value="2">2 Kol (M=1,4 / 1,0)</option>
                                    <option value="3">3 Kol (M=2,1 / 1,5)</option>
                                    <option value="4">4 Kol (M=2,1 / 1,5)</option>
                                </select>
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Düşey Açı β (° — maks. 60°)</label>
                                <input type="number" step="5" min="0" max="85" wire:model.live="sapanAci" @disabled($sapanKolSayisi <= 1) style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Tek Kol WLL (kg)</label>
                                <input type="number" step="100" min="0" wire:model.live="sapanTekKolWll" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Kilit / Mapa WLL (kg)</label>
                                <input type="number" step="100" min="0" wire:model.live="sapanKilitWll" style="{{ $girdi }}">
                            </div>
                        </div>
                        <div style="margin-top:.55rem;padding:.45rem .6rem;border-radius:.45rem;background:rgb(15 41 74 / .05);font-size:.77rem;display:flex;justify-content:space-between;flex-wrap:wrap;gap:.5rem">
                            <span>Açı Katsayısı (M): <strong>{{ number_format((float) $hesap['sapan']['aci_katsayisi'], 1, ',', '.') }}</strong></span>
                            <span>Etkin Sapan WLL: <strong>{{ number_format((float) $hesap['sapan']['etkin_kapasite_kg'], 0, ',', '.') }} kg</strong></span>
                            <span>Sapan Doluluk: <strong style="color:{{ $hesap['sapan']['sapan_risk'] === 'kirmizi' ? '#b91c1c' : ($hesap['sapan']['sapan_risk'] === 'sari' ? '#b45309' : '#15803d') }}">%{{ number_format((float) $hesap['sapan']['sapan_doluluk_orani'], 1, ',', '.') }}</strong></span>
                            @if (! empty($hesap['sapan']['onerilen_wll_metin']))
                                <span style="width:100%;color:#b45309;font-weight:700">Üst Sınıf Sapan Önerisi (&gt;%85): Tek kol için {{ $hesap['sapan']['onerilen_wll_metin'] }} kullanın.</span>
                            @endif
                        </div>
                    </div>

                    {{-- 4. Saha Ön Kontrol Listesi --}}
                    <div style="{{ $kutu }}">
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:.6rem;gap:.5rem;flex-wrap:wrap">
                            <div style="font-weight:700;font-size:.88rem;color:#0f294a">4. Saha Ön Kontrol Listesi</div>
                            <div style="display:flex;align-items:center;gap:.4rem">
                                <label style="font-size:.74rem;font-weight:600;color:rgb(71 85 105)">Rüzgar Hızı (m/s):</label>
                                <input type="number" step="0.5" min="0" max="60" wire:model.live="kontrolListesi.ruzgar_hizi_ms" placeholder="Örn. 6.5" style="width:92px;padding:.3rem .45rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .35);font-size:.78rem">
                            </div>
                        </div>
                        <div style="display:flex;flex-direction:column;gap:.4rem">
                            @foreach (\App\Models\KaldirmaPlani::KONTROL_MADDELERI as $k => $metin)
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.32rem .5rem;border-radius:.4rem;background:rgb(107 114 128 / .05)">
                                    <span style="font-size:.78rem">{{ $metin }}</span>
                                    <select wire:model.live="kontrolListesi.{{ $k }}" style="width:128px;padding:.26rem .4rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .35);font-size:.76rem">
                                        <option value="uygun">✓ Uygun</option>
                                        <option value="uygun_degil">✗ Uygun Değil</option>
                                        <option value="muaf">— Muaf</option>
                                    </select>
                                </div>
                            @endforeach
                        </div>
                        <div style="margin-top:.6rem">
                            <label style="{{ $etiket }}">Özel Notlar / Saha Talimatı</label>
                            <textarea rows="2" wire:model.live="ozelNotlar" placeholder="Kılavuz halat (tag-line), trafik kesme, özel kısıtlar..." style="{{ $girdi }}"></textarea>
                        </div>
                    </div>

                    {{-- 5. Görevliler & İmza Alanları --}}
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">5. Operasyon Ekibi &amp; İmza Alanları</div>
                        <datalist id="kld-calisanlar">
                            @foreach ($this->calisanAdlari as $ad)
                                <option value="{{ $ad }}"></option>
                            @endforeach
                        </datalist>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
                            <div>
                                <label style="{{ $etiket }}">Vinç Operatörü</label>
                                <input type="text" list="kld-calisanlar" wire:model.live="imzalar.operator_ad" placeholder="Ad Soyad" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Operatör Belge / MYK No</label>
                                <input type="text" wire:model.live="imzalar.operator_belge" placeholder="Örn. G-2024/1150" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">İşaretçi / Sapan Bağlayıcı</label>
                                <input type="text" list="kld-calisanlar" wire:model.live="imzalar.isaretci_ad" placeholder="Ad Soyad" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">Kaldırma Sorumlusu</label>
                                <input type="text" list="kld-calisanlar" wire:model.live="imzalar.sorumlu_ad" placeholder="Ad Soyad" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">İSG Uzmanı (İGU)</label>
                                <input type="text" wire:model.live="imzalar.igu_ad" placeholder="Ad Soyad" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">İşveren / Şantiye Şefi</label>
                                <input type="text" wire:model.live="imzalar.isveren_ad" placeholder="Ad Soyad" style="{{ $girdi }}">
                            </div>
                        </div>
                    </div>
                @elseif ($aktifSekme === 'ekipman_sicil')
                    {{-- EK F03: Aksesuar Sicili (Rigging Register) --}}
                    <div style="{{ $kutu }}">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.6rem">
                            <div style="font-weight:700;font-size:.88rem;color:#0f294a">EK F03 — Kaldırma Aksesuar Sicili (Rigging Register)</div>
                            <button type="button" wire:click="aksesuarSatirEkle" style="{{ $btn }}">+ Boş Satır Ekle</button>
                        </div>

                        <div style="display:flex;gap:.45rem;align-items:center;margin-bottom:.7rem;flex-wrap:wrap">
                            <select wire:model="eklenecekAksesuarId" style="flex:1;min-width:220px;padding:.38rem .55rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);font-size:.78rem">
                                <option value="">Firma Ek-III envanterinden aksesuar ekle...</option>
                                @foreach ($this->vincEkipmanlari as $ek)
                                    <option value="{{ $ek->id }}">{{ $ek->ekipman_adi }}@if ($ek->seri_no) [{{ $ek->seri_no }}]@endif @if ($ek->kapasite) ({{ $ek->kapasite }})@endif</option>
                                @endforeach
                            </select>
                            <button type="button" wire:click="ekipmandanAksesuarEkle" style="{{ $btn }}">Envanterden Ekle</button>
                        </div>

                        @forelse ($ekVeriler['aksesuar_sicili'] ?? [] as $idx => $satir)
                            <div wire:key="ak-{{ $idx }}" style="display:grid;grid-template-columns:1.2fr 1fr .8fr .85fr .95fr .85fr auto;gap:.35rem;align-items:end;padding:.45rem;margin-bottom:.4rem;border-radius:.45rem;background:rgb(107 114 128 / .05)">
                                <div>
                                    <label style="font-size:.68rem;color:rgb(71 85 105)">Tür</label>
                                    <select wire:model.live="ekVeriler.aksesuar_sicili.{{ $idx }}.tur" style="{{ $girdi }}">
                                        @foreach (\App\Models\KaldirmaPlani::AKSESUAR_TURLERI as $k => $ad)
                                            <option value="{{ $k }}">{{ $ad }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label style="font-size:.68rem;color:rgb(71 85 105)">Etiket / Seri No</label>
                                    <input type="text" wire:model.live="ekVeriler.aksesuar_sicili.{{ $idx }}.etiket_no" placeholder="Örn. SPN-04" style="{{ $girdi }}">
                                </div>
                                <div>
                                    <label style="font-size:.68rem;color:rgb(71 85 105)">WLL (kg)</label>
                                    <input type="number" step="100" min="0" wire:model.live="ekVeriler.aksesuar_sicili.{{ $idx }}.wll_kg" style="{{ $girdi }}">
                                </div>
                                <div>
                                    <label style="font-size:.68rem;color:rgb(71 85 105)">Renk Kodu</label>
                                    <input type="text" wire:model.live="ekVeriler.aksesuar_sicili.{{ $idx }}.renk_kodu" placeholder="Mavi (Q1)" style="{{ $girdi }}">
                                </div>
                                <div>
                                    <label style="font-size:.68rem;color:rgb(71 85 105)">Vize Tarihi</label>
                                    <input type="date" wire:model.live="ekVeriler.aksesuar_sicili.{{ $idx }}.vize_tarihi" style="{{ $girdi }}">
                                </div>
                                <div>
                                    <label style="font-size:.68rem;color:rgb(71 85 105)">Görsel Kontrol</label>
                                    <select wire:model.live="ekVeriler.aksesuar_sicili.{{ $idx }}.durum" style="{{ $girdi }}">
                                        <option value="uygun">✓ Uygun</option>
                                        <option value="uygun_degil">✗ Uygun Değil</option>
                                    </select>
                                </div>
                                <button type="button" wire:click="aksesuarSatirSil({{ $idx }})" style="{{ $btn }};color:#b91c1c">Sil</button>
                            </div>
                        @empty
                            <div style="font-size:.78rem;color:rgb(100 116 139);padding:.6rem;text-align:center;border:1px dashed rgb(107 114 128 / .3);border-radius:.45rem">
                                Henüz ayrı aksesuar satırı eklenmedi (boş bırakılırsa F03 çıktısında ana sapan bilgisi listelenir).
                            </div>
                        @endforelse
                    </div>

                    {{-- EK F02: Vinç Operasyon Öncesi Mekanik & Emniyet Cihazı Kontrolü --}}
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">EK F02 — Vinç Operasyon Öncesi Mekanik &amp; Emniyet Cihazı Kontrol Listesi</div>
                        <div style="display:flex;flex-direction:column;gap:.4rem">
                            @foreach (\App\Models\KaldirmaPlani::VINC_KONTROL_MADDELERI as $k => $metin)
                                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.34rem .55rem;border-radius:.4rem;background:rgb(107 114 128 / .05)">
                                    <span style="font-size:.78rem">{{ $metin }}</span>
                                    <select wire:model.live="ekVeriler.vinc_kontrol.{{ $k }}" style="width:128px;padding:.26rem .4rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .35);font-size:.76rem">
                                        <option value="uygun">✓ Uygun</option>
                                        <option value="uygun_degil">✗ Uygun Değil</option>
                                        <option value="muaf">— Muaf</option>
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    {{-- METOT BEYANI (METHOD STATEMENT) --}}
                    <div style="{{ $kutu }}">
                        <div style="font-weight:700;font-size:.88rem;margin-bottom:.6rem;color:#0f294a">Kaldırma Operasyonu Metot Beyanı (Method Statement)</div>
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.6rem">
                            <div>
                                <label style="{{ $etiket }}">Atanmış Kişi (Appointed Person)</label>
                                <input type="text" list="kld-calisanlar" wire:model.live="ekVeriler.metot_beyani.atanmis_kisi_ad" placeholder="Boşsa Kaldırma Sorumlusu kullanılır" style="{{ $girdi }}">
                            </div>
                            <div>
                                <label style="{{ $etiket }}">İletişim Yöntemi</label>
                                <select wire:model.live="ekVeriler.metot_beyani.iletisim_yontemi" style="{{ $girdi }}">
                                    @foreach (\App\Models\KaldirmaPlani::ILETISIM_YONTEMLERI as $k => $ad)
                                        <option value="{{ $k }}">{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="{{ $etiket }}">Telsiz Kanalı / Sinyal Protokolü</label>
                                <input type="text" wire:model.live="ekVeriler.metot_beyani.telsiz_kanali" placeholder="Örn. Kanal 4 (Kaldırma Özel)" style="{{ $girdi }}">
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="{{ $etiket }}">1.0 Amaç</label>
                                <textarea rows="2" wire:model.live="ekVeriler.metot_beyani.amac" style="{{ $girdi }}"></textarea>
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="{{ $etiket }}">2.0 Kapsam</label>
                                <textarea rows="2" wire:model.live="ekVeriler.metot_beyani.kapsam" style="{{ $girdi }}"></textarea>
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="{{ $etiket }}">5.0 Adım Adım Uygulama Prosedürü (Deneme Kaldırma Dahil)</label>
                                <textarea rows="6" wire:model.live="ekVeriler.metot_beyani.uygulama_adimlari" style="{{ $girdi }}"></textarea>
                            </div>
                            <div style="grid-column:1/-1">
                                <label style="{{ $etiket }}">6.0 Acil Durum &amp; Kurtarma Prosedürü</label>
                                <textarea rows="3" wire:model.live="ekVeriler.metot_beyani.acil_durum_plani" style="{{ $girdi }}"></textarea>
                            </div>
                        </div>
                    </div>

                    {{-- EK F04 & F05: PERSONEL SEPETİ (MAN BASKET / WORKBOX) --}}
                    <div style="{{ $kutu }};border-color:{{ ! empty($ekVeriler['personel_sepeti']['aktif']) ? '#dc2626' : 'rgb(107 114 128 / .25)' }}">
                        <label style="display:flex;align-items:center;gap:.55rem;cursor:pointer;font-weight:700;font-size:.86rem;color:{{ ! empty($ekVeriler['personel_sepeti']['aktif']) ? '#b91c1c' : '#0f294a' }}">
                            <input type="checkbox" wire:model.live="ekVeriler.personel_sepeti.aktif">
                            <span>EK F04 &amp; F05 — Personel Sepeti (Man Basket / Workbox) Kullanılacak (Maks. %50 Kapasite · ≤ 7 m/s Rüzgar)</span>
                        </label>

                        @if (! empty($ekVeriler['personel_sepeti']['aktif']))
                            <div style="margin-top:.6rem;padding:.5rem .65rem;border-radius:.45rem;background:#fef2f2;border:1px solid #fca5a5;font-size:.76rem;color:#991b1b">
                                <strong>Makineye Göre Otomatik Emniyet Kuralı:</strong>
                                @if ($hesap['personel_makinesi'])
                                    Seçili makine (<strong>{{ \App\Models\KaldirmaPlani::VINC_TIPLERI[$vincTipi] ?? $vincTipi }}</strong>) EN 280 personel yükseltici platformdur; nominal sepet kapasitesi (%100) ve <strong>12,5 m/s</strong> rüzgar sınırı uygulanır.
                                @else
                                    Vinç kancasına asılı personel sepetinde doluluk oranı <strong>%50'yi aşarsa</strong> plan "Onaylandı" olarak kaydedilemez; rüzgar durdurma sınırı <strong>7 m/s</strong> olur.
                                @endif
                            </div>
                            <div style="margin-top:.55rem;display:flex;gap:.35rem;flex-wrap:wrap;align-items:center">
                                <span style="font-size:.73rem;font-weight:600;color:rgb(71 85 105)">Makine &amp; Grafik Seç:</span>
                                <button type="button" wire:click="personelMakinesiSec('sepetli_vinc')" style="{{ $btn }};font-size:.73rem">Sepetli Vinç</button>
                                <button type="button" wire:click="personelMakinesiSec('eklemli_manlift')" style="{{ $btn }};font-size:.73rem">Eklemli Manlift</button>
                                <button type="button" wire:click="personelMakinesiSec('makasli_platform')" style="{{ $btn }};font-size:.73rem">Makaslı Platform</button>
                                <button type="button" wire:click="personelMakinesiSec('mobil')" style="{{ $btn }};font-size:.73rem">Mobil Vinç + Asılı Sepet</button>
                            </div>
                            <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:.6rem;margin-top:.65rem">
                                <div>
                                    <label style="{{ $etiket }}">Sepet Seri / Sertifika No</label>
                                    <input type="text" wire:model.live="ekVeriler.personel_sepeti.sepet_seri_no" placeholder="Örn. MB-2026-01" style="{{ $girdi }}">
                                </div>
                                <div>
                                    <label style="{{ $etiket }}">Sepet Darası (kg)</label>
                                    <input type="number" step="10" min="0" wire:model.live="ekVeriler.personel_sepeti.sepet_agirligi_kg" style="{{ $girdi }}">
                                </div>
                                <div>
                                    <label style="{{ $etiket }}">Sepetteki Kişi Sayısı</label>
                                    <input type="number" min="1" max="6" wire:model.live="ekVeriler.personel_sepeti.kisi_sayisi" style="{{ $girdi }}">
                                </div>
                                <div style="grid-column:1/-1">
                                    <label style="{{ $etiket }}">Acil Kurtarma Planı (F04)</label>
                                    <textarea rows="2" wire:model.live="ekVeriler.personel_sepeti.kurtarma_plani" style="{{ $girdi }}"></textarea>
                                </div>
                            </div>
                            <div style="margin-top:.65rem;display:flex;flex-direction:column;gap:.35rem">
                                <div style="font-size:.76rem;font-weight:700;color:#0f294a">F05 — Personel Sepeti Ön Kontrol Listesi</div>
                                @foreach (\App\Models\KaldirmaPlani::SEPET_KONTROL_MADDELERI as $k => $metin)
                                    @php
                                        $kilitliEngel = ($k === 'kapasite_elli' && ! empty($hesap['sepet_kapasite_engel']))
                                            || ($k === 'ruzgar_yedi' && ! empty($hesap['sepet_ruzgar_engel']));
                                    @endphp
                                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.3rem .5rem;border-radius:.4rem;background:{{ $kilitliEngel ? '#fee2e2' : 'rgb(107 114 128 / .05)' }};border:{{ $kilitliEngel ? '1px solid #f87171' : '0' }}">
                                        <span style="font-size:.77rem;color:{{ $kilitliEngel ? '#991b1b' : 'inherit' }};font-weight:{{ $kilitliEngel ? '700' : '400' }}">{{ $metin }}</span>
                                        @if ($kilitliEngel)
                                            <span style="font-size:.72rem;font-weight:800;color:#b91c1c;white-space:nowrap">✗ Uygun Değil / ENGEL (Kilitli)</span>
                                        @else
                                            <select wire:model.live="ekVeriler.personel_sepeti.kontroller.{{ $k }}" style="width:128px;padding:.24rem .4rem;border-radius:.38rem;border:1px solid rgb(107 114 128 / .35);font-size:.75rem">
                                                <option value="uygun">✓ Uygun</option>
                                                <option value="uygun_degil">✗ Uygun Değil</option>
                                            </select>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Alt Kayıt & Çıktı Çubuğu --}}
                <div style="display:flex;gap:.5rem;align-items:center;flex-wrap:wrap">
                    <button type="button" wire:click="kaydet" style="padding:.52rem 1.05rem;border-radius:.5rem;background:#0f294a;color:#fff;font-weight:600;font-size:.82rem;border:0;cursor:pointer">
                        {{ $seciliId ? 'Planı Güncelle' : 'Kaldırma Planını Kaydet' }}
                    </button>
                    @if ($seciliId)
                        <button type="button" wire:click="pdfIndir" style="{{ $btn }}">Saha Formu (1s PDF)</button>
                        <button type="button" wire:click="tamPaketPdfIndir" style="{{ $btn }};border-color:#0f294a;color:#0f294a;font-weight:600">Tam Paket PDF (MS+F01–F06)</button>
                        <button type="button" wire:click="wordIndir" style="{{ $btn }};border-color:#15803d;color:#15803d;font-weight:600">Word (.docx)</button>
                    @endif
                </div>
            </div>

            {{-- SAĞ: CANLI HESAP, 2B SVG ŞEMA VE KAYITLI PLANLAR --}}
            <div style="display:flex;flex-direction:column;gap:.85rem;position:sticky;top:1rem">
                {{-- Canlı Doluluk Özeti --}}
                <div style="{{ $kutu }};border-color:{{ $riskRenk }};background:{{ $riskBg }}">
                    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem">
                        <div>
                            <div style="font-size:.74rem;font-weight:700;color:{{ $riskRenk }}">
                                VİNÇ DOLULUK ORANI (SINIR: ≤ %{{ (int) $hesap['maks_izinli_doluluk'] }})
                            </div>
                            <div style="font-size:1.55rem;font-weight:800;color:{{ $riskRenk }};line-height:1.15">
                                {{ $hesap['doluluk_orani'] >= 999 ? '> %100' : '%'.number_format($hesap['doluluk_orani'], 1, ',', '.') }}
                            </div>
                        </div>
                        <div style="text-align:right;font-size:.77rem;color:#1e293b">
                            <div>Brüt Yük: <strong>{{ number_format($hesap['toplam_yuk_kg'], 0, ',', '.') }} kg</strong></div>
                            <div>Kapasite: <strong>{{ number_format($hesap['vinc_kapasitesi_kg'], 0, ',', '.') }} kg</strong></div>
                            <div>Etkin R: <strong>{{ number_format($hesap['etkin_yaricap_m'], 1, ',', '.') }} m</strong> · Sınıf: <strong>{{ $hesap['kaldirma_sinifi'] === 'kritik' ? 'KRİTİK' : 'Standart' }}</strong></div>
                        </div>
                    </div>
                    <div style="margin-top:.45rem;font-size:.78rem;font-weight:700;color:{{ $riskRenk }}">
                        {{ $hesap['risk_etiketi'] }}
                    </div>
                    @if (! empty($hesap['kritik_nedenler']))
                        <div style="margin-top:.35rem;font-size:.72rem;color:#92400e">
                            <strong>Kritik Gerekçe:</strong> {{ implode(' · ', $hesap['kritik_nedenler']) }}
                        </div>
                    @endif

                    @if (! empty($hesap['uyarilar']))
                        <div style="margin-top:.55rem;display:flex;flex-direction:column;gap:.3rem">
                            @foreach ($hesap['uyarilar'] as $u)
                                <div style="padding:.35rem .5rem;border-radius:.4rem;font-size:.74rem;background:{{ $u['seviye'] === 'kirmizi' ? '#fee2e2' : '#fef3c7' }};color:{{ $u['seviye'] === 'kirmizi' ? '#991b1b' : '#92400e' }};border:1px solid {{ $u['seviye'] === 'kirmizi' ? '#f87171' : '#fbbf24' }}">
                                    <strong>{{ $u['seviye'] === 'kirmizi' ? 'ENGEL / UYARI:' : 'DİKKAT:' }}</strong> {{ $u['mesaj'] }}
                                </div>
                            @endforeach
                        </div>
                    @endif
                    @if (! empty($hesap['eksik_alanlar']))
                        <div style="margin-top:.45rem;padding:.35rem .5rem;border-radius:.4rem;font-size:.72rem;background:#fff7ed;color:#9a3412;border:1px solid #fdba74">
                            <strong>Onay Öncesi Eksik F01–F03 Alanları:</strong> {{ implode(', ', $hesap['eksik_alanlar']) }}
                        </div>
                    @endif
                </div>

                {{-- Canlı 2B SVG Yan Kesit Şeması --}}
                <div style="{{ $kutu }}">
                    <div style="font-weight:700;font-size:.84rem;margin-bottom:.45rem;color:#0f294a">Canlı 2B Yan Kesit Şeması</div>
                    <div style="width:100%;overflow:hidden;border-radius:.5rem">
                        {!! $this->semaSvg !!}
                    </div>
                </div>

                {{-- Canlı Kaldırma Grafiği / Yük Diyagramı --}}
                <div style="{{ $kutu }}">
                    <div style="font-weight:700;font-size:.84rem;margin-bottom:.45rem;color:#0f294a">Canlı Kaldırma Grafiği (Yük Diyagramı)</div>
                    <div style="width:100%;overflow:hidden;border-radius:.5rem">
                        {!! $this->grafikSvg !!}
                    </div>
                </div>

                {{-- Kayıtlı Kaldırma Planları --}}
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
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;padding:.45rem .55rem;border-radius:.45rem;margin-bottom:.35rem;border:1px solid {{ $seciliId === $p->id ? '#0f294a' : 'rgb(107 114 128 / .2)' }};background:{{ $seciliId === $p->id ? 'rgb(15 41 74 / .06)' : 'transparent' }}">
                            <div style="min-width:0;cursor:pointer" wire:click="planYukle({{ $p->id }})">
                                <div style="font-weight:600;font-size:.8rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">{{ $p->plan_adi }}</div>
                                <div style="font-size:.71rem;color:rgb(100 116 139)">
                                    {{ $p->belgeNo() }} · {{ $p->plan_tarihi?->format('d.m.Y') }} ·
                                    <strong style="color:{{ $pRenk }}">%{{ number_format((float) $p->doluluk_orani, 1, ',', '.') }}</strong> ·
                                    {{ \App\Models\KaldirmaPlani::DURUMLAR[$p->durum] ?? $p->durum }}
                                    @if (! empty($p->ek_veriler['personel_sepeti']['aktif'])) · <strong style="color:#b91c1c">SEPET</strong>@endif
                                </div>
                            </div>
                            <div style="display:flex;gap:.22rem;flex-shrink:0;flex-wrap:wrap">
                                <button type="button" wire:click="pdfIndir({{ $p->id }})" title="1 Sayfa Saha PDF" style="{{ $btn }}">1s PDF</button>
                                <button type="button" wire:click="tamPaketPdfIndir({{ $p->id }})" title="Tam Paket PDF (MS+F01–F06)" style="{{ $btn }}">Paket PDF</button>
                                <button type="button" wire:click="wordIndir({{ $p->id }})" title="Düzenlenebilir Word (.docx)" style="{{ $btn }}">Word</button>
                                <button type="button" wire:click="planCogalt({{ $p->id }})" title="Kopyala" style="{{ $btn }}">Kopyala</button>
                                <button type="button" wire:click="planSil({{ $p->id }})" wire:confirm="Bu kaldırma planı silinsin mi?" style="{{ $btn }};color:#b91c1c">Sil</button>
                            </div>
                        </div>
                    @empty
                        <div style="font-size:.78rem;color:rgb(100 116 139);padding:.5rem 0">Bu firma için henüz kaldırma planı kaydedilmemiş.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @else
        <div style="{{ $kutu }};text-align:center;color:rgb(100 116 139);padding:2rem">
            Kaldırma planı hazırlamak için yukarıdan bir işyeri / firma seçin.
        </div>
    @endif
</x-filament-panels::page>
