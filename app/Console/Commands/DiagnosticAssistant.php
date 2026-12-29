<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Pourquoi KalanBot répond « momentanément indisponible » ? Montre le fournisseur et le modèle réglés, puis envoie
 * une question de test (« Bonjour ») et affiche la réponse du service, ou son message d'erreur. La clé n'est jamais affichée.
 */
class DiagnosticAssistant extends Command
{
    protected $signature = 'kalannet:assistant';

    protected $description = 'Vérifie que l\'assistant KalanBot répond (fournisseur, modèle, clé, appel de test)';

    public function handle(): int
    {
        $fournisseur = strtolower((string) config('services.assistant.provider', 'gemini'));
        $reglage = (array) config("services.assistant.$fournisseur", []);
        $modele = (string) ($reglage['model'] ?? '');
        $cle = (string) ($reglage['key'] ?? '');

        $this->line('Fournisseur : '.$fournisseur);
        $this->line('Modèle      : '.($modele ?: '(aucun)'));
        $this->line('Clé         : '.($fournisseur === 'ollama' ? 'non utilisée' : ($cle !== '' ? 'présente ('.strlen($cle).' caractères)' : 'ABSENTE')));
        $this->line('Délai       : '.max(5, (int) config('services.assistant.timeout', 20)).' s');

        if ($fournisseur !== 'ollama' && $cle === '') {
            $this->error('Sans clé, KalanBot ne peut pas répondre. Ajoutez-la dans le .env puis « php artisan optimize ».');

            return self::FAILURE;
        }

        $this->line('Appel de test…');
        $debut = microtime(true);
        try {
            $reponse = match ($fournisseur) {
                'gemini' => Http::timeout(30)->withHeaders(['x-goog-api-key' => $cle])
                    ->post(rtrim((string) $reglage['endpoint'], '/')."/models/{$modele}:generateContent", [
                        'contents' => [['role' => 'user', 'parts' => [['text' => 'Réponds seulement : bonjour.']]]],
                        'generationConfig' => ['maxOutputTokens' => 20, 'thinkingConfig' => ['thinkingBudget' => 0]],
                    ]),
                'ollama' => Http::timeout(30)->post((string) $reglage['endpoint'], [
                    'model' => $modele, 'stream' => false, 'messages' => [['role' => 'user', 'content' => 'Réponds seulement : bonjour.']],
                ]),
                default => Http::timeout(30)->withToken($cle)->post((string) $reglage['endpoint'], [
                    'model' => $modele, 'max_tokens' => 20, 'messages' => [['role' => 'user', 'content' => 'Réponds seulement : bonjour.']],
                ]),
            };
        } catch (\Throwable $e) {
            $this->error('Le serveur n\'arrive pas à joindre le service : '.Str::limit($e->getMessage(), 200));

            return self::FAILURE;
        }
        $duree = round(microtime(true) - $debut, 1);

        if ($reponse->successful()) {
            $texte = $reponse->json('candidates.0.content.parts.0.text') ?? $reponse->json('choices.0.message.content') ?? $reponse->json('message.content');
            $this->info("Réponse reçue en {$duree} s : ".Str::limit(trim((string) $texte), 80));
            $this->line('Le service répond : si KalanBot reste muet dans KalanNet, envoyez cette capture.');

            return self::SUCCESS;
        }

        $message = $reponse->json('error.message') ?? $reponse->json('error.0.message') ?? Str::limit($reponse->body(), 200);
        $this->error("Refusé par le service (HTTP {$reponse->status()}, {$duree} s) : ".Str::limit((string) $message, 300));
        $this->line(match (true) {
            $reponse->status() === 429 => 'Quota épuisé : attendre le lendemain, ou passer à une offre payante chez le fournisseur.',
            $reponse->status() === 404 => 'Modèle introuvable : il a sans doute été retiré. Mettez un modèle actuel dans le .env (ex. GEMINI_MODEL=gemini-2.5-flash).',
            in_array($reponse->status(), [400, 401, 403], true) => 'Clé refusée ou expirée : créez une nouvelle clé chez le fournisseur et remplacez-la dans le .env.',
            default => 'Erreur du service : réessayez plus tard.',
        });

        return self::FAILURE;
    }
}
