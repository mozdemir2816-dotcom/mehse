<?php

namespace App\Support;

use App\Mail\YeniTeklifTalebi;
use App\Models\Basvuru;
use App\Models\GeriBildirim;
use App\Models\TeklifTalebi;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Siteden yeni teklif talebi / OSGB başvurusu gelince yöneticiye anlık bildirim:
 * Telegram (config services.telegram — boşsa atlanır) + e-posta (config isg.teklif_bildirim_eposta).
 * Hiçbir kanal hatası form gönderimini kesmez; hata log'a yazılır.
 */
class YoneticiBildirimi
{
    public function yeniTeklifBildir(TeklifTalebi $teklif): void
    {
        $this->telegram(implode("\n", [
            '🚨 YENİ İSG TEKLİF TALEBİ!',
            '• Firma: '.$teklif->firma_adi,
            '• Yetkili: '.$teklif->kisi,
            '• Telefon: '.$teklif->telefon,
            '• Çalışan: '.$teklif->calisan_sayisi,
            '• Tehlike Sınıfı: '.$teklif->tehlike_sinifi,
            ...($teklif->not ? ['• '.$teklif->not] : []),
            '🔗 Panele Git: '.url('/admin/teklif-talepleri'),
        ]));

        $this->eposta(fn (string $alici) => Mail::to($alici)->send(new YeniTeklifTalebi($teklif)));
    }

    public function yeniOsgbBasvuruBildir(Basvuru $basvuru): void
    {
        $metin = implode("\n", [
            '🏢 YENİ OSGB KURUMSAL BAŞVURUSU!',
            '• OSGB: '.$basvuru->osgb_adi,
            '• Yetkili: '.$basvuru->ad_soyad,
            '• Telefon: '.($basvuru->telefon ?: '—'),
            '• E-posta: '.$basvuru->eposta,
            '🔗 Onaylamak İçin: '.url('/admin/basvurular'),
        ]);

        $this->telegram($metin);
        $this->eposta(fn (string $alici) => Mail::raw($metin, fn ($m) => $m->to($alici)
            ->subject('Yeni OSGB başvurusu — '.$basvuru->osgb_adi)));
    }

    /** Panel içi "Görüş / Hata bildir" kaydı (GeriBildirimPenceresi). */
    public function yeniGeriBildirim(GeriBildirim $kayit): void
    {
        $user = $kayit->user;
        $metin = implode("\n", [
            '💬 YENİ '.mb_strtoupper($kayit->turEtiketi(), 'UTF-8').' BİLDİRİMİ',
            '• Kullanıcı: '.($user ? $user->name.' <'.$user->email.'>' : '—'),
            '• Sayfa: '.($kayit->sayfa_adresi ?: '—'),
            '• Ekran görüntüsü: '.($kayit->ekran_goruntusu ? 'var' : 'yok'),
            '',
            $kayit->mesaj,
            '',
            '🔗 Panelde gör: '.url('/admin/geri-bildirimler'),
        ]);

        $this->telegram($metin);
        $this->eposta(fn (string $alici) => Mail::raw($metin, fn ($m) => $m->to($alici)
            ->subject('mehse '.$kayit->turEtiketi().' bildirimi — '.($user?->name ?? 'kullanıcı'))));
    }

    /** Bireysel İGU kaydı (KayitOl) — hesap yetkisiz açılır, sahip yetki tanımlasın diye haber verilir. */
    public function yeniUyeKaydi(User $user): void
    {
        $siniflar = (array) config('isg.kayit.sertifika_siniflari', []);
        $metin = implode("\n", [
            '👤 YENİ ÜYE KAYDI — YETKİ BEKLİYOR',
            '• Ad soyad: '.$user->name,
            '• E-posta: '.$user->email,
            '• Telefon: '.($user->telefon ?: '—'),
            '• Sertifika: '.($siniflar[$user->unvan] ?? $user->unvan ?? '—'),
            '• Kayıt: '.now()->format('d.m.Y H:i'),
            '',
            'Hesap açıldı ancak hiçbir sayfa/firma yetkisi yok.',
            '🔗 Yetki vermek için: '.url('/admin/kullanici-yonetimi'),
        ]);

        $this->telegram($metin);
        $this->eposta(fn (string $alici) => Mail::raw($metin, fn ($m) => $m->to($alici)
            ->subject('Yeni üye kaydı — '.$user->name)));
    }

    private function telegram(string $metin): void
    {
        $token = config('services.telegram.bot_token');
        $sohbet = config('services.telegram.chat_id');

        if (blank($token) || blank($sohbet)) {
            return;
        }

        try {
            Http::timeout(4)->asForm()->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $sohbet,
                'text' => $metin,
                'disable_web_page_preview' => 'true',
            ])->throw();
        } catch (Throwable $e) {
            // Hata mesajı bot token'ını içeren adresi taşıyabilir — log'a yazılmaz.
            Log::error('Yönetici Telegram bildirimi gönderilemedi', ['hata' => class_basename($e)]);
        }
    }

    /** @param  callable(string): void  $gonder */
    private function eposta(callable $gonder): void
    {
        $alici = config('isg.teklif_bildirim_eposta');

        if (blank($alici)) {
            return;
        }

        try {
            $gonder($alici);
        } catch (Throwable $e) {
            Log::error('Yönetici e-posta bildirimi gönderilemedi', ['hata' => $e->getMessage()]);
        }
    }
}
