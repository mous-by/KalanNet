<?php

namespace App\Http\Controllers\Api\V1;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\Ecole;
use App\Models\User;
use App\Rules\PaysPhone;
use App\Support\Telephone;
use App\Support\SubscriptionGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'pwd' => ['required'],
            'device_name' => ['nullable', 'string', 'max:100'],
            'device_id' => ['nullable', 'string', 'max:64'],
        ], [
            'identifier.required' => 'Veuillez saisir votre email ou votre numéro de téléphone.',
        ]);

        $throttleKey = $this->throttleKey($request);

        $cleIp = $this->throttleKeyIp($request);
        $cleCompte = $this->throttleKeyCompte($request);

        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($cleIp, self::ECHECS_PAR_IP)
            || RateLimiter::tooManyAttempts($cleCompte, self::ECHECS_PAR_COMPTE)) {
            return response()->json([
                'message' => 'Trop de tentatives. Réessayez plus tard.',
                'retry_after' => max(RateLimiter::availableIn($throttleKey), RateLimiter::availableIn($cleIp), RateLimiter::availableIn($cleCompte)),
            ], 429);
        }

        $identifier = trim($credentials['identifier']);
        $phoneIdentifier = Telephone::normalize($identifier);

        $users = User::with(['ecole' => function ($q) {
            $q->withoutGlobalScopes()->with('pays');
        }])
            ->where(function ($query) use ($identifier, $phoneIdentifier) {
                $query->where('email', $identifier)
                    ->orWhere('telephone', $phoneIdentifier);
            })
            ->get();

        $users = $users->filter(fn (User $user) => Hash::check($credentials['pwd'], $user->pwd))->values();

        if ($users->isEmpty()) {
            RateLimiter::hit($throttleKey, 180);
            RateLimiter::hit($cleIp, 900);
            RateLimiter::hit($cleCompte, 900);

            return response()->json([
                'message' => app(\App\Services\Enseignants\ComptesEnseignants::class)->messageConnexion($identifier, (string) $credentials['pwd'])
                    ?? 'Identifiant ou mot de passe incorrect.',
            ], 401);
        }

        if ($users->count() > 1) {
            RateLimiter::clear($throttleKey);

            return response()->json([
                'requires_school_selection' => true,
                'accounts' => $users->map(fn (User $user) => [
                    'id_utilisateur' => $user->idUtilisateur,
                    'id_ecole' => $user->idEcole,
                    'nom_ecole' => $user->ecole->nomEcole ?? null,
                    'droit' => $user->droit,
                    // À renvoyer à /auth/select-school : prouve que le mot de passe a été vérifié (10 minutes).
                    'selection_token' => Crypt::encryptString(json_encode([
                        'u' => (int) $user->idUtilisateur,
                        'e' => (int) $user->idEcole,
                        'exp' => now()->addMinutes(10)->timestamp,
                    ])),
                ])->all(),
            ]);
        }

        $user = $users[0];

        if ((int) $user->statut === 0) {
            return response()->json([
                'message' => 'Ce compte est désactivé.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);

        return $this->issueToken($user, $request);
    }

    public function selectSchool(Request $request)
    {
        $request->validate([
            'id_utilisateur' => 'required|exists:utilisateurs,idUtilisateur',
            'id_ecole' => 'required|exists:ecole,idEcole',
            'device_name' => ['nullable', 'string', 'max:100'],
            'device_id' => ['nullable', 'string', 'max:64'],
            'selection_token' => ['nullable', 'string'],
        ]);

        // Le jeton reçu au login prouve que le mot de passe de ce compte a été vérifié.
        try {
            $jeton = json_decode(Crypt::decryptString((string) $request->input('selection_token')), true);
        } catch (DecryptException) {
            $jeton = null;
        }
        if (!is_array($jeton)
            || ($jeton['u'] ?? null) !== (int) $request->input('id_utilisateur')
            || ($jeton['e'] ?? null) !== (int) $request->input('id_ecole')
            || ($jeton['exp'] ?? 0) < now()->timestamp) {
            return response()->json([
                'message' => 'Sélection expirée ou invalide. Reconnectez-vous ; si le problème persiste, mettez à jour l\'application.',
            ], 422);
        }

        $user = User::withoutGlobalScopes()
            ->where('idUtilisateur', $request->input('id_utilisateur'))
            ->where('idEcole', $request->input('id_ecole'))
            ->first();

        if (!$user) {
            return response()->json(['message' => 'Sélection invalide.'], 422);
        }

        if ((int) $user->statut === 0) {
            return response()->json(['message' => 'Ce compte est désactivé.'], 403);
        }

        return $this->issueToken($user, $request);
    }

    public function logout(Request $request)
    {
        // Le téléphone qui se déconnecte ne reçoit plus les notifications de ce compte.
        $jeton = (string) $request->input('jeton_push', '');
        if ($jeton !== '' && \App\Support\SchemaExiste::table('push_abonnements')) {
            \App\Services\Notifications\PushNotifications::desabonner((int) $request->user()->getAuthIdentifier(), 'expo', $jeton);
        }
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    public function me(Request $request)
    {
        $user = $request->user();
        $user->loadMissing(['ecole' => fn ($q) => $q->withoutGlobalScopes()->with('pays')]);

        $ecoleId = $user->idEcole;

        return response()->json([
            'user' => new UserResource($user),
            'subscription_blocked' => SubscriptionGate::isBlockedForUser($user, $ecoleId),
        ]);
    }

    public function updateTheme(Request $request)
    {
        $data = $request->validate([
            'theme' => 'required|string|in:bleu-sombre,light,dark,vert,violet,rouge,orange,ocean,ambre,ardoise,brume',
        ]);

        $user = $request->user();
        $user->theme_preference = $data['theme'];
        $user->save();

        return response()->json(['user' => new UserResource($user)]);
    }

    public function updateLocale(Request $request)
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(config('app.supported_locales', [])))],
        ]);

        $user = $request->user();
        $user->locale_preference = $data['locale'];
        $user->save();

        return response()->json(['user' => new UserResource($user)]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        if (!$user->peutModifierProfil()) {
            return response()->json(['message' => 'Vous n\'avez pas la permission de modifier vos informations.'], 403);
        }

        if ($request->filled('telephone')) {
            $request->merge(['telephone' => Telephone::normalize($request->input('telephone'), $user->idEcole)]);
        }

        $data = $request->validate([
            'nomPrenom' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:150', Rule::unique('utilisateurs', 'email')->ignore($user->idUtilisateur, 'idUtilisateur')],
            'telephone' => ['nullable', 'string', 'max:20', new PaysPhone($user->idEcole)],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:5120'],
        ]);

        if ($request->hasFile('image')) {
            $data['image'] = $this->storePhoto($request);
        } else {
            unset($data['image']);
        }

        $user->update($data);

        return response()->json(['user' => new UserResource($user->fresh())]);
    }

    protected function storePhoto(Request $request): string
    {
        $directory = public_path('images_utilisateurs');
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $file = $request->file('image');
        $name = \App\Support\FichierTeleverse::nom($file, 'user_', \App\Support\FichierTeleverse::IMAGES, 'image');
        $file->move($directory, $name);

        return 'images_utilisateurs/' . $name;
    }

    public function updatePassword(Request $request)
    {
        $user = $request->user();
        // Changement obligatoire (mot de passe donné par un Admin) : toujours permis.
        if (!$user->doit_changer_mdp && !$user->peutModifierProfil()) {
            return response()->json(['message' => 'Vous n\'avez pas la permission de modifier vos informations.'], 403);
        }

        \App\Http\Controllers\ProfileController::changerMotDePasse($request, $user);

        return response()->json(['message' => __('securite.change'), 'user' => new UserResource($user->fresh())]);
    }

    private function issueToken(User $user, Request $request)
    {
        // Mot de passe temporaire non changé dans les 72 heures : il faut en demander un nouveau.
        if (\App\Support\MotDePasse::temporaireExpire($user)) {
            return response()->json(['message' => __('securite.temporaire_expire')], 403);
        }

        $user->last_login_at = now();
        $user->last_activity = now();
        $user->save();

        $user->loadMissing(['ecole' => fn ($q) => $q->withoutGlobalScopes()->with('pays'), 'enseignant', 'parent']);
        $ecoleId = $user->idEcole ?: $user->enseignant?->id_ecole ?: $user->parent?->idEcole;

        if ($ecoleId && !$user->relationLoaded('ecole')) {
            $user->setRelation('ecole', Ecole::withoutGlobalScopes()->find($ecoleId));
        }

        $deviceName = $request->input('device_name', 'mobile');
        $token = $user->createToken($deviceName)->plainTextToken;
        \App\Support\AlerteConnexion::signaler($user, $request, 'mobile');

        return response()->json([
            'token' => $token,
            'user' => new UserResource($user),
            'subscription_blocked' => SubscriptionGate::isBlockedForUser($user, $ecoleId),
        ]);
    }

    /**
     * Échecs tolérés par adresse IP en 15 minutes, tous identifiants confondus (contre l'essai d'un mot de passe sur de
     * nombreux comptes). Assez haut pour une salle de formation ou une école derrière un seul accès Internet (des dizaines
     * d'enseignants qui se trompent parfois) ; un compte reste protégé par ses propres limites (5 par IP, 10 en tout).
     */
    public const ECHECS_PAR_IP = 150;

    /** Échecs tolérés sur un même compte en 15 minutes, quelle que soit l'adresse IP. */
    private const ECHECS_PAR_COMPTE = 10;

    private function throttleKeyCompte(Request $request): string
    {
        $identifier = strtolower(trim((string) $request->input('identifier', '')));

        return 'api-login-compte:' . (filter_var($identifier, FILTER_VALIDATE_EMAIL) ? $identifier : Telephone::normalize($identifier));
    }

    private function throttleKeyIp(Request $request): string
    {
        return 'api-login-ip:' . \App\Support\IpFiable::de($request);
    }

    private function throttleKey(Request $request): string
    {
        $identifier = strtolower(trim((string) $request->input('identifier', '')));
        $normalized = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? $identifier : Telephone::normalize($identifier);

        return 'api-login:' . $normalized . '|' . \App\Support\IpFiable::de($request);
    }
}
