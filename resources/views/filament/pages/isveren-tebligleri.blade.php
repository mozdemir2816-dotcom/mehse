@php
    $durumSinif = [
        'DRAFT' => 'mehse-badge-bilgi',
        'SENT' => 'mehse-badge-orta',
        'VIEWED' => 'mehse-badge-yuksek',
        'ACKNOWLEDGED' => 'mehse-badge-dusuk',
        'DISPUTED' => 'mehse-badge-kritik',
    ];
@endphp

<x-filament-panels::page>
    <p class="mehse-bolum-aciklama">
        İşverene yapılan eksiklik, hayati tehlike veya termin bildirimlerini <strong>SHA-256 bütünlük özeti</strong>,
        gerçek IP, cihaz ve zaman damgasıyla değiştirilemez şekilde kayıt altına alın.
        Gönderilen tebliğler silinemez ve değiştirilemez (hatalı kayıt için <em>İptal / Düzeltme Tebliği</em> yayınlanır).
    </p>

    <div style="border:1px solid var(--mt-uyari-parlak, #FDE047);background:var(--mt-uyari-zemin, #FEF9C3);color:var(--mt-uyari-koyu, #854D0E);border-radius:10px;padding:10px 14px;font-size:13px;line-height:1.45">
        <strong>Yasal Bilgilendirme:</strong> Dijital tebliğ sistemi, noter veya İŞKUR onaylı fiziki <strong>Tespit ve Öneri Defterinin</strong> yasal olarak yerine geçmez; 6331 s. Kanun m.8 ve HMK m.199 kapsamında destekleyici güçlü elektronik bildirim &amp; tebellüğ ispat aracıdır.
    </div>

    @if (! $this->tabloHazirMi)
        <x-filament::section>
            <p style="font-size:14px;color:var(--mt-tehlike-koyu, #991B1B)">Tebliğ tabloları henüz oluşturulmamış. Yönetici komutu (<code>kurulum:tebligler</code>) çalıştırılmalıdır.</p>
        </x-filament::section>
    @else
        {{-- FİRMA SEÇİMİ & KPI ÖZET --}}
        <x-filament::section icon="heroicon-o-building-office-2" icon-color="primary">
            <x-slot name="heading">İşyeri Seçimi ve Tebliğ Özeti</x-slot>
            <div style="display:grid;grid-template-columns:minmax(240px,1.5fr) repeat(4,minmax(110px,1fr));gap:12px;align-items:end">
                <div>
                    <label class="mehse-etiket">Firma <span class="mehse-hata">*</span></label>
                    <select wire:model.live="firmaId" class="mehse-girdi">
                        <option value="">— Firma seçin —</option>
                        @foreach ($this->firmalar as $id => $ad)
                            <option value="{{ $id }}">{{ $ad }}</option>
                        @endforeach
                    </select>
                </div>
                @php $oz = $this->ozet; @endphp
                <div style="border:1px solid var(--mt-kenar, #E2E8F0);border-radius:10px;padding:10px 12px;background:var(--mt-yuzey, #FFFFFF)">
                    <div class="mehse-soluk">Taslak</div>
                    <div class="mehse-mono" style="font-size:20px;font-weight:700;color:var(--mt-vurgu-koyu, #1E40AF)">{{ $oz['taslak'] }}</div>
                </div>
                <div style="border:1px solid var(--mt-kenar, #E2E8F0);border-radius:10px;padding:10px 12px;background:var(--mt-yuzey, #FFFFFF)">
                    <div class="mehse-soluk">Onay Bekleyen</div>
                    <div class="mehse-mono" style="font-size:20px;font-weight:700;color:var(--mt-uyari-koyu, #854D0E)">{{ $oz['bekleyen'] }}</div>
                </div>
                <div style="border:1px solid var(--mt-kenar, #E2E8F0);border-radius:10px;padding:10px 12px;background:var(--mt-yuzey, #FFFFFF)">
                    <div class="mehse-soluk">Tebellüğ Edildi</div>
                    <div class="mehse-mono" style="font-size:20px;font-weight:700;color:var(--mt-basari-koyu, #166534)">{{ $oz['onayli'] }}</div>
                </div>
                <div style="border:1px solid var(--mt-kenar, #E2E8F0);border-radius:10px;padding:10px 12px;background:var(--mt-yuzey, #FFFFFF)">
                    <div class="mehse-soluk">İtiraz / Şerh</div>
                    <div class="mehse-mono" style="font-size:20px;font-weight:700;color:var(--mt-tehlike-koyu, #991B1B)">{{ $oz['itirazli'] }}</div>
                </div>
            </div>
        </x-filament::section>

        @if ($this->firma)
            {{-- YENİ TEBLİĞ OLUŞTURMA --}}
            <x-filament::section icon="heroicon-o-document-plus" icon-color="primary" collapsible>
                <x-slot name="heading">Yeni İşveren Tebliği Oluştur</x-slot>
                <x-slot name="description">Gönder ve Kilitle ile metin ve eklerin SHA-256 özeti alınır, düzenleme ve silme kapatılır. Hayati Tehlike tebliğlerinde işverenden 6 haneli OTP istenir.</x-slot>

                <div class="mehse-izgara">
                    <div>
                        <label class="mehse-etiket">Kategori <span class="mehse-hata">*</span></label>
                        <select wire:model="category" class="mehse-girdi">
                            @foreach ($this->izinliKategoriler as $k => $ad)
                                <option value="{{ $k }}">{{ $ad }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mehse-etiket">Termin Tarihi (Varsa)</label>
                        <input type="date" wire:model="dueDate" class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Muhatap (İşveren / Vekili)</label>
                        <input type="text" wire:model="receiverName" placeholder="Ad Soyad" class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Muhatap E-posta (Bildirim & OTP)</label>
                        <input type="email" wire:model="receiverEmail" placeholder="isveren@firma.com" class="mehse-girdi">
                    </div>
                    <div>
                        <label class="mehse-etiket">Muhatap Telefon (SMS / WhatsApp)</label>
                        <input type="text" wire:model="receiverPhone" placeholder="05XX XXX XX XX" class="mehse-girdi">
                    </div>
                </div>

                <div style="margin-top:12px">
                    <label class="mehse-etiket">Tebliğ Başlığı <span class="mehse-hata">*</span></label>
                    <input type="text" wire:model="tebligBaslik" placeholder="Örn: Yüksekte Çalışma Yaşam Hattı Eksikliği — Acil Durdurma ve Düzeltme Tebliği" class="mehse-girdi">
                    @error('tebligBaslik') <div class="mehse-hata" style="font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                </div>

                <div style="margin-top:12px">
                    <label class="mehse-etiket">Tebliğ Metni <span class="mehse-hata">*</span></label>
                    <textarea wire:model="tebligIcerik" rows="4" placeholder="Tespit edilen uygunsuzluk, yasal dayanak (6331 s. Kanun) ve giderilmesi gereken önlemleri açıkça yazınız..." class="mehse-girdi"></textarea>
                    @error('tebligIcerik') <div class="mehse-hata" style="font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                </div>

                <div style="margin-top:12px">
                    <label class="mehse-etiket">Kanıt Dosyaları (PDF, JPG, PNG, WEBP, DOCX, XLSX — Maks. 10 MB · Private Disk)</label>
                    <input type="file" wire:model="yeniEkler" multiple accept=".pdf,.jpg,.jpeg,.png,.webp,.docx,.xlsx" class="mehse-girdi" style="padding:8px">
                    @error('yeniEkler.*') <div class="mehse-hata" style="font-size:12px;margin-top:4px">{{ $message }}</div> @enderror
                </div>

                <div style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap">
                    <x-filament::button wire:click="taslakKaydet(true)" icon="heroicon-o-lock-closed" color="primary">
                        Gönder ve SHA-256 ile Kilitle
                    </x-filament::button>
                    <x-filament::button wire:click="taslakKaydet(false)" icon="heroicon-o-document-text" color="gray" outlined>
                        Taslak Olarak Kaydet
                    </x-filament::button>
                </div>
            </x-filament::section>

            {{-- İPTAL / DÜZELTME TEBLİĞİ FORMU (SİLME YASAĞI YERİNE) --}}
            @if ($duzeltmeKaynakId)
                <x-filament::section icon="heroicon-o-arrow-path" icon-color="warning">
                    <x-slot name="heading">İptal / Düzeltme Tebliği Yayınla</x-slot>
                    <x-slot name="description">Gönderilmiş tebliğler hukuken silinemez; yerine bağlı yeni bir Düzeltme Tebliği yayınlanır ve orijinal kayda CANCELLED logu işlenir.</x-slot>
                    <div>
                        <label class="mehse-etiket">Yeni Başlık <span class="mehse-hata">*</span></label>
                        <input type="text" wire:model="duzeltmeBaslik" class="mehse-girdi">
                    </div>
                    <div style="margin-top:10px">
                        <label class="mehse-etiket">İptal / Düzeltme Metni <span class="mehse-hata">*</span></label>
                        <textarea wire:model="duzeltmeIcerik" rows="3" placeholder="Önceki tebliğin hangi hususunun düzeltildiğini veya iptal edildiğini açıklayınız..." class="mehse-girdi"></textarea>
                    </div>
                    <div style="margin-top:12px;display:flex;gap:8px">
                        <x-filament::button wire:click="duzeltmeYayinla" color="primary" icon="heroicon-o-paper-airplane">Düzeltme Tebliğini Yayınla</x-filament::button>
                        <x-filament::button wire:click="$set('duzeltmeKaynakId', null)" color="gray" outlined>Vazgeç</x-filament::button>
                    </div>
                </x-filament::section>
            @endif

            {{-- TEBLİĞ LİSTESİ --}}
            <x-filament::section icon="heroicon-o-clipboard-document-list" icon-color="gray">
                <x-slot name="heading">Tebliğ Kayıtları ({{ $this->tebligler->count() }})</x-slot>
                @if ($this->tebligler->isEmpty())
                    <p style="font-size:13.5px;color:var(--mt-metin-soluk, #64748B)">Bu firma için henüz tebliğ kaydı oluşturulmadı.</p>
                @else
                    <div class="mehse-tablo-sarici">
                        <table class="mehse-tablo">
                            <thead>
                                <tr>
                                    <th class="mehse-th">Tebliğ No</th>
                                    <th class="mehse-th">Kategori &amp; Başlık</th>
                                    <th class="mehse-th">Durum</th>
                                    <th class="mehse-th">Gönderim / Tebellüğ (TRT)</th>
                                    <th class="mehse-th">İşlemler</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($this->tebligler as $t)
                                    <tr>
                                        <td class="mehse-td mehse-mono" style="font-weight:700;white-space:nowrap">
                                            {{ $t->teblig_no }}
                                            @if ($t->content_hash)
                                                <div style="font-size:10.5px;color:var(--mt-basari-koyu, #166534);font-weight:500" title="{{ $t->content_hash }}">SHA-256: {{ substr($t->content_hash, 0, 10) }}…</div>
                                            @endif
                                        </td>
                                        <td class="mehse-td">
                                            <span class="mehse-badge {{ $t->hayatiTehlikeMi() ? 'mehse-badge-kritik' : 'mehse-badge-bilgi' }}" style="margin-bottom:4px">{{ $t->kategoriEtiketi() }}</span>
                                            <div style="font-weight:600;color:var(--mt-metin-koyu, #0F172A)">{{ $t->title }}</div>
                                            @if ($t->due_date)
                                                <div style="font-size:12px;color:var(--mt-metin, #475569)">Termin: {{ $t->due_date->format('d.m.Y') }}</div>
                                            @endif
                                        </td>
                                        <td class="mehse-td">
                                            <span class="mehse-badge {{ $durumSinif[$t->status] ?? 'mehse-badge-bilgi' }}">{{ $t->durumEtiketi() }}</span>
                                            @if ($t->acknowledged_by_name)
                                                <div style="font-size:12px;color:var(--mt-basari-koyu, #166534);margin-top:4px">{{ $t->acknowledged_by_name }}</div>
                                            @endif
                                        </td>
                                        <td class="mehse-td" style="font-size:12.5px">
                                            <div><strong>Gönderim:</strong> {{ \App\Models\Teblig::trTarihSaat($t->sent_at) }}</div>
                                            <div><strong>Tebellüğ:</strong> {{ \App\Models\Teblig::trTarihSaat($t->acknowledged_at) }}</div>
                                        </td>
                                        <td class="mehse-td" style="white-space:nowrap">
                                            <div style="display:flex;gap:6px;flex-wrap:wrap">
                                                @if ($t->taslakMi())
                                                    <x-filament::button size="xs" color="gray" wire:click="taslakDuzenle({{ $t->id }})">Düzenle</x-filament::button>
                                                    <x-filament::button size="xs" color="primary" wire:click="gonderVeKilitle({{ $t->id }})" wire:confirm="Tebliğ gönderilip SHA-256 ile kilitlenecek; ardından değiştirilemez ve silinemez. Devam edilsin mi?">Gönder &amp; Kilitle</x-filament::button>
                                                    <x-filament::button size="xs" color="danger" outlined wire:click="taslakSil({{ $t->id }})" wire:confirm="Taslak silinsin mi?">Sil</x-filament::button>
                                                @else
                                                    <x-filament::button size="xs" color="gray" wire:click="detayAc({{ $t->id }})">İspat Günlüğü ({{ $t->loglar->count() }})</x-filament::button>
                                                    <x-filament::button size="xs" color="primary" icon="heroicon-o-document-arrow-down" wire:click="ispatPdfIndir({{ $t->id }})">PDF İndir</x-filament::button>
                                                    @if ($t->category === 'HAYATI_TEHLIKE')
                                                        <x-filament::button size="xs" color="danger" outlined icon="heroicon-o-exclamation-triangle" wire:click="csgbDilekcesiIndir({{ $t->id }})">ÇSGB Dilekçesi (m.8/2)</x-filament::button>
                                                    @endif
                                                    <x-filament::button size="xs" color="gray" wire:click="duzeltmeBaslat({{ $t->id }})">İptal / Düzeltme</x-filament::button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-filament::section>

            {{-- SEÇİLİ TEBLİĞİN DEĞİŞTİRİLEMEZ İSPAT GÜNLÜĞÜ VE EKLERİ --}}
            @if ($this->seciliTeblig)
                @php $st = $this->seciliTeblig; @endphp
                <x-filament::section icon="heroicon-o-finger-print" icon-color="success">
                    <x-slot name="heading">{{ $st->teblig_no }} — Değiştirilemez İspat Günlüğü &amp; Bütünlük Kanıtı</x-slot>
                    <x-slot name="description">
                        SHA-256: <span class="mehse-mono">{{ $st->content_hash ?: 'Taslak' }}</span>
                        @if ($st->butunlukDogrula())
                            · <span class="mehse-badge mehse-badge-dusuk">Bütünlük Doğrulandı</span>
                        @endif
                    </x-slot>

                    @if ($st->ekler->isNotEmpty())
                        <div style="margin-bottom:12px">
                            <div class="mehse-etiket-kucuk">Kanıt Ekleri (Private Disk)</div>
                            <div style="display:flex;gap:8px;flex-wrap:wrap">
                                @foreach ($st->ekler as $ek)
                                    <a href="{{ route('mehse.teblig-ek', $ek) }}" target="_blank" style="display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border:1px solid var(--mt-kenar-koyu, #CBD5E1);border-radius:8px;font-size:12.5px;text-decoration:none;color:var(--mt-vurgu, #1D4ED8);background:var(--mt-yuzey, #FFFFFF)">
                                        <span>📎 {{ $ek->file_name }}</span>
                                        <span class="mehse-mono" style="font-size:11px;color:var(--mt-metin-soluk, #64748B)">({{ substr($ek->file_hash, 0, 10) }}…)</span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="mehse-tablo-sarici">
                        <table class="mehse-tablo">
                            <thead>
                                <tr>
                                    <th class="mehse-th">Zaman (TRT / UTC+3)</th>
                                    <th class="mehse-th">Olay</th>
                                    <th class="mehse-th">Aktör</th>
                                    <th class="mehse-th">Gerçek IP</th>
                                    <th class="mehse-th">Tarayıcı / Kanıt Meta</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($st->loglar as $log)
                                    <tr>
                                        <td class="mehse-td mehse-mono" style="font-size:12px;white-space:nowrap">{{ \App\Models\Teblig::trTarihSaat($log->created_at) }}</td>
                                        <td class="mehse-td"><strong>{{ $log->olayEtiketi() }}</strong> <span class="mehse-mono" style="font-size:11px;color:var(--mt-metin-soluk, #64748B)">({{ $log->event_type }})</span></td>
                                        <td class="mehse-td">{{ $log->actor_name ?: '—' }}</td>
                                        <td class="mehse-td mehse-mono" style="font-size:12px">{{ $log->ip_address ?: '—' }}</td>
                                        <td class="mehse-td" style="font-size:12px;color:var(--mt-metin, #475569)">
                                            @if (! empty($log->metadata['otp_verified']))
                                                <span class="mehse-badge mehse-badge-dusuk">OTP Doğrulandı</span>
                                            @endif
                                            {{ \Illuminate\Support\Str::limit((string) ($log->user_agent ?: '—'), 90) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-filament::section>
            @endif
        @endif
    @endif
</x-filament-panels::page>
