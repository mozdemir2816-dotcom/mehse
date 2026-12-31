<?php

namespace App\Console\Commands;

use App\Models\Firma;
use App\Models\User;
use App\Support\YapilacakIslerServisi;
use Filament\Notifications\Notification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Haftalık / Günlük "Yapılacak İşler" Özet Bildirimi Komutu (cPanel cron / kuyruk uyumlu).
 *
 * Varsayılan olarak dry-run (yalnızca log ve konsol özeti) modunda çalışır.
 * `--send` bayrağı verildiğinde ilgili kullanıcılara sistem içi bildirim gönderir.
 */
class YapilacakIslerOzetGonder extends Command
{
    protected $signature = 'mehse:yapilacak-isler-ozet
        {--send : Dry-run yerine gerçek bildirim gönderimini tetikler}
        {--firma= : Yalnızca belirli bir firma ID için özet hazırlar}';

    protected $description = 'Gecikmiş ve 30 gün içinde dolacak İSG aksiyonlarını firma bazında özetler (varsayılan: dry-run/log).';

    public function handle(): int
    {
        $gonder = (bool) $this->option('send');
        $firmaFiltre = $this->option('firma') !== null ? (int) $this->option('firma') : null;

        $firmalar = Firma::query()
            ->withoutGlobalScope('gorunurluk')
            ->where('aktif', true)
            ->when($firmaFiltre, fn ($q) => $q->where('id', $firmaFiltre))
            ->with('user')
            ->orderBy('unvan')
            ->get();

        $satirlar = [];
        $toplamFirma = 0;
        $toplamAksiyon = 0;
        $bildirimSayisi = 0;

        foreach ($firmalar as $firma) {
            $sahip = $firma->user;
            if (! $sahip instanceof User || ! $sahip->aktif) {
                continue;
            }

            $kuyruk = YapilacakIslerServisi::kuyruk($sahip, null, null, (int) $firma->id);
            if ($kuyruk->isEmpty()) {
                continue;
            }

            $ozet = YapilacakIslerServisi::ozet($kuyruk);
            $toplamFirma++;
            $toplamAksiyon += $ozet['toplam'];

            $satirlar[] = [
                $firma->unvan,
                $ozet['gecikmis'],
                $ozet['otuz_gun'],
                $ozet['yasal_evrak'],
                $ozet['toplam'],
                $gonder ? 'Gönderildi' : 'Dry-Run (Log)',
            ];

            $mesaj = sprintf(
                '%s — %d gecikmiş, %d yaklaşan (≤30 gün), %d yasal evrak olmak üzere toplam %d açık aksiyon bulunuyor.',
                $firma->unvan,
                $ozet['gecikmis'],
                $ozet['otuz_gun'],
                $ozet['yasal_evrak'],
                $ozet['toplam'],
            );

            Log::info('[mehse:yapilacak-isler-ozet] '.$mesaj, [
                'mod' => $gonder ? 'send' : 'dry-run',
                'firma_id' => $firma->id,
                'user_id' => $sahip->id,
                'ozet' => $ozet,
            ]);

            if ($gonder) {
                Notification::make()
                    ->title('Haftalık Yapılacak İşler Özeti')
                    ->body($mesaj)
                    ->warning()
                    ->sendToDatabase($sahip);
                $bildirimSayisi++;
            }
        }

        if ($satirlar !== []) {
            $this->table(
                ['Firma', 'Gecikmiş', '≤30 Gün', 'Yasal Evrak', 'Toplam', 'Mod'],
                $satirlar,
            );
        }

        $this->info(sprintf(
            'Yapılacak İşler özeti tamamlandı (%s): %d firma, %d açık aksiyon%s.',
            $gonder ? 'SEND' : 'DRY-RUN',
            $toplamFirma,
            $toplamAksiyon,
            $gonder ? ", {$bildirimSayisi} bildirim gönderildi" : ' (loglandı, bildirim gönderilmedi)',
        ));

        return self::SUCCESS;
    }
}
