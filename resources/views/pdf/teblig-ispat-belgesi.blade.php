@extends('pdf.layouts.kurumsal', [
    'belgeBaslik' => 'RESMÎ İSG TEBLİĞ VE TEBELLÜĞ BELGESİ',
    'belgeAltBaslik' => $firma?->unvan,
    'belgeNo' => $teblig->teblig_no,
    'revizyon' => '00',
    'yayinTarihi' => ($teblig->sent_at ?? $teblig->created_at)?->copy()->timezone('Europe/Istanbul')->format('d.m.Y') ?? now('Europe/Istanbul')->format('d.m.Y'),
    'firma' => $firma,
    'dayanak' => '6331 Sayılı İSG Kanunu m.8, İSG Hizmetleri Yönetmeliği m.7 ve HMK m.199 kapsamında elektronik bildirim & tebellüğ ispat kaydıdır.',
])

@section('ek_stil')
    .teblig-kutu { border: 1px solid #0F172A; padding: 8px 10px; margin-bottom: 8px; background: #FFFFFF; }
    .teblig-baslik { font-size: 11pt; font-weight: bold; color: #0F172A; margin: 0 0 6px 0; }
    .teblig-metin { font-size: 9pt; line-height: 1.5; white-space: pre-wrap; color: #0F172A; }
    .hash-kutu { border: 1px solid #93C5FD; background: #EFF6FF; padding: 6px 8px; margin-bottom: 8px; font-size: 7.5pt; page-break-inside: avoid; break-inside: avoid; }
    .hash-kod { font-family: "DejaVu Sans Mono", monospace; font-size: 7.4pt; word-break: break-all; color: #1E40AF; }
    .uyari-serh { border: 1px solid #FDE047; background: #FEF9C3; color: #854D0E; padding: 6px 8px; font-size: 7.6pt; margin: 8px 0; page-break-inside: avoid; break-inside: avoid; }
    .rozet { display: inline-block; padding: 2px 7px; border-radius: 10px; font-size: 7.5pt; font-weight: bold; }
    .rozet-hayati { background: #FEE2E2; color: #991B1B; border: 1px solid #FCA5A5; }
    .rozet-ok { background: #DCFCE7; color: #166534; border: 1px solid #86EFAC; }
    .rozet-bekliyor { background: #FEF9C3; color: #854D0E; border: 1px solid #FDE047; }
    .rozet-itiraz { background: #FFEDD5; color: #9A3412; border: 1px solid #FDBA74; }
@endsection

@section('icerik')
    <table class="kurumsal-tablo">
        <tr>
            <td class="e">Tebliğ Numarası</td>
            <td><strong>{{ $teblig->teblig_no }}</strong></td>
            <td class="e">Kategori</td>
            <td>
                <span class="rozet {{ $teblig->hayatiTehlikeMi() ? 'rozet-hayati' : 'rozet-bekliyor' }}">
                    {{ $teblig->kategoriEtiketi() }}
                </span>
            </td>
        </tr>
        <tr>
            <td class="e">Durum</td>
            <td>
                <span class="rozet {{ $teblig->status === 'ACKNOWLEDGED' ? 'rozet-ok' : ($teblig->status === 'DISPUTED' ? 'rozet-itiraz' : 'rozet-bekliyor') }}">
                    {{ $teblig->durumEtiketi() }}
                </span>
            </td>
            <td class="e">Termin Tarihi</td>
            <td>{{ $teblig->due_date?->format('d.m.Y') ?? 'Belirtilmedi' }}</td>
        </tr>
        <tr>
            <td class="e">Tebliğ Eden (İSG Prof.)</td>
            <td>{{ $teblig->gonderen?->name ?? '—' }}</td>
            <td class="e">Muhatap (İşveren / Vekili)</td>
            <td>{{ $teblig->receiver_name ?: ($firma?->isveren_ad ?: '—') }}{{ $teblig->receiver_email ? ' · '.$teblig->receiver_email : '' }}</td>
        </tr>
        <tr>
            <td class="e">Gönderim Zamanı</td>
            <td>{{ \App\Models\Teblig::trTarihSaat($teblig->sent_at) }}</td>
            <td class="e">Tebellüğ Zamanı</td>
            <td>{{ \App\Models\Teblig::trTarihSaat($teblig->acknowledged_at) }}@if ($teblig->acknowledged_by_name) ({{ $teblig->acknowledged_by_name }})@endif</td>
        </tr>
    </table>

    <div class="teblig-kutu">
        <div class="teblig-baslik">{{ $teblig->title }}</div>
        <div class="teblig-metin">{{ $teblig->content }}</div>
    </div>

    @if ($teblig->dispute_reason)
        <div class="teblig-kutu" style="border-color:#FDBA74;background:#FFEDD5">
            <div style="font-weight:bold;color:#9A3412;margin-bottom:3px">İşveren İtiraz / Şerh Metni</div>
            <div class="teblig-metin" style="color:#9A3412">{{ $teblig->dispute_reason }}</div>
        </div>
    @endif

    @if ($teblig->ekler->isNotEmpty())
        <table class="kurumsal-tablo">
            <thead>
                <tr>
                    <th style="width:6%">#</th>
                    <th style="width:36%">Kanıt / Ek Dosya Adı</th>
                    <th style="width:14%">Boyut</th>
                    <th style="width:44%">Dosya Bütünlük Özeti (SHA-256)</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($teblig->ekler as $i => $ek)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td>{{ $ek->file_name }}</td>
                        <td>{{ number_format($ek->file_size / 1024, 1, ',', '.') }} KB</td>
                        <td class="hash-kod">{{ $ek->file_hash }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="hash-kutu">
        <div>
            <strong>İçerik ve Ek Bütünlük Özeti (SHA-256):</strong>
            @if ($butunlukGecerli)
                <span class="rozet rozet-ok" style="margin-left:4px">DOĞRULANDI (DEĞİŞTİRİLMEMİŞ)</span>
            @endif
        </div>
        <div class="hash-kod" style="margin-top:3px">{{ $teblig->content_hash ?: 'Taslak — Gönderim anında kilitlenir' }}</div>
    </div>

    <table class="kurumsal-tablo">
        <thead>
            <tr>
                <th style="width:24%">Zaman Damgası (TRT / UTC+3)</th>
                <th style="width:24%">İşlem / Olay</th>
                <th style="width:18%">İşlemi Yapan</th>
                <th style="width:14%">IP Adresi</th>
                <th style="width:20%">Cihaz / Kanıt Detayı</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($teblig->loglar as $log)
                <tr>
                    <td>{{ \App\Models\Teblig::trTarihSaat($log->created_at) }}</td>
                    <td><strong>{{ $log->olayEtiketi() }}</strong><br><span style="font-size:7pt;color:#64748B">{{ $log->event_type }}</span></td>
                    <td>{{ $log->actor_name ?: '—' }}</td>
                    <td style="font-family:'DejaVu Sans Mono',monospace;font-size:7.5pt">{{ $log->ip_address ?: '—' }}</td>
                    <td style="font-size:7pt;color:#475569">
                        @if (! empty($log->metadata['otp_verified']))
                            <strong style="color:#166534">OTP Doğrulandı</strong><br>
                        @endif
                        {{ \Illuminate\Support\Str::limit((string) ($log->user_agent ?: '—'), 90) }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="uyari-serh">
        <strong>Yasal Bilgilendirme (6331 s. Kanun m.8 &amp; İSG Hizmetleri Yönetmeliği m.7):</strong>
        Bu elektronik kayıt ve çıktısı, noter veya Çalışma ve İş Kurumu İl Müdürlüğü onaylı fiziki <strong>Tespit ve Öneri Defterinin</strong> yasal olarak yerine geçmez; ancak zaman damgası, IP adresi, SHA-256 bütünlük özeti ve tebellüğ günlüğü ile destekleyici elektronik bildirim ve takip delili niteliğindedir.
    </div>

    @include('pdf.partials.resmi-imza-blogu', [
        'firma' => $firma,
        'uzmanAdi' => $teblig->gonderen?->name,
        'isverenAdi' => $teblig->acknowledged_by_name ?: $teblig->receiver_name,
        'hekimDahil' => false,
        'tarih' => ($teblig->acknowledged_at ?? $teblig->sent_at ?? now('UTC'))->copy()->timezone('Europe/Istanbul')->format('d.m.Y'),
    ])
@endsection
