<x-filament-panels::page>
    @php
        $ozet = $this->ozet;
        $ortamSonucStil = [
            'uygun' => ['etiket' => 'Uygun', 'bg' => '#DCFCE7', 'renk' => '#166534'],
            'sinir' => ['etiket' => 'Sınırda', 'bg' => '#FEF3C7', 'renk' => '#92400E'],
            'asim' => ['etiket' => 'Sınır Aşımı', 'bg' => '#FEE2E2', 'renk' => '#991B1B'],
            'bekliyor' => ['etiket' => 'Bekliyor', 'bg' => '#F1F5F9', 'renk' => '#475569'],
        ];
        $vizeStil = [
            'gecerli' => ['bg' => '#DCFCE7', 'renk' => '#166534'],
            'yaklasan' => ['bg' => '#FEF3C7', 'renk' => '#92400E'],
            'dolmus' => ['bg' => '#FEE2E2', 'renk' => '#991B1B'],
            'uygun_degil' => ['bg' => '#FEE2E2', 'renk' => '#991B1B'],
            'bekliyor' => ['bg' => '#F1F5F9', 'renk' => '#475569'],
            'muaf' => ['bg' => '#F1F5F9', 'renk' => '#64748B'],
        ];
    @endphp

    <div style="margin-bottom:.75rem;padding:.7rem 1rem;border-radius:.65rem;background:#EFF6FF;border:1px solid #BFDBFE;color:#1E3A8A;font-size:.82rem">
        <strong>{{ $this->firma->unvan }}</strong> — Bu ekran salt okunurdur. İş ekipmanlarınızın periyodik kontrol vizelerini, ortam ölçümlerini (akredite laboratuvar PDF'leri dahil) ve kimyasal Güvenlik Bilgi Formlarını (MSDS / GBF) buradan izleyip indirebilirsiniz.
    </div>

    {{-- ÖZET KARTLARI --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.75rem;margin-bottom:.85rem">
        <div style="background:#FFFFFF;border:1px solid #E2E8F0;border-top:3px solid {{ $ozet['ekipman_kritik'] > 0 ? '#DC2626' : '#2563EB' }};border-radius:.75rem;padding:.75rem .95rem">
            <div style="font-size:.7rem;font-weight:700;color:#64748B;text-transform:uppercase">İş Ekipmanları</div>
            <div style="font-size:1.45rem;font-weight:800;color:#0F172A;margin-top:.15rem">{{ $ozet['ekipman_toplam'] }}</div>
            <div style="font-size:.74rem;color:#475569;margin-top:.15rem">
                @if ($ozet['ekipman_kritik'] > 0)
                    <strong style="color:#DC2626">{{ $ozet['ekipman_kritik'] }} süresi dolan / uygunsuz</strong>
                @else
                    <span style="color:#15803D;font-weight:600">Kritik vize sorunu yok</span>
                @endif
                @if ($ozet['ekipman_yaklasan'] > 0)
                    · {{ $ozet['ekipman_yaklasan'] }} yaklaşan
                @endif
            </div>
        </div>

        <div style="background:#FFFFFF;border:1px solid #E2E8F0;border-top:3px solid {{ $ozet['ortam_asim'] > 0 ? '#DC2626' : '#0EA5E9' }};border-radius:.75rem;padding:.75rem .95rem">
            <div style="font-size:.7rem;font-weight:700;color:#64748B;text-transform:uppercase">Ortam Ölçümleri</div>
            <div style="font-size:1.45rem;font-weight:800;color:#0F172A;margin-top:.15rem">{{ $ozet['ortam_toplam'] }}</div>
            <div style="font-size:.74rem;color:#475569;margin-top:.15rem">
                @if ($ozet['ortam_asim'] > 0)
                    <strong style="color:#DC2626">{{ $ozet['ortam_asim'] }} sınır aşımı</strong> ·
                @endif
                {{ $ozet['ortam_lab_pdf'] }} laboratuvar PDF raporu
            </div>
        </div>

        <div style="background:#FFFFFF;border:1px solid #E2E8F0;border-top:3px solid #10B981;border-radius:.75rem;padding:.75rem .95rem">
            <div style="font-size:.7rem;font-weight:700;color:#64748B;text-transform:uppercase">Kimyasallar & MSDS (GBF)</div>
            <div style="font-size:1.45rem;font-weight:800;color:#0F172A;margin-top:.15rem">{{ $ozet['kimyasal_toplam'] }}</div>
            <div style="font-size:.74rem;color:#475569;margin-top:.15rem">
                <strong style="color:#047857">{{ $ozet['sds_yuklu'] }}</strong> / {{ $ozet['kimyasal_toplam'] }} üründe GBF (SDS) yüklü
            </div>
        </div>
    </div>

    {{-- 1. EKİPMAN PERİYODİK KONTROLLERİ --}}
    <x-filament::section icon="heroicon-o-wrench-screwdriver" icon-color="primary">
        <x-slot name="heading">1. İş Ekipmanları & Periyodik Kontrol Vizeleri ({{ $this->ekipmanlar->count() }})</x-slot>

        @if ($this->ekipmanlar->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz kayıtlı iş ekipmanı bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Ekipman / Kategori</th>
                            <th style="padding:.5rem">Konum / Seri No</th>
                            <th style="padding:.5rem">Son Muayene</th>
                            <th style="padding:.5rem">Sonraki Vize</th>
                            <th style="padding:.5rem">Durum</th>
                            <th style="padding:.5rem;text-align:right">Belge</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->ekipmanlar as $e)
                            @php
                                $durum = $e->vizeDurumu();
                                $st = $vizeStil[$durum] ?? $vizeStil['bekliyor'];
                                $kalan = $e->kalanGun();
                            @endphp
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem">
                                    <div style="font-weight:600;color:#0F172A">{{ $e->ekipman_adi }}</div>
                                    <div style="font-size:.74rem;color:#64748B">{{ $e->kategoriAdi() }}</div>
                                </td>
                                <td style="padding:.55rem .5rem;color:#334155">
                                    {{ $e->konum ?: '—' }}
                                    @if (filled($e->seri_no))
                                        <div style="font-size:.73rem;color:#64748B">Seri: {{ $e->seri_no }}</div>
                                    @endif
                                </td>
                                <td style="padding:.55rem .5rem">{{ $e->son_muayene_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                <td style="padding:.55rem .5rem">
                                    {{ $e->sonraki_vize_tarihi?->format('d.m.Y') ?? '—' }}
                                    @if ($kalan !== null)
                                        <div style="font-size:.72rem;font-weight:600;color:{{ $kalan < 0 ? '#DC2626' : ($kalan <= 30 ? '#B45309' : '#64748B') }}">
                                            {{ $kalan < 0 ? abs($kalan).' gün geçti' : $kalan.' gün kaldı' }}
                                        </div>
                                    @endif
                                </td>
                                <td style="padding:.55rem .5rem">
                                    <span style="display:inline-block;padding:.15rem .5rem;border-radius:9999px;font-size:.73rem;font-weight:700;background:{{ $st['bg'] }};color:{{ $st['renk'] }}">
                                        {{ $e->vizeDurumEtiketi() }}
                                    </span>
                                </td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    <x-filament::button size="xs" color="gray" icon="heroicon-o-document-arrow-down" wire:click="ekipmanPasaportIndir({{ $e->id }})">
                                        Pasaport PDF
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- 2. ORTAM ÖLÇÜMLERİ --}}
    <x-filament::section icon="heroicon-o-beaker" icon-color="info">
        <x-slot name="heading">2. Ortam Ölçümleri / İş Hijyeni ({{ count($this->ortamSatirlari) }})</x-slot>
        <x-slot name="afterHeader">
            @if (! empty($this->ortamSatirlari))
                <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="ortamOlcumPdfIndir">
                    Ölçüm Çizelgesi PDF İndir
                </x-filament::button>
            @endif
        </x-slot>

        @if (empty($this->ortamSatirlari))
            <div style="font-size:.84rem;color:#64748B">Henüz kayıtlı ortam ölçümü bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Parametre / Bölge</th>
                            <th style="padding:.5rem">Ölçüm Tarihi</th>
                            <th style="padding:.5rem">Sonraki Ölçüm</th>
                            <th style="padding:.5rem">Ölçülen / Sınır</th>
                            <th style="padding:.5rem">Sonuç</th>
                            <th style="padding:.5rem;text-align:right">Lab Raporu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->ortamSatirlari as $i => $s)
                            @php
                                $sonuc = (string) ($s['sonuc'] ?? 'bekliyor');
                                $st = $ortamSonucStil[$sonuc] ?? $ortamSonucStil['bekliyor'];
                            @endphp
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem">
                                    <div style="font-weight:600;color:#0F172A">{{ $s['parametre'] ?? '—' }}</div>
                                    <div style="font-size:.74rem;color:#64748B">{{ $s['bolge'] ?: ($s['laboratuvar'] ?: 'Genel Alan') }}</div>
                                </td>
                                <td style="padding:.55rem .5rem">
                                    {{ ! empty($s['olcum_tarihi']) ? \Illuminate\Support\Carbon::parse($s['olcum_tarihi'])->format('d.m.Y') : '—' }}
                                </td>
                                <td style="padding:.55rem .5rem">
                                    {{ ! empty($s['sonraki_olcum_tarihi']) ? \Illuminate\Support\Carbon::parse($s['sonraki_olcum_tarihi'])->format('d.m.Y') : '—' }}
                                </td>
                                <td style="padding:.55rem .5rem">
                                    {{ filled($s['olculen_deger'] ?? null) ? $s['olculen_deger'] : '—' }}
                                    @if (filled($s['sinir_deger'] ?? null))
                                        <span style="color:#64748B">/ {{ $s['sinir_deger'] }}</span>
                                    @endif
                                    @if (filled($s['birim'] ?? null))
                                        <span style="color:#64748B">{{ $s['birim'] }}</span>
                                    @endif
                                </td>
                                <td style="padding:.55rem .5rem">
                                    <span style="display:inline-block;padding:.15rem .5rem;border-radius:9999px;font-size:.73rem;font-weight:700;background:{{ $st['bg'] }};color:{{ $st['renk'] }}">
                                        {{ $st['etiket'] }}
                                    </span>
                                </td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    @if (filled($s['rapor_dosyasi'] ?? null))
                                        <x-filament::button size="xs" color="info" icon="heroicon-o-document-arrow-down" wire:click="ortamLabRaporuIndir({{ $i }})">
                                            Lab PDF
                                        </x-filament::button>
                                    @else
                                        <span style="font-size:.75rem;color:#94A3B8">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- 3. KİMYASALLAR & MSDS / GBF --}}
    <x-filament::section icon="heroicon-o-document-text" icon-color="success">
        <x-slot name="heading">3. Kimyasal Envanteri & MSDS / GBF Belgeleri ({{ $this->kimyasallar->count() }})</x-slot>
        <x-slot name="afterHeader">
            @if ($this->kimyasallar->isNotEmpty())
                <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="kimyasalEnvanterPdfIndir">
                    Kimyasal Envanteri PDF İndir
                </x-filament::button>
            @endif
        </x-slot>

        @if ($this->kimyasallar->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz kayıtlı kimyasal ürün bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Ürün Adı / Tedarikçi</th>
                            <th style="padding:.5rem">Kullanım Alanı</th>
                            <th style="padding:.5rem">GBF (SDS) Tarihi</th>
                            <th style="padding:.5rem">Gözden Geçirme</th>
                            <th style="padding:.5rem;text-align:right">MSDS / GBF</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->kimyasallar as $k)
                            @php $gg = $k->gozdenGecirmeDurumu(); @endphp
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem">
                                    <div style="font-weight:600;color:#0F172A">{{ $k->urun_adi }}</div>
                                    <div style="font-size:.74rem;color:#64748B">
                                        {{ $k->tedarikci ?: '—' }}@if (filled($k->cas_no)) · CAS: {{ $k->cas_no }}@endif
                                    </div>
                                </td>
                                <td style="padding:.55rem .5rem;color:#334155">{{ $k->kullanim_alani ?: '—' }}</td>
                                <td style="padding:.55rem .5rem">{{ $k->sds_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                <td style="padding:.55rem .5rem">
                                    <span style="color:{{ $gg === 'gecikmis' ? '#DC2626' : ($gg === 'yaklasan' ? '#B45309' : '#334155') }};font-weight:{{ $gg === 'gecikmis' ? '700' : '400' }}">
                                        {{ $k->sonraki_gozden_gecirme?->format('d.m.Y') ?? '—' }}
                                    </span>
                                </td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    @if ($k->sdsVarMi())
                                        <x-filament::button size="xs" color="success" icon="heroicon-o-arrow-down-tray" wire:click="sdsIndir({{ $k->id }})">
                                            GBF (SDS) İndir
                                        </x-filament::button>
                                    @else
                                        <span style="font-size:.74rem;color:#94A3B8">SDS yüklenmedi</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
