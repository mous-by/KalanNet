<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\User;
use App\Support\Telephone;
use App\Support\SubscriptionGate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AuthController extends Controller
{
    public function showLogin()
    {
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }
        return view('auth.login', [
            'selected_theme' => request()->cookie('theme_preference'),
            'selected_locale' => app()->getLocale(),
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
        return 'login-compte:' . $this->normalizedLoginIdentifier((string) $request->input('identifier', ''));
    }

    private function throttleKeyIp(Request $request): string
    {
        return 'login-ip:' . \App\Support\IpFiable::de($request);
    }

    private function throttleKey(Request $request): string
    {
        return 'login:' . $this->normalizedLoginIdentifier((string) $request->input('identifier', '')) . '|' . \App\Support\IpFiable::de($request);
    }

    private function normalizedLoginIdentifier(string $identifier): string
    {
        $identifier = strtolower(trim($identifier));

        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            return $identifier;
        }

        return Telephone::normalize($identifier);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
            'pwd' => ['required'],
            'theme_preference' => ['nullable', 'string', 'in:bleu-sombre,light,dark,vert,violet,rouge,orange,ocean,ambre,ardoise,brume'],
        ], [
            'identifier.required' => 'Veuillez saisir votre email ou votre numéro de téléphone.',
        ]);

        $throttleKey = $this->throttleKey($request);

        $cleIp = $this->throttleKeyIp($request);
        $cleCompte = $this->throttleKeyCompte($request);

        if (RateLimiter::tooManyAttempts($throttleKey, 5) || RateLimiter::tooManyAttempts($cleIp, self::ECHECS_PAR_IP)
            || RateLimiter::tooManyAttempts($cleCompte, self::ECHECS_PAR_COMPTE)) {
            $seconds = max(RateLimiter::availableIn($throttleKey), RateLimiter::availableIn($cleIp), RateLimiter::availableIn($cleCompte));
            return back()->withErrors([
                'identifier' => __('messages.auth.too_many_attempts', ['seconds' => $seconds]),
            ])->with('login_retry_after', $seconds)->onlyInput('identifier');
        }

        $identifier = trim($credentials['identifier']);
        $phoneIdentifier = Telephone::normalize($identifier);

        // Eager load ecole relationship without global scope restrictions during lookup
        $users = User::with(['ecole' => function ($q) {
            $q->withoutGlobalScopes();
        }])
            ->where(function ($query) use ($identifier, $phoneIdentifier) {
                $query->where('email', $identifier)
                    ->orWhere('telephone', $phoneIdentifier);
            })
            ->get();

        if ($users->isEmpty()) {
            RateLimiter::hit($throttleKey, 180);
            RateLimiter::hit($cleIp, 900);
            RateLimiter::hit($cleCompte, 900);
            return back()->withErrors([
                'identifier' => app(\App\Services\Enseignants\ComptesEnseignants::class)->messageConnexion($identifier, (string) $credentials['pwd'])
                    ?? __('messages.auth.invalid_credentials'),
            ])->onlyInput('identifier');
        }

        $users = $users->filter(fn (User $user) => Hash::check($credentials['pwd'], $user->pwd))->values();

        if ($users->isEmpty()) {
            RateLimiter::hit($throttleKey, 180);
            RateLimiter::hit($cleIp, 900);
            RateLimiter::hit($cleCompte, 900);
            return back()->withErrors([
                'identifier' => app(\App\Services\Enseignants\ComptesEnseignants::class)->messageConnexion($identifier, (string) $credentials['pwd'])
                    ?? __('messages.auth.invalid_credentials'),
            ])->onlyInput('identifier');
        }

        // Check if user has multiple schools
        if ($users->count() > 1) {
            // Seuls ces comptes, dont le mot de passe vient d'être vérifié, pourront être choisis.
            $request->session()->put('login_choix', [
                'ids' => $users->pluck('idUtilisateur')->map(fn ($id) => (int) $id)->all(),
                'expire' => now()->addMinutes(10)->timestamp,
            ]);

            return view('auth.login', [
                'ecoles_modal' => $users,
                'selected_theme' => $request->input('theme_preference'),
                'selected_locale' => app()->getLocale(),
            ]);
        }

        if ((int) $users[0]->statut === 0) {
            return back()->with('error', __('messages.auth.inactive_account'));
        }

        // Single school, direct login
        RateLimiter::clear($throttleKey);
        return $this->performLogin($users[0], $request);
    }

    public function selectSchool(Request $request)
    {
        $request->validate([
            'idUtilisateur' => 'required|exists:utilisateurs,idUtilisateur',
            'idEcole' => 'required|exists:ecole,idEcole',
            'theme_preference' => ['nullable', 'string', 'in:bleu-sombre,light,dark,vert,violet,rouge,orange,ocean,ambre,ardoise,brume'],
        ]);

        // Le compte choisi doit faire partie de ceux dont le mot de passe vient d'être vérifié.
        $choix = $request->session()->pull('login_choix');
        $autorise = is_array($choix)
            && ($choix['expire'] ?? 0) >= now()->timestamp
            && in_array((int) $request->idUtilisateur, $choix['ids'] ?? [], true);

        $user = $autorise ? User::withoutGlobalScopes()
                    ->where('idUtilisateur', $request->idUtilisateur)
                    ->where('idEcole', $request->idEcole)
                    ->first() : null;

        if (!$user) {
            return redirect()->route('login')->with('error', __('messages.auth.school_selection_error'));
        }

        if ($user->statut == 0) {
            return redirect()->route('login')->with('error', __('messages.auth.inactive_school_account'));
        }

        RateLimiter::clear($this->throttleKey($request));
        return $this->performLogin($user, $request);
    }

    protected function performLogin($user, Request $request)
    {
        // Mot de passe temporaire non changé dans les 72 heures : il faut en demander un nouveau.
        if (\App\Support\MotDePasse::temporaireExpire($user)) {
            return redirect()->route('login')->withErrors(['identifier' => __('securite.temporaire_expire')])->onlyInput('identifier');
        }

        if ($request->filled('theme_preference')) {
            $user->theme_preference = $request->input('theme_preference');
        }

        // La langue de la page de connexion ne remplace la préférence de l'utilisateur que s'il l'a choisie
        // lui-même sur cette page (sinon la page, toujours en français, effacerait sa langue habituelle).
        $locale = $request->session()->get('locale_selected') ? $request->session()->get('locale') : null;
        if ($locale && array_key_exists($locale, config('app.supported_locales', [])) && SchemaExiste::colonne($user->getTable(), 'locale_preference')) {
            $user->locale_preference = $locale;
        }

        $user->last_login_at = now();
        $user->last_activity = now();
        $user->save();

        Auth::login($user);
        // Nouvel identifiant de session et nouveau jeton CSRF : rien de la session anonyme ne survit à la connexion.
        $request->session()->regenerate();
        \App\Support\AlerteConnexion::signaler($user, $request, 'web');

        $request->session()->put('show_pwa_install_modal', true);

        $user->loadMissing(['enseignant', 'parent']);
        $idEcole = $user->idEcole ?: $user->enseignant?->id_ecole ?: $user->parent?->idEcole;

        // Retrieve school details bypassing global scopes
        $ecole = $idEcole ? \App\Models\Ecole::withoutGlobalScopes()->find($idEcole) : null;

        // Put necessary info in session like legacy did
        $request->session()->put([
            'idUtilisateur' => $user->idUtilisateur,
            'nomPrenom' => $user->nomPrenom,
            'email' => $user->email,
            'droit' => $user->droit,
            'idEcole' => $idEcole,
            'nomEcole' => $ecole->nomEcole ?? null,
            'typeEcole' => $ecole->typeEcole ?? null,
            'logoEcole' => $ecole->logoEcole ?? null,
        ]);

        if (in_array($user->droit, ['enseignant', 'parent'], true)) {
            $request->session()->forget('url.intended');

            return redirect()->route('dashboard');
        }

        if ($this->subscriptionIsBlocked($user, (int) $idEcole)) {
            $request->session()->forget('url.intended');

            return redirect()
                ->route('abonnements.index')
                ->with('open_subscription_renewal_modal', true)
                ->with('error', "Votre abonnement a expiré. Veuillez renouveler l'abonnement pour continuer.");
        }

        return redirect()->intended(route('dashboard'));
    }

    private function subscriptionIsBlocked(User $user, int $schoolId): bool
    {
        return SubscriptionGate::isBlockedForUser($user, $schoolId);
    }

    public function logout(Request $request)
    {
        $theme = Auth::user()?->theme_preference ?: 'vert';
        $locale = Auth::user()?->locale_preference
            ?: $request->session()->get('locale', $request->cookie('locale', config('app.fallback_locale', 'fr')));

        if (!array_key_exists($locale, config('app.supported_locales', []))) {
            $locale = config('app.fallback_locale', 'fr');
        }

        // Ce navigateur ne reçoit plus les notifications du compte qui se déconnecte.
        PushController::oublierAppareilDeLaSession($request);
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()
            ->route('login')
            ->withCookie(Cookie::make('locale', $locale, 60 * 24 * 365))
            ->withCookie(Cookie::make('theme_preference', $theme, 60 * 24 * 365));
    }
}
