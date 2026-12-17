<x-filament-panels::page>
    <x-filament::section icon="heroicon-o-archive-box-arrow-down" icon-color="primary">
        <x-slot name="heading">{{ $this->firma->unvan }} — Denetim Klasörü ({{ count($this->evraklar) }} Belge)</x-slot>
        <x-slot name="afterHeader">
            @if ($this->evraklar !== [])
                <x-filament::button color="primary" size="sm" icon="heroicon-o-arrow-down-tray" wire:click="zipIndir">
                    Tüm Denetim Klasörünü İndir (ZIP)
                </x-filament::button>
            @endif
        </x-slot>

        <p style="font-size:.82rem;color:#475569;margin-bottom:.85rem">
            Çalışma Bakanlığı müfettiş denetimleri için firmanıza ait tüm güncel İSG belgelerini tek tek PDF olarak veya SHA-256 doğrulama listeli tek ZIP arşivi halinde indirebilirsiniz. KVKK m.6 gereği tıbbi muayene verileri denetim arşivinden otomatik hariç tutulur.
        </p>

        @if ($this->evraklar === [])
            <div style="font-size:.84rem;color:#64748B">Henüz oluşturulmuş belge bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Belge Türü</th>
                            <th style="padding:.5rem">Tarih</th>
                            <th style="padding:.5rem;text-align:right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->evraklar as $evrak)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.55rem .5rem;font-weight:600">{{ $evrak['tip'] }}</td>
                                <td style="padding:.55rem .5rem">{{ $evrak['tarih']->format('d.m.Y H:i') }}</td>
                                <td style="padding:.55rem .5rem;text-align:right">
                                    <x-filament::button size="xs" color="gray" icon="heroicon-o-document-arrow-down" wire:click="pdfIndir('{{ $evrak['anahtar'] }}')">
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

    {{-- İŞ KAZALARI & SGK 3 İŞ GÜNÜ TAKİBİ --}}
    <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="danger">
        <x-slot name="heading">İş Kazası &amp; SGK 3 İş Günü Bildirim Takibi ({{ $this->isKazalari->count() }})</x-slot>
        @if ($this->isKazalari->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Kayıtlı iş kazası bulunmamaktadır.</div>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Kaza Tarihi</th>
                            <th style="padding:.5rem">Çalışan</th>
                            <th style="padding:.5rem">SGK Yasal Son Bildirim Günü</th>
                            <th style="padding:.5rem">SGK Durumu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->isKazalari as $kz)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.5rem">{{ $kz['tarih'] }}</td>
                                <td style="padding:.5rem;font-weight:600">{{ $kz['kazazede'] }}</td>
                                <td style="padding:.5rem;font-weight:600">{{ $kz['sgk_son_gun'] }}</td>
                                <td style="padding:.5rem">
                                    <x-filament::badge :color="$kz['bildirildi'] ? 'success' : ($kz['gecikti'] ? 'danger' : 'warning')">
                                        {{ $kz['bildirildi'] ? 'SGK Bildirimi Yapıldı' : ($kz['gecikti'] ? 'Süresi Geçti!' : 'Bildirim Bekliyor') }}
                                    </x-filament::badge>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>

    {{-- ONAYLI DEFTER NÜSHALARI & İSG-KATİP SÖZLEŞMELERİ --}}
    <x-filament::section icon="heroicon-o-document-check" icon-color="info">
        <x-slot name="heading">Onaylı Defter Nüshaları ({{ $this->onayliDefterler->count() }}) &amp; İSG-KATİP Sözleşmeleri ({{ $this->katipSozlesmeleri->count() }})</x-slot>
        @if ($this->onayliDefterler->isNotEmpty())
            <div style="overflow-x:auto;margin-bottom:.75rem">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Defter / Nüsha</th>
                            <th style="padding:.5rem">Onay Tarihi</th>
                            <th style="padding:.5rem;text-align:right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->onayliDefterler as $n)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.5rem;font-weight:600">{{ $n->baslik() }}</td>
                                <td style="padding:.5rem">{{ $n->onay_tarihi?->format('d.m.Y') ?? '—' }}</td>
                                <td style="padding:.5rem;text-align:right">
                                    <x-filament::button size="xs" color="gray" wire:click="onayliDefterIndir({{ $n->id }})">İndir</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($this->katipSozlesmeleri->isNotEmpty())
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Hizmet Türü</th>
                            <th style="padding:.5rem">Görevli İSG Profesyoneli</th>
                            <th style="padding:.5rem">Süre</th>
                            <th style="padding:.5rem">Durum</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->katipSozlesmeleri as $ks)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.5rem;font-weight:600">{{ $ks->sozlesme_tipi ?: ($ks->sozlesme_adi ?: '—') }}</td>
                                <td style="padding:.5rem">{{ $ks->kisi_ad ?: '—' }}</td>
                                <td style="padding:.5rem">{{ $ks->calisma_suresi ?: '—' }}</td>
                                <td style="padding:.5rem"><x-filament::badge color="success">{{ $ks->statu ?: 'Aktif' }}</x-filament::badge></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($this->onayliDefterler->isEmpty() && $this->katipSozlesmeleri->isEmpty())
            <div style="font-size:.84rem;color:#64748B">Henüz onaylı defter nüshası veya İSG-KATİP sözleşme kaydı bulunmamaktadır.</div>
        @endif
    </x-filament::section>

    {{-- YÜKLÜ ARŞİV & AKREDİTE RAPORLAR --}}
    @if ($this->arsivDosyalari->isNotEmpty())
        <x-filament::section icon="heroicon-o-folder" icon-color="gray">
            <x-slot name="heading">Yüklü Arşiv &amp; Akredite Raporlar ({{ $this->arsivDosyalari->count() }})</x-slot>
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.84rem">
                    <thead>
                        <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                            <th style="padding:.5rem">Belge Adı</th>
                            <th style="padding:.5rem">Kategori</th>
                            <th style="padding:.5rem">Geçerlilik Sonu</th>
                            <th style="padding:.5rem;text-align:right">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->arsivDosyalari as $ad)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:.5rem;font-weight:600">{{ $ad->etiket() }}</td>
                                <td style="padding:.5rem">{{ $ad->kategori ?: '—' }}</td>
                                <td style="padding:.5rem">{{ $ad->gecerlilik_sonu?->format('d.m.Y') ?? 'Süresiz' }}</td>
                                <td style="padding:.5rem;text-align:right">
                                    <x-filament::button size="xs" color="gray" wire:click="arsivIndir({{ $ad->id }})">İndir</x-filament::button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
