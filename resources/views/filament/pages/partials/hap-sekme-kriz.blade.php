@php
    $olay = (array) ($this->veri['aktif_olay'] ?? []);
    $aktif = ! empty($olay['aktif']);
    $gunluk = (array) ($olay['karar_gunlugu'] ?? []);
@endphp

<x-filament::section icon="heroicon-o-bolt" icon-color="{{ $aktif ? 'danger' : 'warning' }}">
    <x-slot name="heading">
        Canlı OYM Kriz &amp; Tatbikat Komuta Merkezi
        @if ($aktif)
            <span class="acil-pill hap-pill-err" style="margin-left:.4rem">● AMP AKTİF</span>
        @else
            <span class="acil-pill hap-pill-ok" style="margin-left:.4rem">○ OLAĞAN MOD</span>
        @endif
    </x-slot>
    <x-slot name="description">Gerçek olay veya tatbikat anında AMP seviyesini ve renk kodunu aktive edin, dakika-dakika OYM karar günlüğü (Form-04) tutun ve resmi Form-03 / Form-04 / Form-06 / Form-32 PDF'lerini tek tıkla basın.</x-slot>
    <x-slot name="afterHeader">
        <div style="display:flex;gap:.4rem;flex-wrap:wrap">
            @if (! $aktif)
                <x-filament::button size="sm" color="danger" icon="heroicon-o-play" wire:click="olayAktiveEt">
                    AMP Aktive Et
                </x-filament::button>
            @else
                <x-filament::button size="sm" color="success" icon="heroicon-o-stop" wire:click="olaySonlandir"
                    wire:confirm="Aktif AMP/Tatbikat sonlandırılsın mı (Form-32)?">
                    AMP Sonlandır (Form-32)
                </x-filament::button>
            @endif
            <x-filament::button size="sm" color="gray" icon="heroicon-o-check" wire:click="kaydet">Kaydet</x-filament::button>
        </div>
    </x-slot>

    {{-- TEK TIKLA RESMİ KRİZ FORMLARI PDF ŞERİDİ --}}
    <div style="display:flex;flex-wrap:wrap;gap:.45rem;margin-bottom:1rem;padding:.7rem .85rem;border-radius:.65rem;background:rgb(148 163 184 / .08)">
        <span style="font-size:.78rem;font-weight:800;align-self:center;margin-right:.3rem">Resmi Kriz Formları (PDF):</span>
        <x-filament::button size="xs" color="danger" icon="heroicon-o-document-arrow-down" wire:click="krizFormPdfIndir('form03')">
            Form-03 (112/SAKOM Bildirim)
        </x-filament::button>
        <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="krizFormPdfIndir('form04')">
            Form-04 (OYM Karar Günlüğü)
        </x-filament::button>
        <x-filament::button size="xs" color="warning" icon="heroicon-o-document-arrow-down" wire:click="krizFormPdfIndir('form06')">
            Form-06 (Olay Eylem Planı — OEP)
        </x-filament::button>
        <x-filament::button size="xs" color="success" icon="heroicon-o-document-arrow-down" wire:click="krizFormPdfIndir('form32')">
            Form-32 (Sonlandırma Formu)
        </x-filament::button>
    </div>

    <div class="hap-grid-3" style="margin-bottom:1rem">
        <div>
            <label style="{{ $lb }}">Kayıt Türü</label>
            <select wire:model="veri.aktif_olay.tur" style="{{ $alan }}">
                <option value="Tatbikat">Tatbikat</option>
                <option value="Gerçek Olay">Gerçek Olay</option>
            </select>
        </div>
        <div style="grid-column:span 2">
            <label style="{{ $lb }}">Olay / Tatbikat Adı</label>
            <input type="text" wire:model="veri.aktif_olay.olay_adi" style="{{ $alan }}" placeholder="Örn: 2027 Bursa Deprem Saha Tatbikatı">
        </div>
        <div>
            <label style="{{ $lb }}">AMP Aktivasyon Seviyesi</label>
            <select wire:model="veri.aktif_olay.amp_seviyesi" style="{{ $alan }}">
                @foreach (\App\Support\HapKrizVeAltyapiServisi::AMP_SEVIYELERI as $sv)
                    <option value="{{ $sv }}">{{ $sv }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label style="{{ $lb }}">Acil Renk Kodu</label>
            <select wire:model="veri.aktif_olay.renk_kodu" style="{{ $alan }}">
                @foreach (\App\Support\HapKrizVeAltyapiServisi::RENK_KODLARI as $rk)
                    <option value="{{ $rk }}">{{ $rk }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label style="{{ $lb }}">Bilgi Veren / Sorumlu</label>
            <input type="text" wire:model="veri.aktif_olay.bilgi_veren" style="{{ $alan }}">
        </div>
        <div>
            <label style="{{ $lb }}">Başlangıç Tarih / Saat</label>
            <input type="text" wire:model="veri.aktif_olay.baslangic_zamani" style="{{ $alan }}" placeholder="20.12.2026 09:30">
        </div>
        <div>
            <label style="{{ $lb }}">Yaralı Sayısı (Form-03)</label>
            <input type="number" wire:model="veri.aktif_olay.yarali_sayisi" style="{{ $alan }}">
        </div>
        <div>
            <label style="{{ $lb }}">Ölü Sayısı (Form-03)</label>
            <input type="number" wire:model="veri.aktif_olay.olu_sayisi" style="{{ $alan }}">
        </div>
        <div style="grid-column:1 / -1">
            <label style="{{ $lb }}">Olay Özeti &amp; Yapılan İlk Müdahale (Form-03 / Form-06)</label>
            <textarea rows="2" wire:model="veri.aktif_olay.olay_ozeti" style="{{ $alan }}"></textarea>
        </div>
        <div style="grid-column:span 2">
            <label style="{{ $lb }}">Olay Eylem Planı (Form-06) — 0–2 Saat Hedefleri</label>
            <textarea rows="4" wire:model="veri.aktif_olay.hedefler_0_2" style="{{ $alan }}"></textarea>
        </div>
        <div>
            <label style="{{ $lb }}">2–6 Saat Hedefleri (Form-06)</label>
            <textarea rows="4" wire:model="veri.aktif_olay.hedefler_2_6" style="{{ $alan }}"></textarea>
        </div>
    </div>
</x-filament::section>

{{-- FORM-04: DAKİKA-DAKİKA OYM KARAR GÜNLÜĞÜ --}}
<x-filament::section icon="heroicon-o-clipboard-document-list" icon-color="primary">
    <x-slot name="heading">Form-04 — OYM Operasyon Kayıt &amp; Dakika-Dakika Karar Günlüğü ({{ count($gunluk) }} Kayıt)</x-slot>
    <x-slot name="description">Olay/tatbikat sırasında alınan her talimat, karar, sevk ve dış kurum bildirimini zaman damgasıyla kaydedin (hukuki ve faaliyet sonrası rapor kanıtı).</x-slot>

    <div class="hap-grid-4" style="margin-bottom:.85rem;padding:.75rem;border-radius:.65rem;background:rgb(148 163 184 / .08)">
        <div>
            <label style="{{ $lb }}">Pozisyon</label>
            <select wire:model="yeniKararPozisyon" style="{{ $kucukAlan }}">
                <option value="HAP Başkanı">HAP Başkanı</option>
                <option value="Operasyon Şefi">Operasyon Şefi</option>
                <option value="Planlama Şefi">Planlama Şefi</option>
                <option value="Lojistik Şefi">Lojistik Şefi</option>
                <option value="Finans Şefi">Finans Şefi</option>
                <option value="İSG Sorumlusu">İSG Sorumlusu</option>
                <option value="Halkla İlişkiler">Halkla İlişkiler</option>
                <option value="Kurumlar Arası Koord.">Kurumlar Arası Koord.</option>
                <option value="HAP Sekreteryası">HAP Sekreteryası</option>
            </select>
        </div>
        <div>
            <label style="{{ $lb }}">Birim / Alan</label>
            <input type="text" wire:model="yeniKararBirim" style="{{ $kucukAlan }}" placeholder="OYM / Acil / B03">
        </div>
        <div style="grid-column:span 2">
            <label style="{{ $lb }}">Karar / Talimat / Bildirim Metni</label>
            <div style="display:flex;gap:.4rem">
                <input type="text" wire:model="yeniKararMetin" wire:keydown.enter="kararEkle" style="{{ $kucukAlan }}" placeholder="Örn: B03 izolatör katı kontrol edildi, hasar yok; Afet Triyajı açıldı">
                <x-filament::button size="sm" color="primary" wire:click="kararEkle">Ekle</x-filament::button>
            </div>
        </div>
    </div>

    <div style="overflow-x:auto">
        <table class="hap-table">
            <thead>
                <tr>
                    <th style="width:140px">Saat</th>
                    <th style="width:190px">Pozisyon / Birim</th>
                    <th>Alınan Karar / Talimat / Bildirim</th>
                    <th style="width:55px"></th>
                </tr>
            </thead>
            <tbody>
                @forelse ($gunluk as $idx => $g)
                    <tr wire:key="krr-{{ $idx }}">
                        <td style="font-family:monospace;font-size:.75rem">{{ $g['saat'] ?? '' }}</td>
                        <td><strong>{{ $g['pozisyon'] ?? '' }}</strong><div style="font-size:.72rem;color:rgb(100 116 139)">{{ $g['birim'] ?? '' }}</div></td>
                        <td>{{ $g['karar'] ?? '' }}</td>
                        <td style="text-align:right">
                            <x-filament::button size="xs" color="danger" outlined wire:click="kararSil({{ $idx }})">Sil</x-filament::button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" style="text-align:center;color:rgb(100 116 139);padding:.9rem">Henüz OYM karar kaydı eklenmedi.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</x-filament::section>

@include('filament.pages.partials.hap-sekme-rehber')
