@php
    $analiz = $this->gereklilikAnalizi;
    $kategoriliMaruziyet = collect(\App\Support\SaglikGereklilikMotoru::MARUZIYETLER)->groupBy('kategori');
@endphp

<div style="display:flex;flex-direction:column;gap:1rem">
    {{-- 1. Maruziyet (19) & Özel Grup (6) Seçici --}}
    <x-filament::section icon="heroicon-o-beaker" icon-color="primary">
        <x-slot name="heading">Sağlık Gözetimi Gereklilik Motoru (19 Maruziyet + 6 Özel Grup → 17 Tetkik)</x-slot>
        <x-slot name="description">İşyerindeki maruziyetleri ve özel politika gruplarını seçin; İşe Giriş / Periyodik / Ayrılış tetkik matrisi, 40 yıl saklama uyarısı ve RG 20.01.2022/31725 dayanakları otomatik oluşsun.</x-slot>
        <x-slot name="afterHeader">
            <div style="display:flex;gap:.4rem;flex-wrap:wrap">
                <x-filament::button size="xs" color="gray" outlined wire:click="gereklilikSifirla">Seçimi Temizle</x-filament::button>
                <x-filament::button size="xs" color="danger" icon="heroicon-o-document-arrow-down" wire:click="gereklilikPdf">PDF</x-filament::button>
                <x-filament::button size="xs" color="info" icon="heroicon-o-document-text" wire:click="gereklilikWord">Word</x-filament::button>
                <x-filament::button size="xs" color="success" icon="heroicon-o-table-cells" wire:click="gereklilikExcel">Excel</x-filament::button>
            </div>
        </x-slot>

        {{-- 19 Maruziyet (Kategoriye Göre Gruplu) --}}
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:.85rem">
            @foreach ($kategoriliMaruziyet as $katAdi => $kalemler)
                <div style="border:1px solid rgb(107 114 128 / .25);border-radius:.65rem;padding:.75rem">
                    <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:rgb(107 114 128);margin-bottom:.45rem">{{ $katAdi }}</div>
                    <div style="display:flex;flex-direction:column;gap:.32rem">
                        @foreach ($kalemler as $mKod => $m)
                            @php $secili = in_array($mKod, $this->seciliMaruziyetler, true); @endphp
                            <label style="display:flex;align-items:flex-start;gap:.45rem;font-size:.79rem;cursor:pointer;padding:.2rem .3rem;border-radius:.35rem;background:{{ $secili ? 'rgb(37 99 235 / .1)' : 'transparent' }}">
                                <input type="checkbox" wire:click="maruziyetToggle('{{ $mKod }}')" @checked($secili) style="margin-top:.15rem">
                                <span>
                                    {{ $m['ad'] }}
                                    @if ($m['saklama_40_yil'])
                                        <span style="font-size:.68rem;font-weight:700;color:#dc2626;margin-left:.2rem">[40 Yıl]</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>

        {{-- 6 Özel Politika / Hassas Grup --}}
        <div style="margin-top:.9rem;border:1px solid rgb(245 158 11 / .35);border-radius:.65rem;padding:.75rem;background:rgb(245 158 11 / .05)">
            <div style="font-size:.76rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#b45309;margin-bottom:.45rem">Özel Politika / Hassas Gruplar (6 Grup)</div>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:.4rem">
                @foreach (\App\Support\SaglikGereklilikMotoru::OZEL_GRUPLAR as $gKod => $g)
                    @php $secili = in_array($gKod, $this->seciliOzelGruplar, true); @endphp
                    <label style="display:flex;align-items:flex-start;gap:.45rem;font-size:.79rem;cursor:pointer;padding:.25rem .35rem;border-radius:.35rem;background:{{ $secili ? 'rgb(217 119 6 / .14)' : 'transparent' }}">
                        <input type="checkbox" wire:click="ozelGrupToggle('{{ $gKod }}')" @checked($secili) style="margin-top:.15rem">
                        <span>
                            <strong>{{ $g['ad'] }}</strong>
                            @if ($g['periyot_ay'])
                                <span style="font-size:.7rem;color:#92400e">({{ $g['periyot_ay'] }} ay)</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
        </div>
    </x-filament::section>

    {{-- 2. Saklama Süresi (40 Yıl / 15 Yıl) & Özet Şeridi --}}
    @if ($analiz['saklama_yil'] >= 40)
        <div style="padding:.8rem 1rem;border-radius:.65rem;background:#fef2f2;border:1.5px solid #dc2626;color:#991b1b;font-size:.82rem">
            <strong>⚠️ 40 YIL SAKLAMA ZORUNLULUĞU:</strong> Seçilen maruziyet/grup (<strong>{{ implode(', ', $analiz['saklama_40_yil_sebepleri']) }}</strong>) nedeniyle sağlık gözetimi ve maruziyet kayıtları maruziyetin sona ermesinden itibaren <strong>en az 40 yıl</strong> süreyle saklanmalıdır.
        </div>
    @else
        <div style="padding:.7rem 1rem;border-radius:.65rem;background:#f0fdf4;border:1px solid #86efac;color:#166534;font-size:.82rem">
            <strong>📁 Standart Saklama Süresi:</strong> Kişisel sağlık dosyaları işten ayrılma tarihinden itibaren <strong>en az 15 yıl</strong> saklanır ·
            <strong>Etkin Genel Muayene Periyodu:</strong> {{ \App\Support\SaglikGereklilikMotoru::periyotEtiketi($analiz['etkin_muayene_ay']) }}
        </div>
    @endif

    {{-- 3. Önerilen Tıbbi Tetkikler Matrisi (İşe Giriş / Periyodik / Ayrılış) + Takibe Aktarma --}}
    <x-filament::section icon="heroicon-o-clipboard-document-check" icon-color="success">
        <x-slot name="heading">Önerilen Tıbbi Tetkik Matrisi ({{ count($analiz['tetkikler']) }} Tetkik)</x-slot>

        @if ($this->tibbiVeriGorebilirMi)
            <div style="display:flex;gap:.65rem;align-items:end;flex-wrap:wrap;margin-bottom:.85rem;padding:.65rem .8rem;border:1px solid rgb(107 114 128 / .25);border-radius:.6rem">
                <div style="flex:1;min-width:220px">
                    <label style="font-size:.75rem;font-weight:600;display:block;margin-bottom:.2rem">Önerilen Tetkikleri Takip Listesine Aktar</label>
                    <select wire:model="gereklilikCalisanId" style="{{ $girdi }}">
                        <option value="">Tüm Aktif Çalışanlar ({{ $this->calisanlar->count() }} kişi)</option>
                        @foreach ($this->calisanlar as $c)
                            <option value="{{ $c->id }}">{{ $c->ad_soyad }}{{ $c->gorev ? ' — '.$c->gorev : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <x-filament::button size="sm" color="success" icon="heroicon-o-arrow-right-circle" wire:click="gereklilikleriTakibeAktar">
                    Tek Tıkla Takibe Aktar
                </x-filament::button>
            </div>
        @endif

        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.8rem;min-width:760px">
                <thead>
                    <tr style="text-align:left;background:rgb(107 114 128 / .08)">
                        <th style="padding:.5rem">Tıbbi Tetkik Başlığı</th>
                        <th style="padding:.5rem;text-align:center">İşe Giriş</th>
                        <th style="padding:.5rem;text-align:center">Periyodik</th>
                        <th style="padding:.5rem;text-align:center">Ayrılış</th>
                        <th style="padding:.5rem">Önerilen Periyot</th>
                        <th style="padding:.5rem">Tetikleyen Maruziyet / Grup</th>
                        <th style="padding:.5rem">Mevzuat Dayanağı</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($analiz['tetkikler'] as $t)
                        <tr style="border-top:1px solid rgb(107 114 128 / .18)">
                            <td style="padding:.5rem">
                                <div style="font-weight:700">{{ $t['ad'] }}</div>
                                <div style="font-size:.72rem;color:rgb(107 114 128)">{{ $t['aciklama'] }}</div>
                            </td>
                            <td style="padding:.5rem;text-align:center;font-weight:700;color:{{ $t['ise_giris'] ? '#047857' : '#94a3b8' }}">{{ $t['ise_giris'] ? '✓ Zorunlu' : '—' }}</td>
                            <td style="padding:.5rem;text-align:center;font-weight:700;color:{{ $t['periyodik'] ? '#047857' : '#94a3b8' }}">{{ $t['periyodik'] ? '✓ Zorunlu' : '—' }}</td>
                            <td style="padding:.5rem;text-align:center;font-weight:700;color:{{ $t['ayrilis'] ? '#b45309' : '#94a3b8' }}">{{ $t['ayrilis'] ? '✓ Evet' : '—' }}</td>
                            <td style="padding:.5rem;white-space:nowrap;font-weight:600">{{ $t['periyot_etiket'] }}</td>
                            <td style="padding:.5rem;font-size:.75rem">{{ implode(', ', $t['kaynaklar']) }}</td>
                            <td style="padding:.5rem;font-size:.74rem;color:rgb(107 114 128)">{{ $t['dayanak'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($analiz['ozel_uyarilar'] !== [])
            <div style="margin-top:.85rem;padding:.7rem .9rem;border-radius:.6rem;background:rgb(245 158 11 / .08);border:1px solid rgb(245 158 11 / .35);font-size:.79rem">
                <div style="font-weight:700;color:#b45309;margin-bottom:.3rem">Özel Politika Grubu Uyarıları</div>
                <ul style="margin:0 0 0 1.1rem;padding:0">
                    @foreach ($analiz['ozel_uyarilar'] as $u)
                        <li>{{ $u }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p style="margin-top:.75rem;font-size:.75rem;color:rgb(107 114 128)">
            🔒 <strong>KVKK Hatırlatması:</strong> {{ $analiz['kvkk_notu'] }}
        </p>
    </x-filament::section>
</div>
