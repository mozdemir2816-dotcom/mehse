@php
    $an = $this->ekipTatbikatAnaliz;
    $ekipler = $an['ekipler']['satirlar'] ?? [];
    $egitimler = (array) ($this->veri['egitim_kayitlari'] ?? []);
    $tatbikatlar = (array) ($this->veri['tatbikat_kayitlari'] ?? []);
    $doflar = $an['dof']['satirlar'] ?? [];
    $ekipTurleri = \App\Support\HapEkipVeTatbikatServisi::EKIP_TURLERI;
    $egitimTurleri = \App\Support\HapEkipVeTatbikatServisi::EGITIM_TURLERI;
    $tatbikatTurleri = \App\Support\HapEkipVeTatbikatServisi::TATBIKAT_TURLERI;
    $qEkip = mb_strtolower(trim($this->ekipArama));
    $md16Renk = match ($an['tatbikat']['md16_durum']) { 'ok' => '#16a34a', 'warn' => '#d97706', default => '#dc2626' };
@endphp

{{-- ÖZET & DIŞA AKTARIM PANELİ --}}
<x-filament::section icon="heroicon-o-fire" icon-color="danger">
    <x-slot name="heading">Bina Acil Durum Ekipleri, Eğitim (Form-45), Tatbikat (Form-46) &amp; DÖF Takibi</x-slot>
    <x-slot name="description">6331 Sayılı İSG Kanunu / BYKHY bina acil durum ekipleri sertifika geçerlilik takibi, Yönetmelik Md. 16 farklı senaryolu tatbikat uyumu ve tatbikat sonrası iyileştirme (DÖF) merkezi.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="ekipTatbikatPdfIndir('tumu')">
                Tam Paket (PDF)
            </x-filament::button>
            <x-filament::button size="sm" color="success" icon="heroicon-o-table-cells" wire:click="ekipTatbikatExcelIndir">
                4 Sekmeli Excel
            </x-filament::button>
            <x-filament::button size="sm" color="info" icon="heroicon-o-check" wire:click="kaydet">
                Kaydet
            </x-filament::button>
        </div>
    </x-slot>

    <div class="hap-grid-4" style="margin-bottom:.85rem">
        <div class="hap-stat">
            <div class="hap-stat-l">Bina Acil Durum Ekipleri</div>
            <div class="hap-stat-v">{{ $an['ekipler']['toplam'] }} Görevli</div>
            <div style="font-size:.72rem;color:{{ $an['ekipler']['suresi_dolan'] > 0 ? '#dc2626' : '#15803d' }}">
                {{ $an['ekipler']['suresi_dolan'] }} süresi dolan · {{ $an['ekipler']['yaklasan'] }} (≤90 gün)
            </div>
        </div>
        <div class="hap-stat">
            <div class="hap-stat-l">Form-45 Eğitimler</div>
            <div class="hap-stat-v">{{ number_format($an['egitim']['toplam_katilimci'], 0, ',', '.') }} Kişi</div>
            <div style="font-size:.72rem;color:rgb(100 116 139)">{{ $an['egitim']['toplam_kayit'] }} kayıtlı eğitim</div>
        </div>
        <div class="hap-stat">
            <div class="hap-stat-l">Form-46 Md. 16 Uyum ({{ $an['tatbikat']['plan_yili'] }})</div>
            <div class="hap-stat-v" style="color:{{ $md16Renk }}">
                {{ $an['tatbikat']['farkli_senaryo'] ? '✓ Farklı Senaryo' : '! Senaryo Kontrol' }}
            </div>
            <div style="font-size:.72rem;color:rgb(100 116 139)">
                Masa Başı: {{ $an['tatbikat']['masabasi_var'] ? 'Var' : 'Yok' }} · Saha: {{ $an['tatbikat']['saha_var'] ? 'Var' : 'Yok' }}
            </div>
        </div>
        <div class="hap-stat">
            <div class="hap-stat-l">Tatbikat İyileştirme (DÖF)</div>
            <div class="hap-stat-v">%{{ $an['dof']['kapanma_yuzde'] }} Kapalı</div>
            <div style="font-size:.72rem;color:{{ $an['dof']['gecikmis'] > 0 ? '#dc2626' : 'rgb(100 116 139)' }}">
                {{ $an['dof']['acik'] }} açık ({{ $an['dof']['gecikmis'] }} gecikmiş) / {{ $an['dof']['toplam'] }}
            </div>
        </div>
    </div>

    <div style="padding:.65rem .85rem;border-radius:.6rem;background:rgb(37 99 235 / .06);border:1px solid rgb(37 99 235 / .2);font-size:.77rem">
        <strong>6331 Çok Tehlikeli Sınıf (NACE 86.10 Hastane) Yasal Referansı:</strong>
        Tek vardiya referansı (~{{ number_format($an['ekipler']['vardiya_ref'], 0, ',', '.') }} çalışan) için her 30 çalışana 1 Söndürme/Kurtarma/Koruma (<strong>≥{{ $an['ekipler']['hedef_ekip_30'] }}</strong> kişi/ekip), her 10 çalışana 1 İlk Yardım görevlisi (<strong>≥{{ $an['ekipler']['hedef_ilkyardim_10'] }}</strong> kişi, sertifika geçerliliği 3 yıl) önerilir.
        <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.4rem">
            @foreach ($an['ekipler']['tur_sayilari'] as $tAd => $tSay)
                <span class="hap-badge" style="background:rgb(15 23 42 / .08);color:inherit;padding:.15rem .5rem">{{ $tAd }}: <strong>{{ $tSay }}</strong></span>
            @endforeach
        </div>
    </div>
