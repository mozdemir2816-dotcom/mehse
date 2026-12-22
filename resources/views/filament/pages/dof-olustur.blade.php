@php
    $kirmizi = 'var(--mt-tehlike, rgb(220 38 38))';
    $kutu = 'border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;padding:1rem';
@endphp

<x-filament-panels::page>
    <p class="mehse-bolum-aciklama">
        Firma ve gözetim/rapor bilgilerini girin, tespit ettiğiniz maddeleri tek tek ekleyin;
        "DÖF Raporu" ile Çoklu Düzeltici Önleyici Faaliyet raporu PDF'ini indirin.
    </p>

    {{-- 0. PORTFÖY GENELİ TAKİP --}}
    @php $ozet = $this->takipOzeti; @endphp
    <x-filament::section icon="heroicon-o-clock" icon-color="warning" collapsible :collapsed="$ozet['acik_madde'] === 0">
        <x-slot name="heading">
            DÖF Takip ({{ ($this->firma && ! $takipTumFirmalar) ? 'Aktif Firma: '.$this->firma->unvan : 'Tüm Firmalar' }})
            <span style="font-weight:500;font-size:.78rem;color:rgb(100 116 139);margin-left:.35rem">
                — {{ $ozet['toplam_dof'] }} DÖF · {{ $ozet['acik_madde'] }} açık · %{{ $ozet['kapatma_orani'] }} kapatma
            </span>
        </x-slot>

        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.75rem;margin-bottom:1rem">
            <div style="{{ $kutu }};text-align:center">
                <div style="font-size:1.5rem;font-weight:800">{{ $ozet['toplam_dof'] }}</div>
                <div class="mehse-soluk">Toplam DÖF</div>
            </div>
            <div style="{{ $kutu }};text-align:center;border-color:rgb(217 119 6 / .4)">
                <div style="font-size:1.5rem;font-weight:800;color:rgb(180 83 9)">{{ $ozet['acik_madde'] }}</div>
                <div class="mehse-soluk">Açık Madde</div>
            </div>
            <div style="{{ $kutu }};text-align:center;border-color:rgb(16 185 129 / .4)">
                <div style="font-size:1.5rem;font-weight:800;color:rgb(4 120 87)">{{ $ozet['kapanmis_madde'] }}</div>
                <div class="mehse-soluk">Kapanmış Madde</div>
            </div>
            <div style="{{ $kutu }};text-align:center">
                <div style="font-size:1.5rem;font-weight:800">%{{ $ozet['kapatma_orani'] }}</div>
                <div class="mehse-soluk">Genel Kapatma Başarısı</div>
            </div>
        </div>

        @if ($ozet['oncelik_dagilimi']->isNotEmpty())
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem">
                @foreach (['kritik', 'yuksek', 'orta', 'dusuk'] as $p)
                    @continue(! ($ozet['oncelik_dagilimi'][$p] ?? null))
                    <x-filament::badge :color="match ($p) { 'kritik' => 'danger', 'yuksek' => 'warning', 'orta' => 'gray', default => 'success' }">
                        {{ config('isg.dof.oncelikler.'.$p) }}: {{ $ozet['oncelik_dagilimi'][$p] }}
                    </x-filament::badge>
                @endforeach
            </div>
        @endif

        {{-- Sekmeler: Açık Kayıtlar / Kapatılanlar (Arşiv) --}}
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:.85rem;padding-bottom:.65rem;border-bottom:1px solid var(--mt-kenar, #E2E8F0)">
            <button type="button" wire:click="takipSekmeSec('acik')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.45rem .9rem;border-radius:.55rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $takipSekme === 'acik' ? 'var(--mt-vurgu, #1D4ED8)' : 'var(--mt-kenar-koyu, #CBD5E1)' }};background:{{ $takipSekme === 'acik' ? 'var(--mt-vurgu-zemin, #EFF6FF)' : '#FFFFFF' }};color:{{ $takipSekme === 'acik' ? 'var(--mt-vurgu, #1D4ED8)' : 'var(--mt-metin, #475569)' }}">
                <span>Açık Kayıtlar</span>
                <span style="padding:.06rem .45rem;border-radius:9999px;font-size:.72rem;background:{{ $takipSekme === 'acik' ? 'var(--mt-vurgu, #1D4ED8)' : 'var(--mt-kenar, #E2E8F0)' }};color:{{ $takipSekme === 'acik' ? '#FFFFFF' : 'var(--mt-metin-koyu, #334155)' }}">{{ $ozet['acik_madde'] }}</span>
            </button>
            <button type="button" wire:click="takipSekmeSec('kapali')"
                style="display:inline-flex;align-items:center;gap:.45rem;padding:.45rem .9rem;border-radius:.55rem;font-size:.82rem;font-weight:700;cursor:pointer;border:1px solid {{ $takipSekme === 'kapali' ? 'var(--mt-basari, #15803D)' : 'var(--mt-kenar-koyu, #CBD5E1)' }};background:{{ $takipSekme === 'kapali' ? 'var(--mt-basari-zemin, #DCFCE7)' : '#FFFFFF' }};color:{{ $takipSekme === 'kapali' ? 'var(--mt-basari-koyu, #166534)' : 'var(--mt-metin, #475569)' }}">
                <span>Kapatılanlar (Arşiv)</span>
                <span style="padding:.06rem .45rem;border-radius:9999px;font-size:.72rem;background:{{ $takipSekme === 'kapali' ? 'var(--mt-basari, #15803D)' : 'var(--mt-kenar, #E2E8F0)' }};color:{{ $takipSekme === 'kapali' ? '#FFFFFF' : 'var(--mt-metin-koyu, #334155)' }}">{{ $ozet['kapanmis_madde'] }}</span>
            </button>
        </div>

        <div style="display:flex;gap:.75rem;flex-wrap:wrap;align-items:center;margin-bottom:.75rem">
            <input type="text" wire:model.live.debounce.300ms="takipArama" placeholder="Madde, firma veya belge no ara..."
                style="flex:1;min-width:200px;padding:.5rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
            <select wire:model.live="takipOncelikFiltre"
                style="padding:.5rem .75rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem">
                <option value="">Tüm Öncelikler</option>
                @foreach (config('isg.dof.oncelikler') as $anahtar => $ad)
                    <option value="{{ $anahtar }}">{{ $ad }}</option>
                @endforeach
            </select>
            @if ($this->firma)
                <label style="display:inline-flex;align-items:center;gap:.4rem;padding:.45rem .7rem;border-radius:.5rem;border:1px solid rgb(107 114 128 / .35);font-size:.8rem;font-weight:600;cursor:pointer;white-space:nowrap">
                    <input type="checkbox" wire:model.live="takipTumFirmalar" style="width:.95rem;height:.95rem">
                    <span>Tüm Firmalar</span>
                </label>
            @endif
        </div>

        @if ($takipSekme === 'acik')
            <div style="display:flex;flex-direction:column;gap:.5rem;max-height:420px;overflow-y:auto">
                @forelse ($this->acikMaddelerFiltreli as $m)
                    <div style="{{ $kutu }};display:flex;justify-content:space-between;align-items:start;gap:1rem;flex-wrap:wrap">
                        <div style="flex:1;min-width:220px">
                            <div class="mehse-soluk">{{ $m['firma'] }} · {{ $m['belge_no'] }}</div>
                            <div style="font-weight:600;font-size:.85rem">{{ $m['tespit'] }}</div>
                            <div style="margin-top:.3rem">
                                <x-filament::badge :color="match ($m['oncelik']) { 'kritik' => 'danger', 'yuksek' => 'warning', 'orta' => 'gray', default => 'success' }">
                                    {{ config('isg.dof.oncelikler.'.$m['oncelik']) }}
                                </x-filament::badge>
                                @if ($m['termin'] ?? null)
                                    <span style="font-size:.75rem;color:rgb(107 114 128);margin-left:.4rem">Termin: {{ preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $m['termin']) ? \Illuminate\Support\Carbon::parse($m['termin'])->format('d.m.Y') : $m['termin'] }}</span>
                                @endif
                            </div>
                        </div>
                        <div style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap">
                            <input type="file" accept="image/*" wire:model="kapatmaFotolari.{{ $m['anahtar'] }}" title="Kapanış fotoğrafı (zorunlu)"
                                style="max-width:170px;font-size:.72rem">
                            <input type="text" wire:model="kapatmaNotlari.{{ $m['anahtar'] }}" placeholder="Kapatma notu"
                                style="width:160px;padding:.35rem .5rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.75rem">
                            <x-filament::button size="xs" color="success" wire:click="maddeKapat({{ $m['rapor_id'] }}, {{ $m['madde_index'] }})">Fotoğraflı Kapat</x-filament::button>
                        </div>
                    </div>
                @empty
                    <div style="display:flex;align-items:center;justify-content:center;gap:.45rem;font-size:.82rem;color:rgb(71 85 105);padding:.9rem">
                        <x-filament::icon icon="heroicon-o-check-circle" style="width:1.1rem;height:1.1rem;color:var(--mt-basari, #15803d);flex-shrink:0" />
                        <span>Açık DÖF maddesi bulunmuyor.</span>
                    </div>
                @endforelse
            </div>
        @else
            <div style="display:flex;flex-direction:column;gap:.5rem;max-height:420px;overflow-y:auto">
                @forelse ($this->kapanmisMaddelerFiltreli as $m)
                    <div style="{{ $kutu }};background:var(--mt-yuzey-2, var(--mt-yuzey-2, #F8FAFC));display:flex;justify-content:space-between;align-items:start;gap:1rem;flex-wrap:wrap">
                        <div style="flex:1;min-width:220px">
                            <div class="mehse-soluk">{{ $m['firma'] }} · {{ $m['belge_no'] }} · <strong style="color:var(--mt-basari-koyu, #166534)">🔒 Kilitli Arşiv (CLOSED)</strong></div>
                            <div style="font-weight:600;font-size:.85rem">{{ $m['tespit'] }}</div>
                            <div style="margin-top:.3rem;font-size:.75rem;color:var(--mt-metin, #475569)">
                                @if ($m['closed_at'] ?? ($m['kapatma_tarihi'] ?? null))
                                    <strong>Kapanış:</strong> {{ \Illuminate\Support\Carbon::parse($m['closed_at'] ?? $m['kapatma_tarihi'])->timezone('Europe/Istanbul')->format('d.m.Y H:i') }}
                                @endif
                                @if ($m['closed_by_name'] ?? null)
                                    · <strong>Kapatan:</strong> {{ $m['closed_by_name'] }}
                                @endif
                                @if ($m['kapatma_foto'] ?? null)
                                    @php
                                        $kapatmaFotoUrl = str_starts_with((string) $m['kapatma_foto'], 'dof-kanit-ozel/') && ! empty($m['bulgu_id'])
                                            ? route('mehse.dof-kanit.goster', ['bulgu' => $m['bulgu_id']])
                                            : \Illuminate\Support\Facades\Storage::disk('public')->url($m['kapatma_foto']);
                                    @endphp
                                    · <a href="{{ $kapatmaFotoUrl }}" target="_blank" style="color:var(--mt-vurgu, #1D4ED8);font-weight:600;text-decoration:underline">📷 Kapanış Fotoğrafı</a>
                                @endif
                                @if ($m['kapatma_notu'] ?? null)
                                    <div>{{ $m['kapatma_notu'] }}</div>
                                @endif
                            </div>
                        </div>
                        <div style="display:flex;gap:.4rem;align-items:center">
                            <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="raporPdfIndir({{ $m['rapor_id'] }})">PDF İndir</x-filament::button>
                        </div>
                    </div>
                @empty
                    <div style="font-size:.82rem;color:rgb(71 85 105);padding:.9rem;text-align:center">Henüz kapatılmış arşiv kaydı bulunmuyor.</div>
                @endforelse
            </div>
        @endif
    </x-filament::section>

    {{-- 1. FİRMA & RAPOR BİLGİLERİ --}}
    <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="danger">
        <x-slot name="heading">1. Firma & Rapor Bilgileri</x-slot>

        @if ($aktifTeblig = $this->aktifDofTebligi)
            @php
                $tebligRenk = match ($aktifTeblig->status) {
                    'ACKNOWLEDGED' => ['bg' => '#DCFCE7', 'border' => '#86EFAC', 'text' => '#166534', 'badge' => 'success'],
                    'DISPUTED' => ['bg' => '#FEE2E2', 'border' => '#FCA5A5', 'text' => '#991B1B', 'badge' => 'danger'],
                    'VIEWED' => ['bg' => '#DBEAFE', 'border' => '#93C5FD', 'text' => '#1E40AF', 'badge' => 'info'],
                    default => ['bg' => '#FEF3C7', 'border' => '#FCD34D', 'text' => '#92400E', 'badge' => 'warning'],
                };
            @endphp
            <div style="margin-bottom:1rem;padding:.75rem 1rem;border-radius:.65rem;border:1px solid {{ $tebligRenk['border'] }};background:{{ $tebligRenk['bg'] }};display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap">
                <div style="display:flex;align-items:center;gap:.6rem;flex-wrap:wrap">
                    <x-filament::badge :color="$tebligRenk['badge']">
                        Resmi Tebliğ: {{ $aktifTeblig->kisaDurumEtiketi() }}
                    </x-filament::badge>
                    <span style="font-size:.82rem;font-weight:700;color:{{ $tebligRenk['text'] }}">
                        {{ $aktifTeblig->teblig_no }} · {{ $aktifTeblig->kategoriEtiketi() }}
                    </span>
                    <span style="font-size:.76rem;color:var(--mt-metin, #475569)">
                        @if ($aktifTeblig->status === 'ACKNOWLEDGED' && $aktifTeblig->acknowledged_at)
                            Tebellüğ: {{ \App\Models\Teblig::trTarihSaat($aktifTeblig->acknowledged_at) }}
                        @elseif ($aktifTeblig->sent_at)
                            Gönderim: {{ \App\Models\Teblig::trTarihSaat($aktifTeblig->sent_at) }}
                        @endif
                        · Bu DÖF için işverene resmi tebliğ zaten iletilmiştir (mükerrer tebliğ koruması).
                    </span>
                </div>
                <a href="{{ \App\Filament\Pages\IsverenTebligleri::getUrl(['firma' => $aktifTeblig->company_id]) }}"
                    style="font-size:.78rem;font-weight:700;color:var(--mt-vurgu, #1D4ED8);text-decoration:underline;white-space:nowrap">
                    Tebliğ Kaydını Görüntüle →
                </a>
            </div>
        @endif

        <div class="mehse-izgara">
            <div>
                <label class="mehse-etiket">Firma Seçin <span class="mehse-hata">*</span></label>
                <select wire:model.live="firmaId"
                    class="mehse-girdi">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="mehse-etiket">Alan / Bölge</label>
                <input type="text" wire:model="alanBolge" placeholder="Örn: Üretim Sahası"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Gözetim Tarih Aralığı</label>
                <input type="text" wire:model="gozetimTarihAraligi" placeholder="Örn: 01.09.2026 - 02.09.2026"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Rapor Tarihi</label>
                <input type="date" wire:model="raporTarihi"
                    class="mehse-girdi">
            </div>
        </div>

        <div style="margin-top:1rem;display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:1rem">
            <div>
                <label class="mehse-etiket">Gözetim Yapan (İSG Uzmanı)</label>
                <input type="text" wire:model="gozetimYapan"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">İSG Sertifika No</label>
                <input type="text" wire:model="gozetimYapanSertifikaNo"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">Sorumlu Kişi</label>
                <input type="text" wire:model="sorumluKisi"
                    class="mehse-girdi">
            </div>
            <div>
                <label class="mehse-etiket">İşveren / Vekili Adı</label>
                <input type="text" wire:model="isverenVekiliAdi"
                    class="mehse-girdi">
            </div>
        </div>

        @if ($this->firma && ! $this->firma->igu)
            <p style="font-size:.78rem;color:rgb(107 114 128);margin-top:.75rem">
                Kaşe yok — <a href="{{ \App\Filament\Resources\IsgProfesyonelis\IsgProfesyoneliResource::getUrl() }}" style="color:{{ $kirmizi }};text-decoration:underline">İSG Profesyonelleri</a>
                panelinden İGU ekleyip Firma düzenleme sayfasından atayın.
            </p>
        @endif
    </x-filament::section>

    @if ($this->firma)
        {{-- 2. DÖF MADDELERİ --}}
        <x-filament::section icon="heroicon-o-list-bullet" icon-color="danger">
            <x-slot name="heading">
                2. DÖF Maddeleri
                <span style="font-weight:400;font-size:.8rem;color:rgb(107 114 128)">({{ count($maddeler) }} madde)</span>
            </x-slot>

            {{-- 02.11.2026: hazır havuz (üstteki "Saha Bulgularından Ekle", Word/Excel aktarımı) öne çıkar;
                 elle madde girişi daraltılabilir — Alpine durumu Livewire yenilemesinde korunur. --}}
            <div x-data="{ acik: {{ $maddeler ? 'false' : 'true' }} }" style="border:1px dashed rgb(107 114 128 / .4);border-radius:.6rem;padding:.55rem .8rem">
            <button type="button" x-on:click="acik = ! acik" style="display:flex;width:100%;justify-content:space-between;align-items:center;background:none;border:none;cursor:pointer;padding:0;font-weight:700;font-size:.85rem;color:inherit">
                <span>✍️ Manuel Madde Girişi <span style="font-weight:400;color:rgb(107 114 128)">(Opsiyonel — havuzda olmayan madde için)</span></span>
                <span x-text="acik ? '▴' : '▾'">▾</span>
            </button>
            <div x-show="acik" x-cloak style="margin-top:.7rem">
            {{-- DÖF şablonlarım (11.12.2026): seçilen şablon tespit / düzeltici faaliyet / öncelik / sorumluyu doldurur. --}}
            <div class="mehse-dof-sablon">
                <label for="dof-sablon-sec" class="mehse-etiket" style="margin:0">Şablondan doldur</label>
                @if (count($this->dofSablonlari))
                    <select id="dof-sablon-sec" wire:model.live="dofSablonSecimi" class="mehse-girdi-kompakt" style="flex:1 1 18rem;min-height:36px">
                        <option value="">— Kayıtlı şablon seçin ({{ count($this->dofSablonlari) }}) —</option>
                        @foreach ($this->dofSablonlari as $i => $s)
                            <option value="{{ $i }}">{{ \Illuminate\Support\Str::limit($s['tespit'], 90) }}</option>
                        @endforeach
                    </select>
                    @if ($dofSablonSecimi !== '')
                        <x-filament::button size="sm" color="gray" icon="heroicon-o-trash" wire:click="dofSablonSil"
                            wire:confirm="Seçili DÖF şablonu silinsin mi?">Şablonu sil</x-filament::button>
                    @endif
                @else
                    <span class="mehse-soluk" style="font-size:.78rem">Henüz şablon yok. Sık yazdığınız bir tespiti doldurup alttaki "Şablon olarak kaydet" ile saklayın.</span>
                @endif
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:.6rem">
                <div style="grid-column:1/-1">
                    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.4rem">
                        <label class="mehse-etiket">Tespit / Uygunsuzluk Tanımı <span class="mehse-hata">*</span></label>
                        <div style="display:flex;align-items:center;gap:.35rem;flex-wrap:wrap">
                            @include('filament.pages.partials.sesle-yaz', ['hedefModel' => 'yeniTespit'])
                            <x-filament::button size="xs" color="warning" icon="heroicon-o-sparkles" wire:click="aiOtoDoldur">
                                ✨ Ham Nottan Düzeltici Faaliyet Oto-Doldur
                            </x-filament::button>
                        </div>
                    </div>
                    <textarea wire:model="yeniTespit" rows="2" placeholder="Sahada tespit edilen uygunsuzluğu yazın (Örn: Pano kapağı açık, yangın tüpü önü kapalı...)"
                        style="margin-top:.2rem;width:100%;padding:.5rem .65rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem"></textarea>
                </div>
                <div>
                    <label class="mehse-etiket">Risk Değerlendirme Metodu</label>
                    <select wire:model.live="yeniRiskMetodu" class="mehse-girdi-kompakt mehse-tam">
                        <option value="standart">Standart (Öncelik Seçimi)</option>
                        <option value="matris_5x5">5×5 L Tipi Matris (O × Ş)</option>
                        <option value="fine_kinney">Fine-Kinney (O × F × Ş)</option>
                    </select>
                </div>
                <div>
                    <label class="mehse-etiket">Öncelik</label>
                    <select wire:model="yeniOncelik"
                        class="mehse-girdi-kompakt mehse-tam">
                        @foreach ($this->oncelikler as $anahtar => $ad)
                            <option value="{{ $anahtar }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="mehse-etiket">Sorumlu</label>
                    <input type="text" wire:model="yeniSorumlu" placeholder="Örn: Bakım Sorumlusu"
                        class="mehse-girdi-kompakt mehse-tam">
                </div>
                <div>
                    <label class="mehse-etiket">Termin Tarihi</label>
                    <input type="date" wire:model="yeniTermin"
                        class="mehse-girdi-kompakt mehse-tam">
                    <div style="display:flex;flex-wrap:wrap;gap:.25rem;margin-top:.3rem">
                        @foreach ([7 => '1 Hafta', 14 => '2 Hafta', 30 => '1 Ay', 60 => '2 Ay', 90 => '3 Ay', 180 => '6 Ay'] as $gun => $etiket)
                            <button type="button" wire:click="terminKisayolu({{ $gun }})"
                                style="font-size:.68rem;padding:.1rem .4rem;border-radius:.35rem;border:1px solid rgb(107 114 128 / .35);background:transparent;cursor:pointer;color:inherit">
                                {{ $etiket }}
                            </button>
                        @endforeach
                    </div>
                </div>

                @if ($yeniRiskMetodu !== 'standart')
                    @php
                        $olcekO = \App\Support\RiskSkorlama::olcek($yeniRiskMetodu, 'olasilik');
                        $olcekF = $yeniRiskMetodu === 'fine_kinney' ? \App\Support\RiskSkorlama::olcek('fine_kinney', 'frekans') : [];
                        $olcekS = \App\Support\RiskSkorlama::olcek($yeniRiskMetodu, 'siddet');
                        $rSonuc = $this->yeniRiskSonuc;
                    @endphp
                    <div style="grid-column:1/-1;display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:.5rem;padding:.55rem .7rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .25)">
                        <div>
                            <label class="mehse-etiket">Olasılık</label>
                            <select wire:model.live="yeniOlasilik" class="mehse-girdi-kompakt mehse-tam">
                                <option value="">— Seçin —</option>
                                @foreach ($olcekO as $k => $v) <option value="{{ $k }}">{{ $k }} — {{ $v }}</option> @endforeach
                            </select>
                        </div>
                        @if ($yeniRiskMetodu === 'fine_kinney')
                            <div>
                                <label class="mehse-etiket">Frekans</label>
                                <select wire:model.live="yeniFrekans" class="mehse-girdi-kompakt mehse-tam">
                                    <option value="">— Seçin —</option>
                                    @foreach ($olcekF as $k => $v) <option value="{{ $k }}">{{ $k }} — {{ $v }}</option> @endforeach
                                </select>
                            </div>
                        @endif
                        <div>
                            <label class="mehse-etiket">Şiddet</label>
                            <select wire:model.live="yeniSiddet" class="mehse-girdi-kompakt mehse-tam">
                                <option value="">— Seçin —</option>
                                @foreach ($olcekS as $k => $v) <option value="{{ $k }}">{{ $k }} — {{ $v }}</option> @endforeach
                            </select>
                        </div>
                        @if ($rSonuc)
                            <div style="display:flex;flex-direction:column;justify-content:center;align-items:center;padding:.35rem;border-radius:.4rem;background:{{ $rSonuc['renk'] }}22">
                                <div style="font-size:1.1rem;font-weight:800;color:{{ $rSonuc['renk'] }}">Skor: {{ $rSonuc['puan'] ?: '—' }}</div>
                                <div style="font-size:.72rem;font-weight:600;color:{{ $rSonuc['renk'] }}">{{ $rSonuc['duzey'] }}</div>
                            </div>
                        @endif
                    </div>
                @endif
                <div style="grid-column:1/-1">
                    <label class="mehse-etiket">Öneri / Düzeltici Faaliyet</label>
                    <textarea wire:model="yeniOneri" rows="2" placeholder="Alınacak düzeltici/önleyici faaliyet"
                        style="margin-top:.2rem;width:100%;padding:.5rem .65rem;border-radius:.4rem;border:1px solid rgb(107 114 128 / .3);background:transparent;font-size:.82rem"></textarea>
                    @if ($this->aiAktif)
                        <x-filament::button size="xs" color="gray" icon="heroicon-o-sparkles" wire:click="aiOnerisiAl" style="margin-top:.35rem">
                            Yapay Zekadan Öneri Al
                        </x-filament::button>
                    @endif
                </div>
                <div style="grid-column:1/-1">
                    <label class="mehse-etiket">Fotoğraf Kanıtı (opsiyonel)</label><br>
                    @if ($yeniFoto)
                        <img alt="Fotoğraf kanıtı" src="{{ $yeniFoto->temporaryUrl() }}" style="width:60px;height:60px;object-fit:cover;border-radius:.4rem;border:2px solid var(--mt-tehlike, #dc2626);margin:.3rem 0;display:block">
                    @endif
                    <input type="file" wire:model="yeniFoto" accept="image/*" style="margin-top:.2rem;font-size:.78rem">
                </div>
            </div>

            <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin-top:.75rem">
                <x-filament::button size="sm" color="danger" wire:click="maddeEkle">Madde Ekle</x-filament::button>
                <x-filament::button size="sm" color="gray" icon="heroicon-o-bookmark-square" wire:click="dofSablonKaydet"
                    tooltip="Tespit, düzeltici faaliyet, öncelik ve sorumlu kaydedilir; termin ve fotoğraf kaydedilmez">Şablon olarak kaydet</x-filament::button>
            </div>
            <style>.mehse-dof-sablon{display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;padding:.5rem .65rem;margin-bottom:.7rem;border-radius:.5rem;background:rgb(59 130 246 / .05);border:1px solid rgb(59 130 246 / .2)}</style>
            </div>
            </div>

            @if ($maddeler)
                <table style="width:100%;border-collapse:collapse;font-size:.8rem;margin-top:1rem">
                    <tr>
                        <th class="mehse-th">Tespit</th>
                        <th class="mehse-th">Öncelik</th>
                        <th class="mehse-th">Öneri</th>
                        <th class="mehse-th">Sorumlu</th>
                        <th class="mehse-th">Termin</th>
                        <th class="mehse-th">Durum</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($maddeler as $i => $m)
                        <tr>
                            <td style="padding:.3rem .5rem;max-width:16rem">
                                {{ $m['tespit'] }}
                                <div style="display:flex;align-items:center;gap:.4rem;margin-top:.25rem" wire:key="dof-foto-{{ $i }}-{{ md5($m['foto_yolu'] ?? '') }}">
                                    @if (! empty($m['foto_yolu']))
                                        <img alt="Madde fotoğrafı" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($m['foto_yolu']) }}"
                                            style="width:40px;height:40px;object-fit:cover;border-radius:.3rem;border:1px solid rgb(107 114 128 / .4)">
                                        <button type="button" wire:click="maddeFotoKaldir({{ $i }})" style="font-size:.75rem;color:var(--mt-tehlike-koyu, #b91c1c);background:none;border:none;cursor:pointer">Fotoğrafı kaldır</button>
                                    @endif
                                    <label style="font-size:.75rem;color:rgb(14 165 233);cursor:pointer">
                                        <input type="file" accept="image/*" wire:model="maddeFotolari.{{ $i }}" style="display:none">
                                        📷 {{ empty($m['foto_yolu']) ? 'Fotoğraf ekle' : 'Değiştir' }}
                                    </label>
                                    <span wire:loading wire:target="maddeFotolari.{{ $i }}" style="font-size:.75rem">yükleniyor…</span>
                                </div>
                                @error('maddeFotolari.'.$i) <div style="font-size:.75rem;color:var(--mt-tehlike-koyu, #b91c1c)">{{ $message }}</div> @enderror
                            </td>
                            <td style="padding:.3rem .5rem">
                                {{ $this->oncelikler[$m['oncelik']] ?? $m['oncelik'] }}
                                @if (! empty($m['risk_puani']))
                                    <div style="font-size:.7rem;color:rgb(107 114 128)">Skor: {{ $m['risk_puani'] }} ({{ $m['risk_duzeyi'] ?? '' }})</div>
                                @endif
                            </td>
                            <td style="padding:.3rem .5rem;max-width:16rem;white-space:pre-line">{{ $m['oneri'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem">{{ $m['sorumlu'] ?: '—' }}</td>
                            <td style="padding:.3rem .5rem">{{ $m['termin'] ? \Illuminate\Support\Carbon::parse($m['termin'])->format('d.m.Y') : '—' }}</td>
                            <td style="padding:.3rem .5rem">
                                <select wire:change="durumGuncelle({{ $i }}, $event.target.value)"
                                    style="font-size:.75rem;padding:.15rem .3rem;border-radius:.3rem;border:1px solid rgb(107 114 128 / .35);background:transparent">
                                    @foreach ($this->durumlar as $anahtar => $ad)
                                        <option value="{{ $anahtar }}" @selected($m['durum'] === $anahtar)>{{ $ad }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td style="padding:.3rem .5rem;text-align:right">
                                <button type="button" wire:click="maddeSil({{ $i }})" class="mehse-sil-dugme">✕</button>
                            </td>
                        </tr>
                    @endforeach
                </table>
            @endif
        </x-filament::section>

        {{-- 3. GEÇMİŞ KAYITLAR --}}
        @if ($this->gecmisKayitlar->isNotEmpty())
            <x-filament::section icon="heroicon-o-clock" icon-color="gray">
                <x-slot name="heading">Geçmiş DÖF Raporları</x-slot>
                <x-mehse.tablo-sar aranabilir arama-yer-tutucu="DÖF belge no, alan/bölge veya tarih ara...">
                <table class="mehse-tablo">
                    <tr>
                        <th class="mehse-th">Belge No</th>
                        <th class="mehse-th">Alan/Bölge</th>
                        <th class="mehse-th">Tarih</th>
                        <th class="mehse-th">Madde</th>
                        <th style="border-bottom:1px solid rgb(107 114 128 / .3)"></th>
                    </tr>
                    @foreach ($this->gecmisKayitlar as $k)
                        <tr>
                            <td class="mehse-td">
                                <div>{{ $k->belge_no }}</div>
                                @if ($k->relationLoaded('teblig') && $k->teblig)
                                    <div style="margin-top:.2rem">
                                        <x-filament::badge size="xs" :color="match ($k->teblig->status) { 'ACKNOWLEDGED' => 'success', 'DISPUTED' => 'danger', 'VIEWED' => 'info', default => 'warning' }">
                                            Tebliğ: {{ $k->teblig->kisaDurumEtiketi() }} ({{ $k->teblig->teblig_no }})
                                        </x-filament::badge>
                                    </div>
                                @endif
                            </td>
                            <td class="mehse-td">{{ $k->alan_bolge ?: '—' }}</td>
                            <td class="mehse-td">{{ $k->rapor_tarihi?->format('d.m.Y') }}</td>
                            <td class="mehse-td">{{ count($k->maddeler ?? []) }}</td>
                            <td style="padding:.35rem .5rem;text-align:right;white-space:nowrap">
                                <x-filament::button size="xs" color="gray" wire:click="gecmisPdf({{ $k->id }})">PDF</x-filament::button>
                                <x-filament::button size="xs" color="info" wire:click="gecmisWord({{ $k->id }})">Word</x-filament::button>
                                <x-filament::button size="xs" color="success" wire:click="gecmisWhatsapp({{ $k->id }})" title="İşverene WhatsApp ile gönder">📲 WhatsApp</x-filament::button>
                                <x-filament::button size="xs" color="danger" wire:click="gecmisSil({{ $k->id }})" wire:confirm="Bu DÖF kaydı kalıcı olarak silinsin mi?">Sil</x-filament::button>
                            </td>
                        </tr>
                    @endforeach
                </table>
                </x-mehse.tablo-sar>
            </x-filament::section>
        @endif

        @include('filament.components.hazir-raporlar')
    @else
        @include('filament.components.firma-sec-bos')
    @endif
</x-filament-panels::page>
