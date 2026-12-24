<x-filament-panels::page>
    <div style="margin-bottom:.75rem;padding:.75rem 1rem;border-radius:.65rem;background:#EFF6FF;border:1px solid #BFDBFE;color:#1E3A8A;font-size:.82rem;line-height:1.45">
        <strong>{{ $this->firma->unvan }}</strong> — DÖF termin takibi ve düzeltme kanıtı yükleme ekranı. Açık veya reddedilen kayıtlar için düzeltme fotoğrafı ve açıklama göndererek İSG uzmanınızın onayına sunabilirsiniz. Nihai kapatma ve arşivleme yetkisi yalnızca yetkili İSG uzmanınıza aittir.
    </div>

    @php
        $acikSayi = $this->acikBulgular->count() + $this->acikMaddeler->count();
        $onayBekleyenSayi = $this->onayBekleyenBulgular->count();
        $kapaliSayi = $this->kapaliBulgular->count() + $this->kapaliMaddeler->count();
    @endphp

    <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.85rem">
        <div style="display:flex;gap:.5rem;flex-wrap:wrap">
            <button type="button" wire:click="sekmeSec('acik')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.45rem .9rem;border-radius:.55rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $sekme === 'acik' ? '#1D4ED8' : '#CBD5E1' }};background:{{ $sekme === 'acik' ? '#EFF6FF' : '#FFFFFF' }};color:{{ $sekme === 'acik' ? '#1D4ED8' : '#475569' }}">
                <span>Açık DÖF'ler</span>
                <span style="padding:.06rem .45rem;border-radius:9999px;font-size:.72rem;background:{{ $sekme === 'acik' ? '#1D4ED8' : '#E2E8F0' }};color:{{ $sekme === 'acik' ? '#FFFFFF' : '#334155' }}">{{ $acikSayi }}</span>
            </button>
            <button type="button" wire:click="sekmeSec('onay_bekliyor')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.45rem .9rem;border-radius:.55rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $sekme === 'onay_bekliyor' ? '#D97706' : '#CBD5E1' }};background:{{ $sekme === 'onay_bekliyor' ? '#FFFBEB' : '#FFFFFF' }};color:{{ $sekme === 'onay_bekliyor' ? '#B45309' : '#475569' }}">
                <span>Onay Bekleyenler</span>
                <span style="padding:.06rem .45rem;border-radius:9999px;font-size:.72rem;background:{{ $onayBekleyenSayi > 0 ? '#D97706' : '#E2E8F0' }};color:{{ $onayBekleyenSayi > 0 ? '#FFFFFF' : '#334155' }}">{{ $onayBekleyenSayi }}</span>
            </button>
            <button type="button" wire:click="sekmeSec('kapali')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.45rem .9rem;border-radius:.55rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $sekme === 'kapali' ? '#15803D' : '#CBD5E1' }};background:{{ $sekme === 'kapali' ? '#DCFCE7' : '#FFFFFF' }};color:{{ $sekme === 'kapali' ? '#166534' : '#475569' }}">
                <span>Kapatılanlar (Arşiv)</span>
                <span style="padding:.06rem .45rem;border-radius:9999px;font-size:.72rem;background:{{ $sekme === 'kapali' ? '#15803D' : '#E2E8F0' }};color:{{ $sekme === 'kapali' ? '#FFFFFF' : '#334155' }}">{{ $kapaliSayi }}</span>
            </button>
        </div>
        <x-filament::button size="sm" color="primary" icon="heroicon-o-document-arrow-down" wire:click="topluPdfIndir">
            Toplu Tespit &amp; DÖF PDF İndir
        </x-filament::button>
    </div>

    @php
        $bulguListesi = match ($sekme) {
            'onay_bekliyor' => $this->onayBekleyenBulgular,
            'kapali' => $this->kapaliBulgular,
            default => $this->acikBulgular,
        };
    @endphp

    {{-- SAHA GÖZLEM & DÖF KAYITLARI (ÇİFT TARAFLI KANIT & ONAY AKIŞI) --}}
    @if ($bulguListesi->isNotEmpty() || $sekme === 'onay_bekliyor')
        <x-filament::section style="margin-bottom:1rem">
            <x-slot name="heading">
                {{ match ($sekme) {
                    'onay_bekliyor' => "Uzman Onayı Bekleyen DÖF'ler ({$bulguListesi->count()})",
                    'kapali' => "Kapatılan Saha DÖF Arşivi ({$bulguListesi->count()})",
                    default => "Saha DÖF Kayıtları ve Düzeltme Kanıtı Gönderimi ({$bulguListesi->count()})",
                } }}
            </x-slot>

            @if ($bulguListesi->isEmpty())
                <div style="font-size:.84rem;color:#64748B">İSG Uzmanı onayı bekleyen DÖF kaydı bulunmamaktadır.</div>
            @else
                <div style="display:flex;flex-direction:column;gap:.85rem">
                    @foreach ($bulguListesi as $b)
                        @php
                            $kapali = $b->kapaliMi();
                            $reddedildi = $b->reddedildiMi();
                            $onayBekliyor = $b->onayBekliyorMu();
                            $ilkFoto = collect($b->fotograflar ?? [])->first();
                            $kanitUrl = $b->kanitFotoUrl();
                        @endphp
                        <div wire:key="isyeri-bulgu-{{ $b->id }}"
                             style="border:1px solid {{ $reddedildi ? '#FCA5A5' : ($onayBekliyor ? '#FCD34D' : ($kapali ? '#BBF7D0' : '#E2E8F0')) }};border-radius:.75rem;padding:.9rem 1rem;background:{{ $reddedildi ? '#FFFDFD' : ($kapali ? '#F8FAFC' : '#FFFFFF') }}">
                            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:.75rem;flex-wrap:wrap;margin-bottom:.5rem">
                                <div>
                                    <div style="display:flex;align-items:center;gap:.45rem;flex-wrap:wrap">
                                        <span style="font-weight:800;font-size:.88rem;color:#0F172A">{{ $b->bulgu_no }}</span>
                                        <span class="isyeri-kpi-rozet isyeri-rozet-dolgu" style="display:inline-block;padding:.1rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;white-space:nowrap;color:#FFFFFF;background:{{ $b->oncelikRengi() }}">{{ $b->skor() }} · {{ $b->oncelikEtiketi() }}</span>
                                        @if ($reddedildi)
                                            <span class="isyeri-kpi-rozet" style="display:inline-block;padding:.1rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;white-space:nowrap;background:#FEE2E2;color:#991B1B;border:1px solid #FCA5A5">Reddedildi — Tekrar Düzeltme Gerekli</span>
                                        @elseif ($onayBekliyor)
                                            <span class="isyeri-kpi-rozet" style="display:inline-block;padding:.1rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;white-space:nowrap;background:#FEF3C7;color:#92400E;border:1px solid #F59E0B">Onay Bekliyor (İSG Uzmanı İncelemesinde)</span>
                                        @elseif ($kapali)
                                            <span class="isyeri-kpi-rozet" style="display:inline-block;padding:.1rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;white-space:nowrap;background:#DCFCE7;color:#166534;border:1px solid #86EFAC">Kapatıldı (Kilitli Arşiv)</span>
                                        @else
                                            <span class="isyeri-kpi-rozet" style="display:inline-block;padding:.1rem .55rem;border-radius:9999px;font-size:.72rem;font-weight:700;white-space:nowrap;background:#EFF6FF;color:#1D4ED8">{{ \App\Models\SahaBulgusu::DURUMLAR[$b->durum] ?? 'Açık' }}</span>
                                        @endif
                                    </div>
                                    <div style="font-size:.76rem;color:#64748B;margin-top:.2rem">
                                        {{ collect([$b->bolum, $b->gozlem_konumu, $b->kategori])->filter()->implode(' · ') ?: 'Genel Alan' }}
                                        @if ($b->sorumlu) · Sorumlu: <strong>{{ $b->sorumlu }}</strong>@endif
                                        @if ($b->termin) · Termin: <strong style="color:{{ $b->terminGectiMi() ? '#B91C1C' : '#0F172A' }}">{{ $b->termin->format('d.m.Y') }}</strong>@endif
                                    </div>
                                </div>
                                <div style="display:flex;gap:.4rem;align-items:center">
                                    <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="bulguPdfIndir({{ $b->id }})">
                                        PDF İndir
                                    </x-filament::button>
                                </div>
                            </div>

                            <div style="font-size:.85rem;color:#0F172A;font-weight:600;margin-bottom:.3rem">{{ $b->uygunsuzluk }}</div>
                            @if (filled($b->aksiyon))
                                <div style="font-size:.8rem;color:#334155;margin-bottom:.5rem"><strong>Önerilen Aksiyon:</strong> {{ $b->aksiyon }}</div>
                            @endif

                            {{-- Tespit Fotoğrafı (Öncesi) --}}
                            @if ($ilkFoto)
                                <div style="margin-bottom:.55rem">
                                    <a href="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($ilkFoto) }}" target="_blank" style="display:inline-flex;align-items:center;gap:.35rem;font-size:.76rem;color:#1D4ED8;font-weight:600;text-decoration:underline">
                                        📷 İlk Tespit Fotoğrafını Görüntüle (Öncesi)
                                    </a>
                                </div>
                            @endif

                            {{-- REJECTED Kırmızı Uyarı Kutusu --}}
                            @if ($reddedildi && filled($b->rejection_reason))
                                <div role="alert" style="margin:.55rem 0 .7rem;padding:.7rem .85rem;border-radius:.55rem;background:#FEF2F2;border:1px solid #F87171;color:#991B1B;font-size:.81rem;line-height:1.45">
                                    <div style="font-weight:800;margin-bottom:.2rem">⚠ İSG Uzmanı Kanıtı Reddetti — Tekrar Düzeltme Gerekli</div>
                                    <div><strong>Ret Gerekçesi:</strong> {{ $b->rejection_reason }}</div>
                                </div>
                            @endif

                            {{-- OPEN / REJECTED: Düzeltme Kanıtı Yükle ve Onaya Gönder Formu --}}
                            @if ($b->isverenKanitYukleyebilirMi())
                                <div style="margin-top:.6rem;padding:.75rem .85rem;border-radius:.6rem;background:#F8FAFC;border:1px dashed #94A3B8">
                                    <div style="font-size:.8rem;font-weight:700;color:#0F172A;margin-bottom:.5rem">Düzeltme Kanıtı Yükle ve Onaya Gönder</div>
                                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:.65rem;align-items:start">
                                        <div>
                                            <label style="display:block;font-size:.75rem;font-weight:600;color:#334155;margin-bottom:.25rem">
                                                Düzeltme Sonrası Fotoğraf (JPG/PNG/WEBP, max 5 MB) *
                                            </label>
                                            <input type="file"
                                                   class="isyeri-dosya-girdi"
                                                   wire:model="kanitFoto.{{ $b->id }}"
                                                   accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                                            @error("kanitFoto.{$b->id}")
                                                <div style="color:#DC2626;font-size:.74rem;margin-top:.2rem">{{ $message }}</div>
                                            @enderror
                                        </div>
                                        <div>
                                            <label style="display:block;font-size:.75rem;font-weight:600;color:#334155;margin-bottom:.25rem">
                                                Kısa Açıklama Notu (İsteğe bağlı)
                                            </label>
                                            <textarea wire:model="kanitNot.{{ $b->id }}" rows="2"
                                                      placeholder="Örn: Korkuluk takıldı, uyarı levhası asıldı."
                                                      style="width:100%;font-size:.8rem;padding:.45rem .6rem;border:1px solid #CBD5E1;border-radius:.45rem;background:#FFFFFF"></textarea>
                                            @error("kanitNot.{$b->id}")
                                                <div style="color:#DC2626;font-size:.74rem;margin-top:.2rem">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                    <div style="margin-top:.6rem">
                                        <x-filament::button size="sm" color="accent" icon="heroicon-o-paper-airplane" wire:click="kanitGonder({{ $b->id }})" wire:loading.attr="disabled">
                                            Giderildi — Uzman Onayına Gönder
                                        </x-filament::button>
                                    </div>
                                </div>
                            @elseif ($onayBekliyor)
                                <div style="margin-top:.55rem;padding:.65rem .8rem;border-radius:.55rem;background:#FFFBEB;border:1px solid #FCD34D;font-size:.8rem;color:#78350F">
                                    <div><strong>Onaya Gönderildi:</strong> {{ $b->submitted_for_approval_at?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?? '—' }} (TRT)</div>
                                    @if (filled($b->employer_note))
                                        <div style="margin-top:.2rem"><strong>Gönderilen Açıklama:</strong> {{ $b->employer_note }}</div>
                                    @endif
                                    @if ($kanitUrl)
                                        <div style="margin-top:.3rem">
                                            <a href="{{ $kanitUrl }}" target="_blank" style="color:#B45309;font-weight:700;text-decoration:underline">📷 Yüklenen Düzeltme Kanıtını Görüntüle</a>
                                        </div>
                                    @endif
                                </div>
                            @elseif ($kapali)
                                <div style="margin-top:.55rem;padding:.65rem .8rem;border-radius:.55rem;background:#F0FDF4;border:1px solid #86EFAC;font-size:.8rem;color:#166534">
                                    <div>
                                        <strong>Kapanış:</strong> {{ ($b->closed_at ?? $b->kapanis_tarihi)?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i') ?? '—' }} (TRT)
                                        @if ($b->closed_by_name || $b->closedBy?->name) · <strong>Onaylayan Uzman:</strong> {{ $b->closed_by_name ?: $b->closedBy?->name }}@endif
                                    </div>
                                    @if (filled($b->kapanis_notu))
                                        <div style="margin-top:.2rem"><strong>Doğrulama Notu:</strong> {{ $b->kapanis_notu }}</div>
                                    @endif
                                    @if ($kanitUrl)
                                        <div style="margin-top:.3rem">
                                            <a href="{{ $kanitUrl }}" target="_blank" style="color:#15803D;font-weight:700;text-decoration:underline">📷 Onaylı Kapanış Kanıtını Görüntüle (Sonrası)</a>
                                        </div>
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif
        </x-filament::section>
    @endif

    {{-- DÖF RAPORU MADDELERİ (ARŞİV VE TOPLU RAPOR TAKİBİ) --}}
    @if ($sekme !== 'onay_bekliyor')
        @php $liste = $sekme === 'acik' ? $this->acikMaddeler : $this->kapaliMaddeler; @endphp

        <x-filament::section>
            <x-slot name="heading">{{ $sekme === 'acik' ? "Açık DÖF Maddeleri ({$liste->count()})" : "Kapatılan DÖF Arşivi ({$liste->count()})" }}</x-slot>

            @if ($liste->isEmpty())
                <div style="font-size:.84rem;color:#64748B">{{ $sekme === 'acik' ? 'Açık DÖF raporu maddesi bulunmamaktadır.' : 'Henüz kapatılmış DÖF raporu arşivi bulunmamaktadır.' }}</div>
            @else
                <div style="overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.83rem">
                        <thead>
                            <tr style="border-bottom:1px solid #E2E8F0;text-align:left;color:#475569">
                                <th style="padding:.5rem">Belge No</th>
                                <th style="padding:.5rem">Tespit / Alan</th>
                                <th style="padding:.5rem">Öncelik</th>
                                <th style="padding:.5rem">Sorumlu</th>
                                <th style="padding:.5rem">Termin</th>
                                <th style="padding:.5rem;text-align:right">PDF</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($liste as $m)
                                <tr style="border-bottom:1px solid #F1F5F9">
                                    <td style="padding:.55rem .5rem;font-weight:700;white-space:nowrap">{{ $m['belge_no'] }}</td>
                                    <td style="padding:.55rem .5rem">
                                        <div style="font-weight:600;color:#0F172A">{{ $m['tespit'] }}</div>
                                        <div style="font-size:.74rem;color:#64748B">{{ $m['alan_bolge'] }} · {{ $m['rapor_tarihi'] }}</div>
                                    </td>
                                    <td style="padding:.55rem .5rem">
                                        <x-filament::badge :color="match ($m['oncelik']) { 'kritik' => 'danger', 'yuksek' => 'warning', 'dusuk' => 'success', default => 'gray' }">
                                            {{ $m['oncelik_etiketi'] }}
                                        </x-filament::badge>
                                    </td>
                                    <td style="padding:.55rem .5rem">{{ $m['sorumlu'] }}</td>
                                    <td style="padding:.55rem .5rem;white-space:nowrap">
                                        <div>{{ $m['termin_tr'] }}</div>
                                        @if (! $m['kapali'] && $m['kalan_gun'] !== null)
                                            <span style="font-size:.72rem;font-weight:700;color:{{ $m['kalan_gun'] < 0 ? '#B91C1C' : ($m['kalan_gun'] <= 7 ? '#B45309' : '#15803D') }}">
                                                {{ $m['kalan_gun'] < 0 ? abs($m['kalan_gun']).' gün gecikti' : $m['kalan_gun'].' gün kaldı' }}
                                            </span>
                                        @elseif ($m['kapali'])
                                            <span style="font-size:.72rem;font-weight:700;color:#15803D">Kapatıldı (Arşiv)</span>
                                        @endif
                                    </td>
                                    <td style="padding:.55rem .5rem;text-align:right">
                                        <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="pdfIndir({{ $m['rapor_id'] }})">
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
    @endif
</x-filament-panels::page>
