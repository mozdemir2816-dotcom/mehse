@php
    $kutu = 'border:1px solid rgb(107 114 128 / .25);border-radius:.75rem;padding:.75rem';
    $girdi = 'width:100%;padding:.4rem .6rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .35);background:transparent;font-size:.8rem';
    $btn = 'padding:.32rem .55rem;border-radius:.45rem;border:1px solid rgb(107 114 128 / .3);font-size:.76rem;background:transparent;cursor:pointer;white-space:nowrap';
@endphp

<x-filament-panels::page>
    @include('filament.pages.partials.acil-slate-stil')
    <div style="display:flex;gap:.75rem;align-items:flex-end;flex-wrap:wrap">
        <div style="flex:1;min-width:260px;max-width:560px">
            <label class="mehse-etiket">Firma</label>
            <select wire:model.live="firmaId" style="{{ $girdi }}">
                <option value="">Firma seçin...</option>
                @foreach ($this->firmalar as $id => $unvan)<option value="{{ $id }}">{{ $unvan }}</option>@endforeach
            </select>
        </div>
    </div>

    @if ($this->firma)
        {{-- Firma başına kayıtlı tasarımlar: aç / sil / yeni --}}
        <div style="{{ $kutu }};display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
            <button type="button" wire:click="yeni" style="{{ $btn }};{{ ! $tasarimId ? 'background:#2563eb;color:#fff;border-color:#2563eb;font-weight:700' : '' }}">
                + Yeni Tasarım
            </button>

            @forelse ($this->tasarimlar as $t)
                <div style="display:flex;align-items:center;gap:.3rem;border:1px solid rgb(107 114 128 / .25);border-radius:.5rem;padding:.25rem .4rem;{{ $tasarimId === $t->id ? 'background:#eff6ff;border-color:#2563eb' : '' }}">
                    @if ($this->gorselUrl($t))
                        <img src="{{ $this->gorselUrl($t) }}" alt="" style="width:28px;height:28px;object-fit:contain;border-radius:.25rem;border:1px solid rgb(107 114 128 / .25)">
                    @endif
                    <button type="button" wire:click="ac({{ $t->id }})" style="background:none;border:none;cursor:pointer;font-size:.76rem;font-weight:{{ $tasarimId === $t->id ? '700' : '500' }}">
                        {{ $t->baslik }}
                    </button>
                    <button type="button" wire:click="svgIndir({{ $t->id }})" style="{{ $btn }};padding:.15rem .4rem;font-size:.75rem" title="Gerçek vektör SVG (baskıya hazır)">SVG</button>
                    <button type="button" wire:click="pdfIndir({{ $t->id }}, 'a4')" style="{{ $btn }};padding:.15rem .4rem;font-size:.75rem" title="A4 PDF">A4</button>
                    <button type="button" wire:click="pdfIndir({{ $t->id }}, 'a3')" style="{{ $btn }};padding:.15rem .4rem;font-size:.75rem" title="A3 büyük baskı PDF">A3</button>
                    <button type="button" wire:click="pngIndir({{ $t->id }})" style="{{ $btn }};padding:.15rem .4rem;font-size:.75rem;color:#15803d;border-color:rgb(21 128 61 / .35)" title="WhatsApp / ekran için PNG">PNG</button>
                    <button type="button" wire:click="baskiListesineEkle({{ $t->id }})" style="{{ $btn }};padding:.15rem .4rem;font-size:.75rem;color:#1d4ed8;border-color:rgb(29 78 216 / .35)" title="Çoklu A4 Baskı Listesine Ekle">+ Liste</button>
                    <button type="button" wire:click="sil({{ $t->id }})" wire:confirm="'{{ $t->baslik }}' silinsin mi?" style="background:none;border:none;cursor:pointer;color:#dc2626;font-size:.76rem" title="Sil">✕</button>
                </div>
            @empty
                <span style="font-size:.76rem;color:rgb(107 114 128)">Bu firma için henüz kayıtlı tabela tasarımı yok.</span>
            @endforelse

            @if ($tasarimId)
                <button type="button" wire:click="whatsapp" style="{{ $btn }};margin-left:auto;background:#15803d;color:#fff;border-color:#15803d;font-weight:700"
                    title="Açık tasarımın 30 gün geçerli baskı PDF bağlantısı — işverenin telefonu yoksa WhatsApp'ta alıcıyı (ör. tabelacı) siz seçersiniz">📲 WhatsApp ile Paylaş</button>
            @endif
        </div>

        {{-- Risk analizi ve saha bulgularından türetilen levha önerileri --}}
        <div style="{{ $kutu }}">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                <div style="font-weight:700;font-size:.85rem">Risk Analizi & Saha Bulgularından Önerilen Levhalar ({{ count($this->oneriler) }})</div>
                @if ($this->oneriler)
                    <div style="display:flex;gap:.35rem;align-items:center">
                        <span style="font-size:.75rem;font-weight:700">⚡ Önerilen Tüm Levhaları Otomatik Paketle (ZIP):</span>
                        <button type="button" wire:click="oneriPaketi('a4')" wire:loading.attr="disabled" wire:target="oneriPaketi" style="{{ $btn }};background:#b45309;color:#fff;border-color:#b45309;font-weight:700">A4</button>
                        <button type="button" wire:click="oneriPaketi('a3')" wire:loading.attr="disabled" wire:target="oneriPaketi" style="{{ $btn }};background:#b45309;color:#fff;border-color:#b45309;font-weight:700">A3</button>
                        <span wire:loading wire:target="oneriPaketi" style="font-size:.75rem;color:#b45309">Hazırlanıyor…</span>
                    </div>
                @endif
            </div>
            <div style="font-size:.75rem;color:rgb(107 114 128);margin:.15rem 0 .6rem">
                Firmanın son risk değerlendirmesindeki açık maddeler ve açık saha bulguları taranır; tehlikeye uygun ikaz / yasak / emredici levha şablonu hazır gelir.
                Sinyal sözcüğü en yüksek risk düzeyine göre seçilir (Tehlike · Uyarı · Dikkat).
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:.6rem">
            @forelse ($this->oneriler as $o)
                <div style="display:flex;gap:.6rem;border:1px solid {{ $oneri === $o['anahtar'] ? '#2563eb' : 'rgb(107 114 128 / .25)' }};border-radius:.75rem;padding:.55rem;background:#fff">
                    <img src="data:image/svg+xml;base64,{{ base64_encode(\App\Support\TabelaSvgUretici::svg($o['tasarim'])) }}" alt="" style="width:72px;height:auto;flex-shrink:0;align-self:flex-start">
                    <div style="min-width:0;flex:1">
                        <div style="font-weight:700;font-size:.78rem">{{ $o['etiket'] }}</div>
                        <div style="display:flex;gap:.3rem;margin:.15rem 0;flex-wrap:wrap">
                            <span style="font-size:.68rem;font-weight:700;padding:1px 6px;border-radius:9999px;color:#fff;background:{{ $o['seviye'] === 'yuksek' ? '#dc2626' : ($o['seviye'] === 'orta' ? '#b45309' : '#64748b') }}">
                                {{ $o['tasarim']['signalTr'] }}
                            </span>
                            <span style="font-size:.68rem;color:rgb(107 114 128)">{{ $o['sayi'] }} kayıt</span>
                        </div>
                        <ul style="font-size:.68rem;color:rgb(107 114 128);margin:0;padding-left:.9rem">
                            @foreach ($o['kaynaklar'] as $k)<li>{{ $k }}</li>@endforeach
                        </ul>
                        <button type="button" wire:click="oneriyiAc('{{ $o['anahtar'] }}')" style="{{ $btn }};margin-top:.35rem;background:#2563eb;color:#fff;border-color:#2563eb;font-weight:700">Tasarla</button>
                    </div>
                </div>
            @empty
                <span style="font-size:.76rem;color:rgb(107 114 128)">Önerilecek levha bulunamadı — firmanın risk değerlendirmesinde ya da açık saha bulgularında tanınan bir tehlike (elektrik, yüksekte çalışma, kimyasal, yangın vb.) yok.</span>
            @endforelse
            </div>
        </div>

        {{-- 6 HAZIR SEKTÖR LEVHA SETİ + BASKI LİSTESİ (1/2/4/8/16 ÇOKLU A4 DİZİM) + RAL REHBERİ --}}
        <div style="{{ $kutu }};display:flex;flex-direction:column;gap:.65rem">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                <div>
                    <div style="font-weight:700;font-size:.85rem">6 Hazır Sektör Levha Seti & Çoklu A4 Etiket Baskısı (80 Piktogram · ISO 7010 · GHS · ADR)</div>
                    <div style="font-size:.73rem;color:rgb(107 114 128)">Tek tıkla alanınıza uygun seti Baskı Listesi'ne ekleyin; 1/2/4/8/16'lı kesim çizgili A4 PDF veya A3/A4 ZIP indirin.</div>
                </div>
                <button type="button" wire:click="$toggle('ralRehberAcik')" style="{{ $btn }};font-weight:700">
                    🎨 {{ $ralRehberAcik ? 'RAL Renk Rehberini Gizle' : 'Mevzuat & RAL Renk Rehberi' }}
                </button>
            </div>

            @if ($ralRehberAcik)
                <div style="border:1px solid rgb(107 114 128 / .22);border-radius:.6rem;padding:.55rem;background:rgb(248 250 252 / .85);overflow-x:auto">
                    <table style="width:100%;border-collapse:collapse;font-size:.73rem">
                        <thead>
                            <tr style="text-align:left;border-bottom:1px solid rgb(107 114 128 / .2);color:rgb(71 85 105)">
                                <th style="padding:.3rem .45rem">Kategori</th>
                                <th style="padding:.3rem .45rem">Standart Renk</th>
                                <th style="padding:.3rem .45rem">RAL / Kod</th>
                                <th style="padding:.3rem .45rem">Geometri</th>
                                <th style="padding:.3rem .45rem">Yönetmelik Ek-2 Kuralı</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->ralRehberi as $r)
                                <tr style="border-bottom:1px solid rgb(107 114 128 / .12)">
                                    <td style="padding:.3rem .45rem;font-weight:700">{{ $r['kategori'] }}</td>
                                    <td style="padding:.3rem .45rem">
                                        <span style="display:inline-block;width:11px;height:11px;border-radius:3px;background:{{ $r['hex'] }};vertical-align:middle;margin-right:4px;border:1px solid #111"></span>
                                        {{ $r['renk'] }}
                                    </td>
                                    <td style="padding:.3rem .45rem;font-family:ui-monospace,monospace;font-weight:700">{{ $r['ral'] }} ({{ $r['hex'] }})</td>
                                    <td style="padding:.3rem .45rem">{{ $r['sekil'] }}</td>
                                    <td style="padding:.3rem .45rem;color:rgb(71 85 105)">{{ $r['kural'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(230px,1fr));gap:.5rem">
                @foreach ($this->sektorPaketleri as $pKod => $paket)
                    <div style="border:1px solid rgb(107 114 128 / .22);border-radius:.65rem;padding:.55rem;display:flex;flex-direction:column;gap:.35rem;background:#fff">
                        <div style="display:flex;align-items:center;justify-content:space-between;gap:.3rem">
                            <span style="font-weight:800;font-size:.79rem">{{ $paket['ikon'] }} {{ $paket['ad'] }}</span>
                            <span style="font-size:.68rem;font-weight:700;padding:1px 6px;border-radius:9999px;background:rgb(15 118 110 / .1);color:rgb(15 118 110)">{{ count($paket['levhalar']) }} levha</span>
                        </div>
                        <div style="font-size:.7rem;color:rgb(107 114 128);line-height:1.35">{{ $paket['aciklama'] }}</div>
                        <div style="display:flex;gap:.3rem;flex-wrap:wrap;margin-top:auto;padding-top:.2rem">
                            <button type="button" wire:click="sektorPaketiniListeyeEkle('{{ $pKod }}')" style="{{ $btn }};background:#2563eb;color:#fff;border-color:#2563eb;font-weight:700;font-size:.71rem">+ Listeye Ekle</button>
                            <button type="button" wire:click="sektorPaketiZip('{{ $pKod }}', 'a4')" style="{{ $btn }};font-size:.71rem">ZIP A4</button>
                            <button type="button" wire:click="sektorPaketiZip('{{ $pKod }}', 'a3')" style="{{ $btn }};font-size:.71rem">ZIP A3</button>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- ÇOKLU A4 BASKI LİSTESİ (1/2/4/8/16 DİZİM + KESİM ÇİZGİLERİ) --}}
            <div style="border:1.5px solid {{ count($baskiListesi) > 0 ? '#2563eb' : 'rgb(107 114 128 / .22)' }};border-radius:.65rem;padding:.6rem;background:{{ count($baskiListesi) > 0 ? 'rgb(37 99 235 / .04)' : 'transparent' }}">
                <div style="display:flex;justify-content:space-between;align-items:center;gap:.5rem;flex-wrap:wrap">
                    <div style="font-weight:800;font-size:.8rem">
                        🖨 Baskı Listesi ({{ collect($baskiListesi)->sum('adet') }} adet / {{ count($baskiListesi) }} çeşit levha)
                    </div>
                    <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap;font-size:.73rem">
                        <label style="display:flex;align-items:center;gap:.25rem">
                            <span>Dizim:</span>
                            <select wire:model.live="cokluSayfaBasi" style="padding:.2rem .4rem;border-radius:.35rem;border:1px solid rgb(107 114 128 / .35);font-size:.73rem;font-weight:700">
                                <option value="1">1 / sayfa (A4)</option>
                                <option value="2">2 / sayfa (A5)</option>
                                <option value="4">4 / sayfa (A6)</option>
                                <option value="8">8 / sayfa (A7)</option>
                                <option value="16">16 / sayfa (A8 Etiket)</option>
                            </select>
                        </label>
                        <label style="display:flex;align-items:center;gap:.25rem">
                            <span>Kenar:</span>
                            <select wire:model.live="cokluKenarMm" style="padding:.2rem .4rem;border-radius:.35rem;border:1px solid rgb(107 114 128 / .35);font-size:.73rem">
                                <option value="0">0 mm</option>
                                <option value="5">5 mm</option>
                                <option value="10">10 mm</option>
                            </select>
                        </label>
                        <label style="display:flex;align-items:center;gap:.25rem;cursor:pointer">
                            <input type="checkbox" wire:model.live="cokluKesimCizgisi">
                            <span>Kesim çizgisi</span>
                        </label>
                        @if (count($baskiListesi) > 0)
                            <button type="button" wire:click="baskiListesiPdf" style="{{ $btn }};background:#15803d;color:#fff;border-color:#15803d;font-weight:700">
                                ⬇ Çoklu A4 PDF İndir
                            </button>
                            <button type="button" wire:click="baskiListesiTemizle" style="{{ $btn }};color:#dc2626;border-color:rgb(220 38 38 / .3)">
                                Temizle
                            </button>
                        @endif
                    </div>
                </div>

                @if (count($baskiListesi) > 0)
                    <div style="display:flex;flex-wrap:wrap;gap:.35rem;margin-top:.5rem">
                        @foreach ($baskiListesi as $idx => $kalem)
                            <div style="display:flex;align-items:center;gap:.3rem;border:1px solid rgb(107 114 128 / .25);border-radius:.45rem;padding:.2rem .45rem;background:#fff;font-size:.73rem">
                                <span style="font-family:ui-monospace,monospace;font-size:.66rem;color:#64748b">{{ $kalem['kod'] }}</span>
                                <strong>{{ $kalem['baslik'] }}</strong>
                                <input type="number" min="1" max="32" value="{{ $kalem['adet'] }}" wire:change="baskiAdetGuncelle({{ $idx }}, $event.target.value)"
                                    style="width:44px;padding:.1rem .25rem;border:1px solid rgb(107 114 128 / .35);border-radius:.3rem;font-size:.72rem;text-align:center">
                                <button type="button" wire:click="baskiKalemSil({{ $idx }})" style="background:none;border:none;color:#dc2626;cursor:pointer;font-weight:700" title="Kaldır">✕</button>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div style="font-size:.72rem;color:rgb(107 114 128);margin-top:.3rem">
                        Yukarıdaki kayıtlı tasarımlardan <strong>+ Liste</strong> veya hazır sektör setlerinden <strong>+ Listeye Ekle</strong> butonuna basarak çoklu baskı kuyruğu oluşturabilirsiniz.
                    </div>
                @endif
            </div>
        </div>
        {{-- Editör: yalıtılmış iframe (kendi Tailwind CDN teması). Kaydet butonu postMessage ile gönderir, kaydet()'e gider. --}}
        <div wire:ignore wire:key="tabela-{{ $this->firma->id }}-{{ $tasarimId ?? ($oneri ? 'o-'.$oneri : 'yeni') }}"
            x-data="{
                kaydediliyor: false,
                mesaj(e) {
                    if (e.source !== this.$refs.cerceve.contentWindow) { return; }
                    const m = e.data || {};
                    if (m.tip === 'kaydet') {
                        this.kaydediliyor = true;
                        this.$wire.kaydet(m.baslik, m.veri, m.png).then(() => { this.kaydediliyor = false; });
                    }
                    if (m.tip === 'cevir') {
                        this.$wire.cevir(m.baslik, m.aciklama, m.sinyal).then((s) => {
                            this.$refs.cerceve.contentWindow.postMessage({ tip: 'ceviri', ...(s || { hata: 'Çeviri alınamadı' }) }, '*');
                        });
                    }
                },
            }"
            x-on:message.window="mesaj($event)">
            <div style="font-size:.75rem;color:rgb(107 114 128);margin-bottom:.3rem">
                Tasarımı bitirince <strong>"mehse'ye Kaydet"</strong> düğmesine basın.
                <span x-show="kaydediliyor" style="color:#2563eb;font-weight:600">· Kaydediliyor…</span>
            </div>
            <iframe x-ref="cerceve" title="Tabela / Güvenlik Levhası Tasarım Atölyesi" srcdoc="{{ $this->editorHtml }}"
                style="width:100%;height:calc(100vh - 320px);min-height:640px;border:1px solid rgb(107 114 128 / .3);border-radius:.75rem;background:#fff"></iframe>
        </div>
    @endif
</x-filament-panels::page>
