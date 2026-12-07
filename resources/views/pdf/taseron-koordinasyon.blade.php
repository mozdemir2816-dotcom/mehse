<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<style>
    * { font-family: "DejaVu Sans", sans-serif; box-sizing: border-box; }
    @page { margin: 24px 28px; }
    body { margin: 0; color: #0f172a; font-size: 9px; line-height: 1.45; }
    h1 { font-size: 13px; text-align: center; margin: 0 0 2px; }
    .alt { text-align: center; font-size: 8px; color: #475569; margin-bottom: 12px; }
    h2 { font-size: 10px; color: #0f766e; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; margin: 12px 0 6px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    th, td { border: 1px solid #94a3b8; padding: 4px 6px; vertical-align: top; }
    th { background: #e2e8f0; text-align: left; font-size: 8px; }
    td.lbl { background: #f1f5f9; font-weight: bold; width: 22%; }
    .imza td { width: 25%; height: 64px; text-align: center; vertical-align: top; font-size: 8px; }
</style>
</head>
<body>
@include('pdf.partials.mehse-antet-serit')
@include('pdf.partials.belge-no', ['belgeNo' => \App\Support\BelgeNo::uret('TSK', now(), $firma?->id), 'firma' => $firma])
<h1>ASIL İŞVEREN – ALT İŞVEREN İSG KOORDİNASYON TOPLANTISI TUTANAĞI</h1>
<div class="alt">6331 Sayılı İş Sağlığı ve Güvenliği Kanunu m.22/2 ve m.23 · Alt İşverenlik Yönetmeliği</div>

<table>
    <tr><td class="lbl">Asıl İşveren Unvanı</td><td><strong>{{ $firma->unvan }}</strong></td><td class="lbl">Toplantı Tarihi</td><td>{{ $tarih }}</td></tr>
    <tr><td class="lbl">SGK Sicil / NACE</td><td>{{ $firma->sgk_sicil_no ?: '—' }} / {{ $firma->nace_kodu ?: '—' }}</td><td class="lbl">İGU / İşyeri Hekimi</td><td>{{ $firma->igu?->ad_soyad ?: '—' }} / {{ $firma->isyeriHekimi?->ad_soyad ?: '—' }}</td></tr>
</table>

<h2>1. Katılımcı Alt İşveren / Taşeron Firmalar ve Evrak Uygunluğu</h2>
<table>
    <thead>
        <tr>
            <th style="width:20px">#</th>
            <th>Alt İşveren / Taşeron</th>
            <th>Faaliyet Konusu</th>
            <th style="width:45px">Çalışan</th>
            <th>Tespit Edilen Eksikler / Aksiyonlar</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($taseronlar as $i => $ts)
            @php $eksikler = $ts->eksikler(); @endphp
            <tr>
                <td>{{ $i + 1 }}</td>
                <td><strong>{{ $ts->unvan }}</strong></td>
                <td>{{ $ts->faaliyet ?: '—' }}</td>
                <td style="text-align:center">{{ $ts->calisanlar->count() }}</td>
                <td style="color:{{ $eksikler ? '#991b1b' : '#166534' }}">{{ $eksikler ? implode('; ', array_slice($eksikler, 0, 5)) : 'Tüm zorunlu evraklar uygun' }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="text-align:center;color:#64748b">Aktif alt işveren kaydı bulunmuyor.</td></tr>
        @endforelse
    </tbody>
</table>

<h2>2. Ortak Çalışma Alanı İSG Koordinasyon Kararları (6331 m.23)</h2>
<ol style="margin:0;padding-left:16px">
    <li>Aynı çalışma alanını paylaşan asıl işveren ve alt işverenler risk değerlendirmeleri, acil durum planları ve saha tehlikeleri konusunda bilgi paylaşımı yapar ve önlemleri koordine eder.</li>
    <li>Alt işveren çalışanları sahaya girmeden önce SGK işe giriş bildirgesi, temel İSG eğitimi, EK-2 sağlık raporu, MYK/mesleki yeterlilik belgesi ve KKD zimmet tutanakları asıl işverene ibraz edilir.</li>
    <li>Yüksekte çalışma, sıcak iş, kapalı alan, kazı ve elektrik/LOTO işleri asıl işverenin yazılı Çalışma İzni (PTW) onayı olmadan başlatılmaz.</li>
    <li>EK-III periyodik muayenesi bulunmayan veya "Uygun Değil / KULLANILAMAZ" raporu olan iş ekipmanları sahada kullanılmaz.</li>
    <li>Meydana gelen iş kazaları ve ramak kala olaylar derhal asıl işveren İSG birimine bildirilir; yasal 3 iş günü içinde SGK bildirimi tamamlanır.</li>
    <li>6 aydan fazla süren ve toplam çalışan sayısı 50'yi aşan işyerlerinde ortak İSG Kurulu koordinasyonu (6331 m.22/2) işletilir.</li>
</ol>

<h2>3. Toplantı Onay ve İmzaları</h2>
<table class="imza">
    <tr>
        <td><strong>Asıl İşveren / Vekili</strong><br>{{ $firma->isveren_vekili ?: $firma->isveren_ad }}</td>
        <td><strong>İş Güvenliği Uzmanı</strong><br>{{ $firma->igu?->ad_soyad }}</td>
        <td><strong>İşyeri Hekimi</strong><br>{{ $firma->isyeriHekimi?->ad_soyad }}</td>
        <td><strong>Alt İşveren Yetkilisi</strong><br>(Ad Soyad / İmza / Kaşe)</td>
    </tr>
</table>
@include('pdf.partials.resmi-altbilgi', [
    'belgeNo' => \App\Support\BelgeNo::uret('TSK', now(), $firma?->id),
    'firma' => $firma,
    'dayanak' => '6331 Sayılı İSG Kanunu m.22/2 ve m.23 · Alt İşverenlik Yönetmeliği',
])
</body>
</html>
