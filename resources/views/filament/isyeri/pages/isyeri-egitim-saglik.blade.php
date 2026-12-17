<x-filament-panels::page>
    <div style="margin-bottom:.75rem;padding:.7rem 1rem;border-radius:.65rem;background:#EFF6FF;border:1px solid #BFDBFE;color:#1E3A8A;font-size:.82rem">
        <strong>{{ $this->firma->unvan }}</strong> — Salt okunur eğitim ve sağlık muayene süre takip takvimi. 6331 m.15/5 ve KVKK m.6 gereği yalnızca yasal yenileme tarihleri gösterilir; özel nitelikli tıbbi tanı detayları paylaşılmaz.
    </div>

    {{-- 1. İSG EĞİTİMLERİ TAKVİMİ --}}
    <x-filament::section icon="heroicon-o-academic-cap" icon-color="primary">
        <x-slot name="heading">İSG Eğitimleri Yenileme Takvimi ({{ $this->egitimTakvimi->count() }})</x-slot>

        @if ($this->egitimTakvimi->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz kayıtlı İSG eğitim tutanağı bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Eğitim Konusu / Belge No</th>
                            <th style="padding:.5rem">Katılımcı</th>
                            <th style="padding:.5rem">Eğitim Tarihi</th>
                            <th style="padding:.5rem">Sonraki Yenileme</th>
                            <th style="padding:.5rem">Durum</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->egitimTakvimi as $e)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem">
                                    <div style="font-weight:600">{{ $e['baslik'] }}</div>
                                    <div style="font-size:.74rem;color:#64748B">{{ $e['belge_no'] }}</div>
                                </td>
                                <td style="padding:.55rem .5rem">{{ $e['kisi_sayisi'] }} kişi</td>
                                <td style="padding:.55rem .5rem">{{ $e['tarih'] }}</td>
                                <td style="padding:.55rem .5rem;font-weight:600">{{ $e['yenileme'] }}</td>
                                <td style="padding:.55rem .5rem">
                                    <x-filament::badge :color="match ($e['durum']) { 'gecmis' => 'danger', 'yaklasan' => 'warning', 'guncel' => 'success', default => 'gray' }">
                                        @if ($e['durum'] === 'gecmis')
                                            Süresi Doldu ({{ abs($e['kalan_gun']) }} gün)
                                        @elseif ($e['durum'] === 'yaklasan')
                                            Yaklaşıyor ({{ $e['kalan_gun'] }} gün)
                                        @elseif ($e['durum'] === 'guncel')
                                            Güncel
                                        @else
                                            Belirsiz
                                        @endif
                                    </x-filament::badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- 2. PERİYODİK SAĞLIK MUAYENELERİ TAKVİMİ (KVKK UYUMLU SALT TARİH) --}}
    <x-filament::section icon="heroicon-o-heart" icon-color="danger">
        <x-slot name="heading">İşe Giriş & Periyodik Muayene Takvimi ({{ $this->saglikTakvimi->count() }})</x-slot>

        @if ($this->saglikTakvimi->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz kayıtlı periyodik muayene takip kaydı bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Çalışan</th>
                            <th style="padding:.5rem">Muayene Türü</th>
                            <th style="padding:.5rem">Son Muayene</th>
                            <th style="padding:.5rem">Sonraki Kontrol</th>
                            <th style="padding:.5rem">Uygunluk</th>
                            <th style="padding:.5rem">Süre Durumu</th>
                            <th style="padding:.5rem;text-align:right">Kanaat Nüshası</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->saglikTakvimi as $s)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem;font-weight:600">{{ $s['ad_soyad'] }}</td>
                                <td style="padding:.55rem .5rem">{{ $s['tur'] }}</td>
                                <td style="padding:.55rem .5rem">{{ $s['son_tarih'] }}</td>
                                <td style="padding:.55rem .5rem;font-weight:600">{{ $s['sonraki_tarih'] }}</td>
                                <td style="padding:.55rem .5rem">
                                    <x-filament::badge :color="$s['uygunluk_renk'] ?? 'gray'">
                                        {{ $s['uygunluk'] ?? '—' }}
                                    </x-filament::badge>
                                </td>
                                <td style="padding:.55rem .5rem">
                                    <x-filament::badge :color="match ($s['durum']) { 'gecmis' => 'danger', 'yaklasan' => 'warning', 'guncel' => 'success', default => 'gray' }">
                                        @if ($s['durum'] === 'gecmis')
                                            Süresi Doldu ({{ abs($s['kalan_gun']) }} gün)
                                        @elseif ($s['durum'] === 'yaklasan')
                                            Yaklaşıyor ({{ $s['kalan_gun'] }} gün kaldı)
                                        @elseif ($s['durum'] === 'guncel')
                                            Güncel ({{ $s['kalan_gun'] }} gün kaldı)
                                        @else
                                            Belirsiz
                                        @endif
                                    </x-filament::badge>
                                </td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    @if (! empty($s['muayene_id']))
                                        <x-filament::button size="xs" color="gray" icon="heroicon-o-document-arrow-down" wire:click="kanaatPdfIndir({{ $s['muayene_id'] }})">
                                            Hekim Kanaat PDF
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
</x-filament-panels::page>
