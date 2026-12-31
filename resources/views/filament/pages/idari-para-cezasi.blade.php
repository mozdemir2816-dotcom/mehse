@php
    $a = $this->analiz;
    $girdi = 'width:100%;padding:.42rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.82rem';
    $grupluMaddeler = collect(\App\Support\IpcAnalizMotoru::MADDELER)->groupBy('kategori');
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')

    <p class="mehse-bolum-aciklama">
        <strong>6331 sayılı Kanun m.26</strong> kapsamındaki <strong>8 kategori / 34 ceza maddesi</strong> üzerinden firmanın
        anlık İPC riskini, 3 ve 6 aylık katlanan ceza projeksiyonunu ve <em>"Önce Neyi Kapatmalı?"</em> öncelik listesini
        hesaplayın; işverene sunulacak PDF/Word/Excel raporu tek tıkla üretin.
    </p>

    {{-- Parametreler & Tarife Anahtarı --}}
    <x-filament::section icon="heroicon-o-adjustments-horizontal" icon-color="primary">
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.8rem;align-items:end">
            <div>
                <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Firma</label>
                <select wire:model.live="firmaId" style="{{ $girdi }}">
                    <option value="">— Firma seçin —</option>
                    @foreach ($this->firmalar as $id => $ad)
                        <option value="{{ $id }}">{{ $ad }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Tehlike Sınıfı</label>
                <select wire:model.live="tehlikeSinifi" style="{{ $girdi }}">
                    <option value="az_tehlikeli">Az Tehlikeli</option>
                    <option value="tehlikeli">Tehlikeli</option>
                    <option value="cok_tehlikeli">Çok Tehlikeli</option>
                </select>
            </div>
            <div>
                <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Çalışan Sayısı</label>
                <input type="number" min="1" max="50000" wire:model.live="calisanSayisi" style="{{ $girdi }}">
            </div>
            <div>
                <label style="font-size:.75rem;font-weight:700;display:block;margin-bottom:.2rem">Tarife Yılı (2026 / 2027 YDO)</label>
                <select wire:model.live="tarifeYili" style="{{ $girdi }}">
                    <option value="2026">2026 Resmi Tarifesi (1,00×)</option>
                    <option value="2027">2027 Tahmini (+%27,83 YDO)</option>
                </select>
            </div>
        </div>

        @if (! empty($otoTespitler))
            <div style="margin-top:.8rem;padding:.65rem .85rem;border-radius:.6rem;background:rgb(245 158 11 / .08);border:1px solid rgb(245 158 11 / .35);font-size:.78rem">
                <strong style="color:#b45309">⚡ MEHSE Kayıtlarından Otomatik Tespit Edilen Eksikler:</strong>
                <ul style="margin:.3rem 0 0 1.1rem;padding:0">
                    @foreach ($otoTespitler as $t)
                        <li>{{ $t }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </x-filament::section>

    {{-- 4 Finansal Projeksiyon KPI Kartı --}}
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:.75rem">
        <div style="border:1px solid #fecaca;border-radius:.75rem;padding:.9rem;background:#fef2f2">
            <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#991b1b">
                {{ $a['secili_sure_toplam_tl'] > $a['ilk_ay_toplam_tl'] ? 'Seçili Süre Toplam Risk' : 'İlk Tespit Toplam Risk' }}
            </div>
            <div style="font-size:1.5rem;font-weight:800;color:#b91c1c;margin-top:.15rem">{{ \App\Support\IpcAnalizMotoru::tl($a['secili_sure_toplam_tl']) }}</div>
            <div style="font-size:.71rem;color:#7f1d1d">%25 Peşin: {{ \App\Support\IpcAnalizMotoru::tl($a['pesin_secili_sure_tl']) }} · Çarpan {{ $a['kademeli_carpan'] }}×</div>
        </div>
        <div style="border:1px solid #fed7aa;border-radius:.75rem;padding:.9rem;background:#fff7ed">
            <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#9a3412">Aylık Tekrarlayan (Katlanan)</div>
            <div style="font-size:1.5rem;font-weight:800;color:#c2410c;margin-top:.15rem">{{ \App\Support\IpcAnalizMotoru::tl($a['aylik_tekrarlayan_tl']) }}</div>
            <div style="font-size:.71rem;color:#9a3412">Aykırılık sürdükçe her ay eklenir</div>
        </div>
        <div style="border:1px solid #fde68a;border-radius:.75rem;padding:.9rem;background:#fffbeb">
            <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#92400e">3 Aylık Projeksiyon</div>
            <div style="font-size:1.5rem;font-weight:800;color:#b45309;margin-top:.15rem">{{ \App\Support\IpcAnalizMotoru::tl($a['uc_aylik_toplam_tl']) }}</div>
            <div style="font-size:.71rem;color:#92400e">{{ $a['secili_sayisi'] }} seçili ihlal maddesi</div>
        </div>
        <div style="border:1px solid #f87171;border-radius:.75rem;padding:.9rem;background:#fef2f2">
            <div style="font-size:.72rem;font-weight:700;text-transform:uppercase;color:#7f1d1d">6 Aylık Projeksiyon</div>
            <div style="font-size:1.5rem;font-weight:800;color:#991b1b;margin-top:.15rem">{{ \App\Support\IpcAnalizMotoru::tl($a['alti_aylik_toplam_tl']) }}</div>
            <div style="font-size:.71rem;color:#7f1d1d">Tarife: {{ $a['tarife_yili'] }}{{ $a['tarife_yili'] >= 2027 ? ' (+%27,83 YDO)' : '' }}</div>
        </div>
    </div>

    {{-- Önce Neyi Kapatmalı? Öncelik Sırası --}}
    @if (! empty($a['once_neyi_kapatmali']))
        <x-filament::section icon="heroicon-o-fire" icon-color="danger">
            <x-slot name="heading">🔥 Önce Neyi Kapatmalı? — Öncelik Sıralaması ({{ count($a['once_neyi_kapatmali']) }} Madde)</x-slot>
            <x-slot name="afterHeader">
                <x-filament::button size="xs" color="gray" outlined wire:click="sifirla">Seçimi Temizle</x-filament::button>
            </x-slot>
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:.79rem;min-width:760px">
                    <thead>
                        <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                            <th style="padding:.45rem">#</th>
                            <th style="padding:.45rem">İhlal Maddesi</th>
                            <th style="padding:.45rem">Tekrar</th>
                            <th style="padding:.45rem;text-align:right">İlk Ay</th>
                            <th style="padding:.45rem;text-align:right">6 Aylık</th>
                            <th style="padding:.45rem">Hızlı Kapatma Aksiyonu</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($a['once_neyi_kapatmali'] as $i => $k)
                            <tr style="border-top:1px solid rgb(107 114 128 / .16)">
                                <td style="padding:.45rem;font-weight:800;color:#b91c1c">{{ $i + 1 }}</td>
                                <td style="padding:.45rem">
                                    <div style="font-weight:700">{{ $k['baslik'] }}</div>
                                    <div style="font-size:.71rem;color:rgb(107 114 128)">{{ $k['madde'] }}@if($k['kisi_basi']) · {{ $k['kisi_sayisi'] }} kişi @endif</div>
                                </td>
                                <td style="padding:.45rem">
                                    <span style="font-size:.71rem;font-weight:700;padding:.12rem .45rem;border-radius:999px;background:{{ $k['aylik'] ? '#fee2e2' : '#f1f5f9' }};color:{{ $k['aylik'] ? '#991b1b' : '#334155' }}">
                                        {{ $k['aylik'] ? 'Her Ay' : 'Tek Sefer' }}
                                    </span>
                                </td>
                                <td style="padding:.45rem;text-align:right;white-space:nowrap">{{ \App\Support\IpcAnalizMotoru::tl($k['ilk_ay_tl']) }}</td>
                                <td style="padding:.45rem;text-align:right;white-space:nowrap;font-weight:800;color:#991b1b">{{ \App\Support\IpcAnalizMotoru::tl($k['alti_ay_tl']) }}</td>
                                <td style="padding:.45rem;font-size:.75rem;color:rgb(107 114 128)">{{ $k['oneri'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p style="margin-top:.75rem;font-size:.75rem;color:#92400e">
                ⚖️ <strong>Hukuki Hatırlatma:</strong> {{ $a['itiraz_notu'] }}
            </p>
        </x-filament::section>
    @endif

    {{-- 8 Kategori × 34 Ceza Maddesi Seçici --}}
    <x-filament::section icon="heroicon-o-list-bullet" icon-color="gray">
        <x-slot name="heading">6331 m.26 Ceza Maddeleri Kataloğu (8 Kategori · 34 Madde)</x-slot>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:.85rem">
            @foreach (\App\Support\IpcAnalizMotoru::KATEGORILER as $katKod => $katAd)
                <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.65rem;padding:.75rem">
                    <div style="font-size:.76rem;font-weight:800;color:#991b1b;margin-bottom:.45rem">{{ $katAd }}</div>
                    <div style="display:flex;flex-direction:column;gap:.4rem">
                        @foreach ($grupluMaddeler->get($katKod, collect()) as $mKod => $m)
                            @php $secili = in_array($mKod, $this->seciliMaddeler, true); @endphp
                            <div style="padding:.35rem .45rem;border-radius:.45rem;border:1px solid {{ $secili ? '#fca5a5' : 'rgb(107 114 128 / .15)' }};background:{{ $secili ? 'rgb(220 38 38 / .06)' : 'transparent' }}">
                                <label style="display:flex;align-items:flex-start;gap:.45rem;cursor:pointer;font-size:.78rem">
                                    <input type="checkbox" wire:click="maddeToggle('{{ $mKod }}')" @checked($secili) style="margin-top:.15rem">
                                    <span style="flex:1">
                                        <strong>{{ $m['baslik'] }}</strong>
                                        <span style="display:block;font-size:.7rem;color:rgb(107 114 128)">
                                            {{ $m['madde'] }} · {{ $m['aylik'] ? 'Aylık tekrarlar' : 'Tek sefer' }}{{ $m['kisi_basi'] ? ' · Kişi başı' : '' }}{{ $m['carpan_istisnasi'] ? ' · Sabit/istisna' : '' }}
                                        </span>
                                    </span>
                                </label>
                                @if ($secili && ($m['kisi_basi'] || $m['aylik']))
                                    <div style="margin-top:.35rem;padding-left:1.35rem;display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;font-size:.74rem">
                                        @if ($m['kisi_basi'])
                                            <span style="display:inline-flex;align-items:center;gap:.3rem">
                                                <span>Etkilenen kişi:</span>
                                                <input type="number" min="1" max="50000" wire:model.live="kisiSayilari.{{ $mKod }}" style="width:72px;padding:.2rem .4rem;border:1px solid #cbd5e1;border-radius:.35rem;font-size:.76rem">
                                            </span>
                                        @endif
                                        @if ($m['aylik'])
                                            <span style="display:inline-flex;align-items:center;gap:.3rem">
                                                <span>Devam eden ay:</span>
                                                <input type="number" min="1" max="36" wire:model.live="aySayilari.{{ $mKod }}" style="width:64px;padding:.2rem .4rem;border:1px solid #cbd5e1;border-radius:.35rem;font-size:.76rem">
                                            </span>
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </x-filament::section>
</x-filament-panels::page>
