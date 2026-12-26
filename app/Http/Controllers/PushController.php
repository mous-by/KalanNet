<?php

namespace App\Http\Controllers;

use App\Services\Notifications\PushNotifications;
use App\Support\SchemaExiste;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Abonnement d'un appareil aux notifications (site installé / navigateur, et application mobile).
 * Seuls les services de notification officiels sont acceptés comme adresse d'envoi : le serveur
 * n'envoie jamais rien vers une adresse choisie par un visiteur.
 */
class PushController extends Controller
{
    private const SERVICES_WEB = [
        'fcm.googleapis.com',
        'updates.push.services.mozilla.com',
        'push.services.mozilla.com',
        'web.push.apple.com',
        'notify.windows.com',
        'push.apple.com',
    ];

    /** Site : enregistre l'abonnement Web Push de ce navigateur pour le compte connecté. */
    public function abonnerWeb(Request $request)
    {
        abort_unless(SchemaExiste::table('push_abonnements'), 404);
        $data = $request->validate([
            'endpoint' => 'required|string|url|max:1000',
            'keys.p256dh' => 'required|string|max:120',
            'keys.auth' => 'required|string|max:40',
        ]);
        $this->verifierServiceWeb($data['endpoint']);

        $empreinte = PushNotifications::abonner(
            (int) $request->user()->getAuthIdentifier(),
            'web',
            $data['endpoint'],
            $data['keys']['p256dh'],
            $data['keys']['auth'],
            (string) $request->userAgent()
        );
        // Retenu pour la déconnexion : cet appareil ne reçoit plus rien du compte une fois déconnecté.
        $request->session()->put('push_empreinte', $empreinte);

        return response()->json(['ok' => true]);
    }

    public function desabonnerWeb(Request $request)
    {
        $data = $request->validate(['endpoint' => 'required|string|max:1000']);
        if (SchemaExiste::table('push_abonnements')) {
            PushNotifications::desabonner((int) $request->user()->getAuthIdentifier(), 'web', $data['endpoint']);
        }
        $request->session()->forget('push_empreinte');

        return response()->json(['ok' => true]);
    }

    /** Application mobile : jeton Expo du téléphone. */
    public function abonnerMobile(Request $request)
    {
        abort_unless(SchemaExiste::table('push_abonnements'), 404);
        $data = $request->validate([
            'jeton' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[[A-Za-z0-9_\-]+\]$/'],
            'appareil' => 'nullable|string|max:120',
        ]);

        PushNotifications::abonner((int) $request->user()->getAuthIdentifier(), 'expo', $data['jeton'], null, null, $data['appareil'] ?? null);

        return response()->json(['ok' => true]);
    }

    public function desabonnerMobile(Request $request)
    {
        $data = $request->validate(['jeton' => 'required|string|max:255']);
        if (SchemaExiste::table('push_abonnements')) {
            PushNotifications::desabonner((int) $request->user()->getAuthIdentifier(), 'expo', $data['jeton']);
        }

        return response()->json(['ok' => true]);
    }

    /** À la déconnexion du site : l'abonnement de ce navigateur est retiré. */
    public static function oublierAppareilDeLaSession(Request $request): void
    {
        $empreinte = $request->hasSession() ? $request->session()->get('push_empreinte') : null;
        if ($empreinte && SchemaExiste::table('push_abonnements')) {
            DB::table('push_abonnements')->where('empreinte', $empreinte)->delete();
        }
    }

    private function verifierServiceWeb(string $adresse): void
    {
        $hote = strtolower((string) parse_url($adresse, PHP_URL_HOST));
        $valide = parse_url($adresse, PHP_URL_SCHEME) === 'https' && collect(self::SERVICES_WEB)
            ->contains(fn ($service) => $hote === $service || str_ends_with($hote, '.' . $service));

        if (!$valide) {
            throw ValidationException::withMessages(['endpoint' => 'Service de notification non reconnu.']);
        }
    }
}