</x-filament::section>

{{-- 1. BİNA ACİL DURUM EKİPLERİ & SERTİFİKA GEÇERLİLİK TAKİBİ --}}
<x-filament::section icon="heroicon-o-users" icon-color="warning" collapsible>
    <x-slot name="heading">1. Bina Acil Durum Ekipleri, KBRN &amp; Kat Tahliye Sorumluları ({{ $an['ekipler']['toplam'] }} Görevli)</x-slot>
    <x-slot name="description">Sertifika bitiş tarihi geçenler kırmızı, 90 günden az kalanlar sarı vurgulanır. 6 ayda bir (Temmuz/Ocak) güncelleyin.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" outlined wire:click="ekipTatbikatPdfIndir('ekipler')">Ekip Listesi PDF</x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="acilEkipUyeEkle">Personel Ekle</x-filament::button>
        </div>
    </x-slot>

    <div class="hap-grid-2" style="margin-bottom:.75rem">
        <div>
            <label style="{{ $lb }}">Ekip Türü Filtresi</label>
            <select wire:model.live="ekipTurFiltre" style="{{ $kucukAlan }}">
                <option value="TUMU">Tüm Ekipler ({{ $an['ekipler']['toplam'] }})</option>
                @foreach ($ekipTurleri as $et)
                    <option value="{{ $et }}">{{ $et }} ({{ $an['ekipler']['tur_sayilari'][$et] ?? 0 }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label style="{{ $lb }}">Ara (Ad Soyad, Blok/Kat, Unvan)</label>
            <input type="search" wire:model.live.debounce.250ms="ekipArama" placeholder="Örn: KBRN, İlk Yardım, A Blok..." style="{{ $kucukAlan }}">
        </div>
    </div>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:160px">Ekip Türü</th>
                    <th style="width:130px">Blok / Kat</th>
                    <th>Ad Soyad</th>
                    <th>Unvan / Birim</th>
                    <th style="width:105px">Görev</th>
                    <th style="width:125px">Sertifika Bitiş</th>
                    <th style="width:130px">Durum</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($ekipler as $u)
                    @php
                        $i = (int) $u['index'];
                        $turUygun = $this->ekipTurFiltre === 'TUMU' || ($u['ekip_turu'] ?? '') === $this->ekipTurFiltre;
                        $araUygun = $qEkip === '' || str_contains(mb_strtolower(($u['ad_soyad'] ?? '').' '.($u['blok_kat'] ?? '').' '.($u['unvan_birim'] ?? '').' '.($u['ekip_turu'] ?? '')), $qEkip);
                        $st = $u['sertifika_durum'] ?? 'belirsiz';
                        $bg = $st === 'err' ? 'background:rgb(220 38 38 / .09)' : ($st === 'warn' ? 'background:rgb(217 119 6 / .09)' : '');
                        $pill = $st === 'ok' ? 'hap-pill-ok' : ($st === 'err' ? 'hap-pill-err' : 'hap-pill-warn');
                    @endphp
                    @if ($turUygun && $araUygun)
                        <tr wire:key="aek-{{ $i }}" style="{{ $bg }}">
                            <td>
                                <select wire:model="veri.acil_durum_ekipleri.{{ $i }}.ekip_turu" style="{{ $kucukAlan }}">
                                    @foreach ($ekipTurleri as $et)
                                        <option value="{{ $et }}">{{ $et }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td><input type="text" wire:model="veri.acil_durum_ekipleri.{{ $i }}.blok_kat" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.acil_durum_ekipleri.{{ $i }}.ad_soyad" style="{{ $kucukAlan }}"></td>
                            <td><input type="text" wire:model="veri.acil_durum_ekipleri.{{ $i }}.unvan_birim" style="{{ $kucukAlan }}"></td>
                            <td>
                                <select wire:model="veri.acil_durum_ekipleri.{{ $i }}.gorev" style="{{ $kucukAlan }}">
                                    <option value="Ekip Lideri">Ekip Lideri</option>
                                    <option value="Yedek Lider">Yedek Lider</option>
                                    <option value="Üye">Üye</option>
                                </select>
                            </td>
                            <td><input type="date" wire:model.live="veri.acil_durum_ekipleri.{{ $i }}.sertifika_bitis" style="{{ $kucukAlan }}"></td>
                            <td><span class="acil-pill {{ $pill }}">{{ $u['sertifika_etiket'] }}</span></td>
                            <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="acilEkipUyeSil({{ $i }})">Sil</x-filament::button></td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

{{-- 2. EK 1-C FORM-45 — YILLIK EĞİTİM KAYITLARI --}}
<x-filament::section icon="heroicon-o-academic-cap" icon-color="info" collapsible>
    <x-slot name="heading">2. EK 1-C Form-45 (HAP.FR.45) — Yıllık Eğitim Kayıtları (Toplam: {{ number_format($an['egitim']['toplam_katilimci'], 0, ',', '.') }} Katılımcı)</x-slot>
    <x-slot name="description">HAP Uygulayıcı (3 gün), Yönetici (1 gün), UZES Temel Afet Bilinci, Yangın, KBRN ve İlk Yardım eğitimlerinin kayıt ve resmi rapor ekranı.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" outlined wire:click="ekipTatbikatPdfIndir('form45')">Form-45 PDF</x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="egitimKayitEkle">Eğitim Ekle</x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:125px">Tarih</th>
                    <th>Eğitim Adı / Konusu</th>
                    <th style="width:185px">Eğitim Türü</th>
                    <th>Eğitmen / Kurum</th>
                    <th style="width:130px">Hedef Grup</th>
                    <th style="width:90px">Katılımcı</th>
                    <th style="width:120px">Belge / Durum</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($egitimler as $idx => $e)
                    <tr wire:key="egt-{{ $idx }}">
                        <td><input type="date" wire:model="veri.egitim_kayitlari.{{ $idx }}.tarih" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.egitim_kayitlari.{{ $idx }}.egitim_adi" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model="veri.egitim_kayitlari.{{ $idx }}.tur" style="{{ $kucukAlan }}">
                                @foreach ($egitimTurleri as $et)
                                    <option value="{{ $et }}">{{ $et }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="text" wire:model="veri.egitim_kayitlari.{{ $idx }}.egitmen_kurum" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.egitim_kayitlari.{{ $idx }}.hedef_grup" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model.live.debounce.250ms="veri.egitim_kayitlari.{{ $idx }}.katilimci_sayisi" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.egitim_kayitlari.{{ $idx }}.belge_durumu" style="{{ $kucukAlan }}"></td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="egitimKayitSil({{ $idx }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

{{-- 3. EK 1-C FORM-46 — YILLIK TATBİKAT KAYITLARI (MD. 16) --}}
<x-filament::section icon="heroicon-o-bolt" icon-color="primary" collapsible>
    <x-slot name="heading">3. EK 1-C Form-46 (HAP.FR.46) — Tatbikat Kayıtları &amp; Yönetmelik Md. 16 Denetimi</x-slot>
    <x-slot name="description">Yönetmelik Md. 16: Her yıl en az 1 Masa Başı + 1 Saha tatbikatı FARKLI senaryolarla yapılmalı, nöbet listesinden en az 5 gün önce duyurulmalı ve Ocak 1. haftada bildirilmelidir.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" outlined wire:click="ekipTatbikatPdfIndir('form46')">Form-46 PDF</x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="tatbikatKayitEkle">Tatbikat Ekle</x-filament::button>
        </div>
    </x-slot>

    @if (! empty($an['tatbikat']['duyuru_uyarilari']))
        <div style="margin-bottom:.75rem;padding:.6rem .8rem;border-radius:.55rem;background:rgb(220 38 38 / .09);border:1px solid rgb(220 38 38 / .3);font-size:.78rem;color:#b91c1c">
            <strong>Md. 16 Duyuru Süresi Uyarısı:</strong>
            @foreach ($an['tatbikat']['duyuru_uyarilari'] as $du)
                <div>• {{ $du }}</div>
            @endforeach
        </div>
    @endif

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:68px">Yıl</th>
                    <th style="width:122px">Tatbikat Tarihi</th>
                    <th style="width:165px">Tür</th>
                    <th>Senaryo</th>
                    <th style="width:122px" title="Md. 16: En az 5 gün önce">Duyuru Tarihi</th>
                    <th style="width:82px">Katılımcı</th>
                    <th style="width:115px">Durum</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tatbikatlar as $idx => $t)
                    <tr wire:key="ttb-{{ $idx }}">
                        <td><input type="text" wire:model.live.debounce.250ms="veri.tatbikat_kayitlari.{{ $idx }}.yil" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model.live="veri.tatbikat_kayitlari.{{ $idx }}.tarih" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model.live="veri.tatbikat_kayitlari.{{ $idx }}.tur" style="{{ $kucukAlan }}">
                                @foreach ($tatbikatTurleri as $tt)
                                    <option value="{{ $tt }}">{{ $tt }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="text" wire:model.live.debounce.250ms="veri.tatbikat_kayitlari.{{ $idx }}.senaryo" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model.live="veri.tatbikat_kayitlari.{{ $idx }}.duyuru_tarihi" style="{{ $kucukAlan }}"></td>
                        <td><input type="number" wire:model="veri.tatbikat_kayitlari.{{ $idx }}.katilimci_sayisi" style="{{ $kucukAlan }}"></td>
                        <td>
                            <select wire:model="veri.tatbikat_kayitlari.{{ $idx }}.durum" style="{{ $kucukAlan }}">
                                <option value="Planlandı">Planlandı</option>
                                <option value="İcra Edildi">İcra Edildi</option>
                                <option value="Raporlandı">Raporlandı ✓</option>
                            </select>
                        </td>
                        <td style="text-align:right;white-space:nowrap">
                            <x-filament::button size="xs" color="info" outlined wire:click="tatbikatSenaryosunuYukle('{{ addslashes((string) ($t['senaryo'] ?? '')) }}')">Formlar</x-filament::button>
                            <x-filament::button size="xs" color="danger" outlined wire:click="tatbikatKayitSil({{ $idx }})">Sil</x-filament::button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament::section>

{{-- 3B. TATBİKAT SENARYOSUNA GÖRE OTOMATİK FORM & SORUMLU DAĞITIM MATRİSİ --}}
@php
    $tMatris = $this->tatbikatFormMatrisi;
    $tSenaryolar = \App\Support\HapOyeTebligServisi::senaryolar();
    unset($tSenaryolar['tumu']);
@endphp

<x-filament::section icon="heroicon-o-clipboard-document-list" icon-color="warning">
    <x-slot name="heading">3B. Tatbikat Senaryosuna Göre Otomatik Form &amp; Sorumlu Dağıtım Matrisi ({{ $tMatris['toplam_form'] }} Resmi Form)</x-slot>
    <x-slot name="description">Yapılacak tatbikat türünü seçin (veya yukarıdaki listeden "Formlar"a basın): doldurulması gereken tüm EK 1-C formları ve hangi OYE yöneticisinin (Asil/Yedek) dolduracağı otomatik gruplanır — tek tıkla imzalı dağıtım PDF'i indirebilirsiniz.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="tatbikatFormMatrisiPdfIndir">
                Form Dağıtım Çizelgesi (PDF)
            </x-filament::button>
            <x-filament::button size="xs" color="success" icon="heroicon-o-archive-box-arrow-down" wire:click="topluTebligZipIndir('{{ $this->seciliTatbikatSenaryo }}')">
                Bu Senaryo 10 OYE Tebliğ (ZIP)
            </x-filament::button>
        </div>
    </x-slot>

    <div class="hap-grid-2" style="margin-bottom:.85rem;padding:.75rem;border-radius:.7rem;background:rgb(148 163 184 / .08)">
        <div>
            <label style="{{ $lb }}">Tatbikat Senaryosu Seçin</label>
            <select wire:model.live="seciliTatbikatSenaryo" style="{{ $alan }}">
                @foreach ($tSenaryolar as $sk => $sv)
                    <option value="{{ $sk }}">{{ $sv['ad'] }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label style="{{ $lb }}">Gruplama Görünümü</label>
            <div style="display:flex;gap:.45rem;margin-top:.1rem">
                <x-filament::button size="sm" :color="$this->tatbikatFormGorunum === 'kisiye' ? 'primary' : 'gray'" :outlined="$this->tatbikatFormGorunum !== 'kisiye'" wire:click="$set('tatbikatFormGorunum', 'kisiye')">
                    Kişiye / Göreve Göre (10 OYE)
                </x-filament::button>
                <x-filament::button size="sm" :color="$this->tatbikatFormGorunum === 'forma' ? 'primary' : 'gray'" :outlined="$this->tatbikatFormGorunum !== 'forma'" wire:click="$set('tatbikatFormGorunum', 'forma')">
                    Form Koduna Göre ({{ $tMatris['toplam_form'] }} Form)
                </x-filament::button>
            </div>
        </div>
    </div>

    <div style="padding:.65rem .85rem;border-radius:.6rem;background:rgb(37 99 235 / .06);border-left:4px solid #2563eb;margin-bottom:.9rem;font-size:.78rem">
        <div style="font-weight:800;color:#1d4ed8">{{ $tMatris['senaryo']['ad'] }} — {{ $tMatris['senaryo']['renk_kodu'] }}</div>
        <div style="margin-top:.2rem">{{ $tMatris['senaryo']['ozet'] }}</div>
        <div style="margin-top:.25rem;color:rgb(100 116 139)"><strong>İlgili SOP'lar:</strong> {{ implode(' · ', $tMatris['senaryo']['ozel_soplar'] ?? []) }}</div>
        @if (! empty($tMatris['hap_notlari']))
            <div style="margin-top:.35rem;font-weight:700">HAP planında yazanlar</div>
            <ul style="margin:.15rem 0 0;padding-left:1rem">
                @foreach ($tMatris['hap_notlari'] as $not)
                    <li>{{ $not }}</li>
                @endforeach
            </ul>
        @endif
    </div>

    @if ($this->tatbikatFormGorunum === 'kisiye')
        <div class="hap-grid-2">
            @foreach ($tMatris['kisiye_gore'] as $k)
                <div style="border:1px solid rgb(148 163 184 / .3);border-left:4px solid {{ $k['yelek_hex'] }};border-radius:.65rem;padding:.75rem" wire:key="tmk-{{ $k['oye_id'] }}">
                    <div style="display:flex;align-items:center;justify-content:space-between;gap:.4rem;flex-wrap:wrap;margin-bottom:.3rem">
                        <div>
                            <span class="hap-badge" style="background:{{ $k['yelek_hex'] }};color:#fff;padding:.12rem .45rem">{{ $k['oye_id'] }}</span>
                            <strong style="font-size:.86rem">{{ $k['gorev'] }}</strong>
                        </div>
                        <span class="acil-pill hap-pill-ok">{{ count($k['formlar']) }} Form</span>
                    </div>
                    <div style="font-size:.75rem;color:rgb(100 116 139);margin-bottom:.5rem">
                        <strong>Asil:</strong> {{ $k['asil_ad'] }} · <strong>Yedek:</strong> {{ $k['yedek_ad'] }}
                    </div>
                    <div style="display:flex;flex-direction:column;gap:.3rem">
                        @foreach ($k['formlar'] as $fl)
                            <div style="display:flex;align-items:center;justify-content:space-between;gap:.4rem;padding:.32rem .5rem;border-radius:.45rem;font-size:.75rem;background:{{ $fl['tip'] === 'senaryo' ? 'rgb(220 38 38 / .09)' : ($fl['tip'] === 'tatbikat' ? 'rgb(37 99 235 / .09)' : 'rgb(148 163 184 / .08)') }}">
                                <div>
                                    <button type="button"
                                        wire:click="ek1cFormPdfIndir('{{ $fl['kod'] }}', '{{ $k['oye_id'] }}', '{{ $this->seciliTatbikatSenaryo }}', '{{ addslashes((string) ($fl['ad'] ?? '')) }}')"
                                        style="font-weight:800;color:{{ $fl['tip'] === 'senaryo' ? '#dc2626' : '#2563eb' }};background:none;border:none;padding:0;cursor:pointer;text-decoration:underline">
                                        {{ $fl['kod'] }}
                                    </button>
                                    — {{ $fl['ad'] }}
                                    @if ($fl['tip'] === 'senaryo')
                                        <span class="hap-badge" style="background:#dc2626;color:#fff;font-size:.63rem;padding:.05rem .35rem">SENARYO ÖZEL</span>
                                    @elseif ($fl['tip'] === 'tatbikat')
                                        <span class="hap-badge" style="background:#2563eb;color:#fff;font-size:.63rem;padding:.05rem .35rem">TATBİKAT</span>
                                    @endif
                                </div>
                                <div style="display:flex;align-items:center;gap:.35rem;white-space:nowrap">
                                    <span style="font-size:.7rem;color:rgb(100 116 139)">{{ $fl['zaman'] }}</span>
                                    <button type="button"
                                        wire:click="ek1cFormPdfIndir('{{ $fl['kod'] }}', '{{ $k['oye_id'] }}', '{{ $this->seciliTatbikatSenaryo }}', '{{ addslashes((string) ($fl['ad'] ?? '')) }}')"
                                        style="padding:.12rem .42rem;border-radius:.35rem;border:1px solid #2563eb;background:transparent;color:#2563eb;font-size:.68rem;font-weight:700;cursor:pointer">
                                        PDF ↓
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @else
        <div style="overflow-x:auto">
            <table class="hap-table">
                <thead>
                    <tr>
                        <th style="width:95px">Form Kodu</th>
                        <th>Resmi Form Adı</th>
                        <th style="width:120px">Kapsam</th>
                        <th style="width:140px">Doldurma Zamanı</th>
                        <th>Dolduracak / Onaylayacak Sorumlular</th>
                        <th style="width:105px;text-align:right">İndir</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tMatris['forma_gore'] as $f)
                        @php $ilkOyeId = $f['sorumlular'][0]['oye_id'] ?? null; @endphp
                        <tr wire:key="tmf-{{ $f['kod'] }}" style="{{ $f['tip'] === 'senaryo' ? 'background:rgb(220 38 38 / .06)' : '' }}">
                            <td>
                                <button type="button"
                                    wire:click="ek1cFormPdfIndir('{{ $f['kod'] }}', '{{ $ilkOyeId }}', '{{ $this->seciliTatbikatSenaryo }}', '{{ addslashes((string) ($f['ad'] ?? '')) }}')"
                                    style="font-weight:800;color:{{ $f['tip'] === 'senaryo' ? '#dc2626' : '#2563eb' }};background:none;border:none;padding:0;cursor:pointer;text-decoration:underline">
                                    {{ $f['kod'] }}
                                </button>
                            </td>
                            <td style="font-weight:600">{{ $f['ad'] }}</td>
                            <td>
                                @if ($f['tip'] === 'senaryo')
                                    <span class="acil-pill hap-pill-err">Senaryo Özel</span>
                                @elseif ($f['tip'] === 'tatbikat')
                                    <span class="acil-pill hap-pill-warn">Tatbikat Rapor</span>
                                @else
                                    <span class="acil-pill hap-pill-ok">Temel AMP</span>
                                @endif
                            </td>
                            <td style="font-size:.76rem;color:rgb(100 116 139)">{{ $f['zaman'] }}</td>
                            <td>
                                @foreach ($f['sorumlular'] as $sr)
                                    <div style="font-size:.77rem;margin-bottom:.15rem">
                                        <span class="hap-badge" style="background:{{ $sr['yelek_hex'] }};color:#fff;padding:.05rem .35rem">{{ $sr['oye_id'] }}</span>
                                        <strong>{{ $sr['gorev'] }}:</strong> {{ $sr['asil_ad'] }}
                                        <span style="color:rgb(100 116 139)">({{ $sr['rol_notu'] }})</span>
                                    </div>
                                @endforeach
                            </td>
                            <td style="text-align:right">
                                <x-filament::button size="xs" color="primary" outlined icon="heroicon-o-arrow-down-tray"
                                    wire:click="ek1cFormPdfIndir('{{ $f['kod'] }}', '{{ $ilkOyeId }}', '{{ $this->seciliTatbikatSenaryo }}', '{{ addslashes((string) ($f['ad'] ?? '')) }}')">
                                    PDF
                                </x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-filament::section>

{{-- 4. TATBİKAT / OLAY SONRASI İYİLEŞTİRME (DÖF) TAKİBİ (YÖN. MD. 16/4) --}}
<x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="success" collapsible>
    <x-slot name="heading">4. Yönetmelik Md. 16(4) — Tatbikat &amp; Olay Sonrası İyileştirme / DÖF Takibi ({{ $an['dof']['acik'] }} Açık · %{{ $an['dof']['kapanma_yuzde'] }} Kapalı)</x-slot>
    <x-slot name="description">Tatbikatlarda ve denetimlerde tespit edilen aksaklıkları sorumlu birim ve termin tarihiyle izleyin; kapanışları tek tıkla kaydedin.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.35rem;flex-wrap:wrap">
            <x-filament::button size="xs" color="primary" outlined wire:click="ekipTatbikatPdfIndir('dof')">DÖF Raporu PDF</x-filament::button>
            <x-filament::button size="xs" color="info" icon="heroicon-o-plus" wire:click="tatbikatDofEkle">Yeni DÖF Ekle</x-filament::button>
        </div>
    </x-slot>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:76px">Kod</th>
                    <th style="width:155px">Kaynak Tatbikat</th>
                    <th>Tespit Edilen Aksaklık</th>
                    <th>Planlanan İyileştirme (DÖF)</th>
                    <th style="width:140px">Sorumlu Birim</th>
                    <th style="width:120px">Termin</th>
                    <th style="width:130px">Durum</th>
                    <th style="width:50px"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($doflar as $d)
                    @php
                        $i = (int) $d['index'];
                        $kapali = ($d['durum'] ?? '') === 'Kapatıldı';
                    @endphp
                    <tr wire:key="dof-{{ $i }}" style="{{ ! empty($d['gecikti']) ? 'background:rgb(220 38 38 / .09)' : ($kapali ? 'background:rgb(22 163 74 / .06)' : '') }}">
                        <td><input type="text" wire:model="veri.tatbikat_doflari.{{ $i }}.kod" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.tatbikat_doflari.{{ $i }}.kaynak_tatbikat" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.tatbikat_doflari.{{ $i }}.tespit_edilen_aksaklik" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.tatbikat_doflari.{{ $i }}.iyilestirme_faaliyeti" style="{{ $kucukAlan }}"></td>
                        <td><input type="text" wire:model="veri.tatbikat_doflari.{{ $i }}.sorumlu_birim" style="{{ $kucukAlan }}"></td>
                        <td><input type="date" wire:model.live="veri.tatbikat_doflari.{{ $i }}.termin" style="{{ $kucukAlan }}"></td>
                        <td>
                            <div style="display:flex;gap:.25rem;align-items:center">
                                <x-filament::button size="xs" color="{{ $kapali ? 'success' : (! empty($d['gecikti']) ? 'danger' : 'warning') }}" wire:click="tatbikatDofDurumDegistir({{ $i }})">
                                    {{ $kapali ? '✓ Kapandı' : (! empty($d['gecikti']) ? 'Gecikti !' : ($d['durum'] ?? 'Açık')) }}
                                </x-filament::button>
                            </div>
                        </td>
                        <td style="text-align:right"><x-filament::button size="xs" color="danger" outlined wire:click="tatbikatDofSil({{ $i }})">Sil</x-filament::button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div style="display:flex;justify-content:flex-end;margin-top:.85rem">
        <x-filament::button wire:click="kaydet" icon="heroicon-o-check">Ekipler, Eğitim, Tatbikat &amp; DÖF Kaydet</x-filament::button>
    </div>
</x-filament::section>
