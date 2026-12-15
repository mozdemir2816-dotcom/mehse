<?php

namespace App\Console\Commands;

use App\Support\OnlineEgitimIsverenHatirlatma;
use Illuminate\Console\Command;

/** Online eğitimini bitirmeyen personeli işverene e-postayla hatırlatır (3 günde bir, firma ayarıyla kapatılabilir). */
class EgitimIsverenHatirlat extends Command
{
    protected $signature = 'egitim:isveren-hatirlat';

    protected $description = 'Online egitimi bitirmeyen personel listesini isverene e-postayla hatirlatir.';

    public function handle(): int
    {
        $adet = OnlineEgitimIsverenHatirlatma::otomatikCalistir();
        $this->info("{$adet} firmanın işverenine online eğitim hatırlatması gönderildi.");

        return self::SUCCESS;
    }
}
