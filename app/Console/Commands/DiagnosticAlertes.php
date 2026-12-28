<?php

namespace App\Console\Commands;

use App\Mail\PaiementAValiderMail;
use App\Models\AppNotification;
use App\Models\User;
use App\Support\SchemaExiste;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Pourquoi un SupAdmin n'est pas prévenu d'un paiement à valider ? Montre, pour chaque SupAdmin actif, ses appareils
 * abonnés au push et son adresse e-mail (masquée), puis les réglages du serveur. --essai envoie une alerte de test.
 */
class DiagnosticAlertes extends Command
{
    protected $signature = 'kalannet:alertes {--essai : envoyer une alerte de test (cloche, push et e-mail)}';

    protected $description = 'Vérifie que les SupAdmin reçoivent les alertes de paiement (push et e-mail)';

    public function handle(): int
    {
        $mailer = (string) config('mail.default');
        $vapid = config('services.webpush.public_key') && config('services.webpush.private_key');
        $pushActif = (bool) config('services.push.actif', true) && SchemaExiste::table('push_abonnements');

        $this->line('Serveur :');
        $this->line('  E-mail  : '.($mailer === 'log' || $mailer === 'array' ? "NON ENVOYÉS (MAIL_MAILER=$mailer)" : "envoi par $mailer"));
        $this->line('  Push    : '.($pushActif ? 'actif' : 'COUPÉ (PUSH_ACTIF ou table manquante)'));
        $this->line('  Web Push: '.($vapid ? 'clés présentes' : 'CLÉS MANQUANTES (php artisan kalannet:push-cles)'));
        $this->newLine();

        $admins = User::withoutGlobalScopes()->where('droit', 'SupAdmin')->where('statut', 1)->get();
        if ($admins->isEmpty()) {
            $this->error('Aucun SupAdmin actif : personne ne reçoit les alertes de paiement.');

            return self::FAILURE;
        }

        $appareils = $pushActif
            ? DB::table('push_abonnements')->whereIn('user_id', $admins->pluck('idUtilisateur'))->get()->groupBy('user_id')
            : collect();
        $this->line('SupAdmin actifs : '.$admins->count());
        foreach ($admins as $admin) {
            $liste = $appareils->get($admin->idUtilisateur, collect());
            $mobile = $liste->where('type', 'expo')->count();
            $web = $liste->where('type', 'web')->count();
            $email = trim((string) $admin->email);
            $this->line(sprintf('  #%d  téléphone(s): %d  navigateur(s): %d  e-mail: %s',
                $admin->idUtilisateur, $mobile, $web, filter_var($email, FILTER_VALIDATE_EMAIL) ? $this->masquer($email) : 'AUCUNE'));
        }
        if ($appareils->isEmpty()) {
            $this->warn('Aucun appareil abonné : connectez-vous à l\'application mobile, ou activez les notifications du navigateur.');
        }

        if ($this->option('essai')) {
            foreach ($admins as $admin) {
                AppNotification::create([
                    'user_id' => $admin->idUtilisateur,
                    'type' => 'abonnement',
                    'title' => 'Test des alertes de paiement',
                    'message' => 'Si vous lisez ceci sur votre téléphone, les alertes de paiement à valider arrivent bien.',
                    'link' => route('abonnements.index', [], false),
                    'data' => ['event' => 'TEST_ALERTE'],
                ]);
                $email = trim((string) $admin->email);
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    try {
                        Mail::to($email)->send(new PaiementAValiderMail((string) ($admin->nomPrenom ?: 'administrateur'), 'École de test (essai)',
                            '0 XOF', 'essai des alertes', 'test', 'TEST', route('abonnements.index')));
                        $this->info('  E-mail de test envoyé à '.$this->masquer($email));
                    } catch (\Throwable $e) {
                        $this->error('  E-mail refusé : '.$e->getMessage());
                    }
                }
            }
            $this->info('Alerte de test créée : le push part à la fin de la commande.');
        }

        return self::SUCCESS;
    }

    private function masquer(string $email): string
    {
        [$nom, $domaine] = explode('@', $email, 2);

        return mb_substr($nom, 0, 2).str_repeat('*', max(mb_strlen($nom) - 2, 1)).'@'.$domaine;
    }
}
