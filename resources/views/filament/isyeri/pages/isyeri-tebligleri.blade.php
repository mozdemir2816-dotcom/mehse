<x-filament-panels::page>
    <div style="border:1px solid #BFDBFE;background:#EFF6FF;color:#1E40AF;border-radius:10px;padding:12px 16px;font-size:13.5px;line-height:1.5">
        <strong>Resmî İSG Tebliğ Kutusu ({{ $this->firma?->unvan }}):</strong>
        İSG uzmanınızın ilettiği eksiklik, hayati tehlike ve termin tebliğleri SHA-256 özetiyle kilitlidir.
        Tebliği açtığınızda görüntüleme zamanı, onayladığınızda ise tebellüğ zamanı ve IP kaydı oluşturulur.
    </div>

    @if ($this->acikTeblig)
        @php $t = $this->acikTeblig; @endphp
        <x-filament::section icon="heroicon-o-document-check" icon-color="{{ $t->hayatiTehlikeMi() ? 'danger' : 'primary' }}">
            <x-slot name="heading">{{ $t->teblig_no }} — {{ $t->title }}</x-slot>
            <x-slot name="description">
                {{ $t->kategoriEtiketi() }} · Gönderim: {{ \App\Models\Teblig::trTarihSaat($t->sent_at) }}
                @if ($t->due_date) · Termin: {{ $t->due_date->format('d.m.Y') }} @endif
            </x-slot>

            <div style="background:#F8FAFC;border:1px solid #E2E8F0;border-radius:8px;padding:14px 16px;white-space:pre-wrap;font-size:14px;line-height:1.6;color:#0F172A">{{ $t->content }}</div>

            <div style="margin-top:10px;font-size:12px;color:#475569;font-family:monospace;word-break:break-all">
                <strong>SHA-256 Bütünlük Özeti:</strong> {{ $t->content_hash }}
            </div>

            @if ($t->ekler->isNotEmpty())
                <div style="margin-top:12px;display:flex;gap:8px;flex-wrap:wrap">
                    @foreach ($t->ekler as $ek)
                        <a href="{{ route('mehse.teblig-ek', $ek) }}" target="_blank" style="display:inline-flex;align-items:center;gap:6px;padding:6px 10px;border:1px solid #CBD5E1;border-radius:8px;font-size:12.5px;text-decoration:none;color:#1D4ED8;background:#FFFFFF">
                            📎 {{ $ek->file_name }}
                        </a>
                    @endforeach
                </div>
            @endif

            @if (in_array($t->status, ['SENT', 'VIEWED'], true))
                <div style="margin-top:16px;padding:16px;border:1px solid {{ $t->hayatiTehlikeMi() ? '#FCA5A5' : '#CBD5E1' }};border-radius:10px;background:{{ $t->hayatiTehlikeMi() ? '#FEF2F2' : '#FFFFFF' }}">
                    <div style="font-weight:700;font-size:14px;color:#0F172A;margin-bottom:10px">Tebellüğ / Onay İşlemi</div>

                    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
                        <div>
                            <label style="display:block;font-size:13px;font-weight:500;color:#475569;margin-bottom:4px">Tebellüğ Eden Yetkili Ad Soyad <span style="color:#DC2626">*</span></label>
                            <input type="text" wire:model="onaylayanAd" style="width:100%;min-height:40px;padding:8px 12px;border-radius:8px;border:1px solid #CBD5E1">
                        </div>

                        @if ($t->hayatiTehlikeMi())
                            <div>
                                <label style="display:block;font-size:13px;font-weight:600;color:#991B1B;margin-bottom:4px">6 Haneli Doğrulama Kodu (OTP — Zorunlu) <span style="color:#DC2626">*</span></label>
                                <div style="display:flex;gap:8px">
                                    <input type="text" wire:model="otpKodu" maxlength="6" placeholder="123456" style="flex:1;min-height:40px;padding:8px 12px;border-radius:8px;border:1px solid #FCA5A5;font-family:monospace;letter-spacing:2px">
                                    <x-filament::button wire:click="otpIste({{ $t->id }})" color="danger" outlined>
                                        {{ $otpGonderildi ? 'Tekrar Gönder' : 'Kod Gönder' }}
                                    </x-filament::button>
                                </div>
                            </div>
                        @endif
                    </div>

                    <label style="display:flex;align-items:flex-start;gap:8px;margin-top:12px;font-size:13.5px;color:#0F172A;cursor:pointer">
                        <input type="checkbox" wire:model="onayKutusu" style="margin-top:3px">
                        <span><strong>Okudum, tebellüğ ettim ve yasal sorumlulukları anladım.</strong> (Onay anında tarih/saat, IP ve cihaz bilgim ispat günlüğüne kaydedilecektir.)</span>
                    </label>

                    <div style="margin-top:14px;display:flex;gap:10px;flex-wrap:wrap">
                        <x-filament::button wire:click="tebellugEt({{ $t->id }})" color="primary" icon="heroicon-o-check-badge">
                            Tebellüğ Et / Onayla
                        </x-filament::button>
                        <x-filament::button wire:click="$toggle('itirazFormuAcik')" color="gray" outlined>
                            İtiraz / Şerh Düş
                        </x-filament::button>
                        <x-filament::button wire:click="ispatPdfIndir({{ $t->id }})" color="gray" outlined icon="heroicon-o-document-arrow-down">
                            Tebliğ Belgesi (PDF)
                        </x-filament::button>
                    </div>

                    @if ($itirazFormuAcik)
                        <div style="margin-top:12px;padding-top:12px;border-top:1px solid #E2E8F0">
                            <label style="display:block;font-size:13px;font-weight:500;color:#9A3412;margin-bottom:4px">İtiraz / Şerh Gerekçeniz</label>
                            <textarea wire:model="itirazGerekce" rows="3" placeholder="Varsa şerh veya itiraz gerekçenizi yazınız..." style="width:100%;padding:8px 12px;border-radius:8px;border:1px solid #FDBA74"></textarea>
                            <div style="margin-top:8px">
                                <x-filament::button wire:click="itirazGonder({{ $t->id }})" color="warning">İtirazı Kaydet</x-filament::button>
                            </div>
                        </div>
                    @endif
                </div>
            @else
                <div style="margin-top:14px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;padding:12px 14px;border-radius:8px;border:1px solid #86EFAC;background:#DCFCE7;color:#166534;font-size:13.5px">
                    <div>
                        <strong>Durum: {{ $t->durumEtiketi() }}</strong>
                        @if ($t->acknowledged_at)
                            · {{ \App\Models\Teblig::trTarihSaat($t->acknowledged_at) }} ({{ $t->acknowledged_by_name }})
                        @endif
                    </div>
                    <x-filament::button wire:click="ispatPdfIndir({{ $t->id }})" color="primary" icon="heroicon-o-document-arrow-down">
                        Tebliğ ve Tebellüğ Belgesi (PDF)
                    </x-filament::button>
                </div>
            @endif
        </x-filament::section>
    @endif

    <x-filament::section icon="heroicon-o-inbox-stack" icon-color="primary">
        <x-slot name="heading">Gönderilen Tebliğler ({{ $this->tebligler->count() }})</x-slot>

        @if ($this->tebligler->isEmpty())
            <p style="font-size:14px;color:#64748B">Henüz firmanıza iletilmiş resmî tebliğ bulunmuyor.</p>
        @else
            <div style="overflow-x:auto">
                <table style="width:100%;border-collapse:collapse;font-size:13.5px">
                    <thead>
                        <tr style="background:#F1F5F9;text-align:left;color:#475569;font-size:12px;text-transform:uppercase">
                            <th style="padding:10px 12px;border-bottom:1px solid #E2E8F0">Tebliğ No</th>
                            <th style="padding:10px 12px;border-bottom:1px solid #E2E8F0">Kategori &amp; Başlık</th>
                            <th style="padding:10px 12px;border-bottom:1px solid #E2E8F0">Durum</th>
                            <th style="padding:10px 12px;border-bottom:1px solid #E2E8F0">Gönderim (TRT)</th>
                            <th style="padding:10px 12px;border-bottom:1px solid #E2E8F0">İşlem</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($this->tebligler as $t)
                            <tr style="border-bottom:1px solid #F1F5F9">
                                <td style="padding:10px 12px;font-family:monospace;font-weight:700">{{ $t->teblig_no }}</td>
                                <td style="padding:10px 12px">
                                    <div style="font-size:11.5px;font-weight:600;color:{{ $t->hayatiTehlikeMi() ? '#991B1B' : '#1E40AF' }}">{{ $t->kategoriEtiketi() }}</div>
                                    <div style="font-weight:600;color:#0F172A">{{ $t->title }}</div>
                                </td>
                                <td style="padding:10px 12px">{{ $t->durumEtiketi() }}</td>
                                <td style="padding:10px 12px;font-size:12.5px;color:#475569">{{ \App\Models\Teblig::trTarihSaat($t->sent_at) }}</td>
                                <td style="padding:10px 12px;white-space:nowrap">
                                    <div style="display:flex;gap:6px;flex-wrap:wrap">
                                        <x-filament::button size="xs" color="primary" wire:click="goruntule({{ $t->id }})">
                                            {{ in_array($t->status, ['SENT', 'VIEWED'], true) ? 'İncele & Onayla' : 'Görüntüle' }}
                                        </x-filament::button>
                                        <x-filament::button size="xs" color="gray" outlined icon="heroicon-o-document-arrow-down" wire:click="ispatPdfIndir({{ $t->id }})">
                                            PDF İndir
                                        </x-filament::button>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
