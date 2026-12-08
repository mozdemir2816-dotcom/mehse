<x-filament-panels::page>
    <div style="margin-bottom:.75rem;padding:.7rem 1rem;border-radius:.65rem;background:#EFF6FF;border:1px solid #BFDBFE;color:#1E3A8A;font-size:.82rem">
        <strong>{{ $this->firma->unvan }}</strong> — Bu ekran salt okunurdur. İSG uzmanınız tarafından hazırlanan zorunlu plan ve ekip belgelerini inceleyebilir ve PDF olarak indirebilirsiniz.
    </div>

    {{-- 1. RİSK DEĞERLENDİRMELERİ --}}
    <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="warning">
        <x-slot name="heading">Risk Değerlendirmeleri ({{ $this->riskDegerlendirmeleri->count() }})</x-slot>

        @if ($this->riskDegerlendirmeleri->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz kayıtlı risk değerlendirmesi bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Belge / Başlık</th>
                            <th style="padding:.5rem">Rapor Tarihi</th>
                            <th style="padding:.5rem">Geçerlilik Tarihi</th>
                            <th style="padding:.5rem;text-align:right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->riskDegerlendirmeleri as $rd)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem;font-weight:600">
                                    {{ $rd->belge_no ?: 'Risk Değerlendirmesi #'.$rd->id }}
                                    @if (filled($rd->proje_adi))
                                        <span style="font-weight:400;color:#475569"> — {{ $rd->proje_adi }}</span>
                                    @endif
                                </td>
                                <td style="padding:.55rem .5rem">{{ $rd->rapor_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                <td style="padding:.55rem .5rem">{{ $rd->gecerlilik_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="riskPdfIndir({{ $rd->id }})">
                                        PDF İndir
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- 2. ACİL DURUM EYLEM PLANI (ADEP) --}}
    <x-filament::section icon="heroicon-o-fire" icon-color="danger">
        <x-slot name="heading">ADEP — Acil Durum Eylem Planları ({{ $this->acilDurumPlanlari->count() }})</x-slot>

        @if ($this->acilDurumPlanlari->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz kayıtlı Acil Durum Eylem Planı (ADEP) bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Belge No</th>
                            <th style="padding:.5rem">Hazırlanma Tarihi</th>
                            <th style="padding:.5rem">Geçerlilik Tarihi</th>
                            <th style="padding:.5rem;text-align:right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->acilDurumPlanlari as $adep)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem;font-weight:600">{{ $adep->belge_no ?: 'ADEP #'.$adep->id }}</td>
                                <td style="padding:.55rem .5rem">{{ $adep->rapor_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                <td style="padding:.55rem .5rem">{{ $adep->gecerlilik_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="adepPdfIndir({{ $adep->id }})">
                                        PDF İndir
                                    </x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- 3. ACİL DURUM EKİPLERİ --}}
    <x-filament::section icon="heroicon-o-user-group" icon-color="info">
        <x-slot name="heading">Acil Durum Ekipleri ({{ $this->acilDurumEkipleri->count() }})</x-slot>
        <x-slot name="afterHeader">
            @if ($this->acilDurumEkipleri->isNotEmpty())
                <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="ekipPdfIndir">
                    Ekip Çizelgesi PDF İndir
                </x-filament::button>
            @endif
        </x-slot>

        @if ($this->acilDurumEkipleri->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz tanımlı acil durum ekibi bulunmamaktadır.</div>
        @else
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.75rem">
                @foreach ($this->acilDurumEkipleri as $ekip)
                    <div style="border:1px solid #E2E8F0;border-radius:.65rem;padding:.75rem;background:#FFFFFF">
                        <div style="font-weight:700;font-size:.88rem;color:#0F172A">{{ $ekip->ad }}</div>
                        <div style="font-size:.76rem;color:#64748B;margin:.2rem 0 .45rem">{{ $ekip->uyeler->count() }} görevli üye</div>
                        @if ($ekip->uyeler->isNotEmpty())
                            <ul style="margin:0;padding-left:1rem;font-size:.78rem;color:#334155">
                                @foreach ($ekip->uyeler as $u)
                                    <li>{{ $u->ad_soyad }} @if ($u->lider)<strong>(Ekip Lideri)</strong>@endif</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
