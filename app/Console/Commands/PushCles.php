<?php

namespace App\Console\Commands;

use App\Services\Notifications\WebPush;
use Illuminate\Console\Command;

/** Crée la paire de clés VAPID des notifications Web (à faire une seule fois par serveur). */
class PushCles extends Command
{
    protected $signature = 'kalannet:push-cles';

    protected $description = 'Crée les clés des notifications Web (VAPID) à copier dans le .env';

    public function handle(): int
    {
        if (config('services.webpush.public_key')) {
            $this->warn('Des clés existent déjà dans le .env : les remplacer désabonnerait tous les navigateurs. Rien n’est changé.');

            return self::SUCCESS;
        }

        [$publique, $privee] = WebPush::nouvellesCles();
        $this->line('Ajoutez ces deux lignes au .env, puis « php artisan optimize » :');
        $this->newLine();
        $this->line("WEBPUSH_PUBLIC_KEY=$publique");
        $this->line("WEBPUSH_PRIVATE_KEY=$privee");

        return self::SUCCESS;
    }
}
