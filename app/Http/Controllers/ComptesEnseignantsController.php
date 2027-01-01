<?php

namespace App\Http\Controllers;

use App\Models\Ecole;
use App\Models\Enseignant;
use App\Rules\PaysPhone;
use App\Services\Enseignants\ComptesEnseignants;
use App\Support\MotDePasse;
use App\Support\Telephone;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Comptes des enseignants : demande par le lien de l'école (page publique), validation par l'Admin ou qui a la
 * permission dédiée, et création en groupe avec une fiche à découper.
 */
class ComptesEnseignantsController extends Controller
{
    /** Envois du formulaire public au plus : par adresse IP (par heure) et par lien d'école (par heure). */
    private const ENVOIS_PAR_IP = 5;
    private const ENVOIS_PAR_ECOLE = 120;

    /** Délai minimal (secondes) entre l'ouverture du formulaire et son envoi : un robot va plus vite. */
    private const DELAI_MINIMAL = 4;

    public function __construct(private ComptesEnseignants $comptes)
    {
    }

    // ───────────── Page publique ─────────────

    public function formulaire(string $code)
    {
        $ecole = $this->comptes->ecoleParCode($code) ?? abort(404);

        return response()->view('comptes-enseignants.inscription', [
            'ecole' => $ecole,
            'code' => $code,
            'jeton' => Crypt::encryptString($code.'|'.now()->timestamp),
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function demander(Request $request, string $code)
    {
        $ecole = $this->comptes->ecoleParCode($code) ?? abort(404);

        $cleIp = 'inscription-enseignant-ip:'.$request->ip();
        $cleEcole = 'inscription-enseignant-ecole:'.$ecole->idEcole;
        if (RateLimiter::tooManyAttempts($cleIp, self::ENVOIS_PAR_IP) || RateLimiter::tooManyAttempts($cleEcole, self::ENVOIS_PAR_ECOLE)) {
            return back()->withInput($request->except('pwd', 'pwd_confirmation'))
                ->withErrors(['nom' => 'Trop de demandes envoyées. Réessayez dans une heure.']);
        }

        // Champ piège (invisible pour une personne) et délai minimal : un robot est renvoyé sans rien enregistrer.
        if ($request->filled('site_web') || !$this->jetonValide((string) $request->input('jeton'), $code)) {
            RateLimiter::hit($cleIp, 3600);

            return redirect()->route('inscription-enseignant.formulaire', $code)->withErrors(['nom' => 'Le formulaire a expiré : remplissez-le de nouveau.']);
        }

        if ($request->filled('telephone')) {
            $request->merge(['telephone' => Telephone::normalize((string) $request->input('telephone'), $ecole)]);
        }
        $data = $request->validate([
            'nom' => ['required', 'string', 'min:3', 'max:150', 'regex:/^[\pL\pM\s\'’.\-]+$/u'],
            'telephone' => ['required', 'string', 'max:20', new PaysPhone($ecole)],
            'email' => ['nullable', 'email', 'max:150'],
            'pwd' => ['required', 'string', 'max:100', 'confirmed', MotDePasse::regle()],
        ], [
            'nom.regex' => 'Le nom ne doit contenir que des lettres.',
            'pwd.confirmed' => 'Les deux mots de passe ne sont pas identiques.',
        ], ['nom' => 'nom et prénom', 'telephone' => 'téléphone', 'pwd' => 'mot de passe']);

        RateLimiter::hit($cleIp, 3600);
        RateLimiter::hit($cleEcole, 3600);
        $reference = $this->comptes->demander($ecole, $data, $request->ip());

        return redirect()->route('inscription-enseignant.envoyee', $code)->with('demande_reference', $reference);
    }

    public function envoyee(string $code)
    {
        $ecole = $this->comptes->ecoleParCode($code) ?? abort(404);
        $reference = session('demande_reference') ?? abort(404);

        return response()->view('comptes-enseignants.envoyee', compact('ecole', 'reference'))->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function jetonValide(string $jeton, string $code): bool
    {
        try {
            [$codeJeton, $moment] = explode('|', Crypt::decryptString($jeton), 2);
        } catch (\Throwable) {
            return false;
        }
        $age = now()->timestamp - (int) $moment;

        return hash_equals($code, $codeJeton) && $age >= self::DELAI_MINIMAL && $age <= 6 * 3600;
    }

    // ───────────── Page de l'école ─────────────

    public function index(Request $request)
    {
        $ecole = $this->ecole();
        $statut = in_array($request->query('statut'), ['en_attente', 'validee', 'refusee', 'toutes'], true) ? $request->query('statut') : 'en_attente';
        $ouvertJusquAu = $this->comptes->ouvertJusquAu($ecole);
        $lien = $ouvertJusquAu ? route('inscription-enseignant.formulaire', $this->comptes->code($ecole)) : null;
        $sansCompte = $this->sansCompte($ecole);

        return view('comptes-enseignants.index', [
            'ecole' => $ecole,
            'statut' => $statut,
            'demandes' => $this->comptes->demandes((int) $ecole->idEcole, $statut),
            'enAttente' => $this->comptes->nombreEnAttente((int) $ecole->idEcole),
            'ouvertJusquAu' => $ouvertJusquAu,
            'lien' => $lien,
            'qr' => $lien ? 'data:image/png;base64,'.base64_encode((new Builder())->build(writer: new PngWriter(), data: $lien, size: 220, margin: 4)->getString()) : null,
            'fiches' => Enseignant::query()->where('id_ecole', $ecole->idEcole)->where('is_deleted', 0)->orderBy('nom_prenom_enseignant')->get(['id_enseignant', 'nom_prenom_enseignant', 'telephone_enseignant']),
            'sansCompte' => $sansCompte,
            'joursOuverture' => ComptesEnseignants::JOURS_OUVERTURE,
            'joursMax' => ComptesEnseignants::JOURS_OUVERTURE_MAX,
        ]);
    }

    /** Affiche A4 à imprimer et à poser en salle des professeurs : grand QR code, lien écrit, étapes. */
    public function affiche()
    {
        $ecole = $this->ecole();
        $ouvertJusquAu = $this->comptes->ouvertJusquAu($ecole);
        if (!$ouvertJusquAu) {
            return redirect()->route('comptes-enseignants.index')->with('error', "Ouvrez d'abord le lien : l'affiche montre le QR code du lien ouvert.");
        }
        $lien = route('inscription-enseignant.formulaire', $this->comptes->code($ecole));
        $logo = !empty($ecole->logoEcole) && is_file($f = public_path(ltrim($ecole->logoEcole, '/'))) ? $f : null;

        $pdf = Pdf::loadView('pdf.comptes-enseignants-affiche', [
            'ecole' => $ecole,
            'lien' => $lien,
            'logo' => $logo,
            'ouvertJusquAu' => $ouvertJusquAu,
            'qr' => 'data:image/png;base64,'.base64_encode((new Builder())->build(writer: new PngWriter(), data: $lien, size: 700, margin: 10)->getString()),
        ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="affiche-comptes-enseignants.pdf"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
        ]);
    }

    public function lien(Request $request)
    {
        $ecole = $this->ecole();
        $data = $request->validate([
            'action' => 'required|in:ouvrir,fermer,changer',
            'jours' => 'nullable|integer|min:1|max:'.ComptesEnseignants::JOURS_OUVERTURE_MAX,
        ]);
        $message = match ($data['action']) {
            'ouvrir' => (function () use ($ecole, $data) {
                $this->comptes->ouvrir($ecole, (int) ($data['jours'] ?? ComptesEnseignants::JOURS_OUVERTURE));

                return 'Lien ouvert jusqu\'au '.$this->comptes->ouvertJusquAu($ecole)?->format('d/m/Y à H:i').'.';
            })(),
            'fermer' => (function () use ($ecole) {
                $this->comptes->fermer($ecole);

                return 'Lien fermé : plus personne ne peut envoyer de demande.';
            })(),
            'changer' => (function () use ($ecole) {
                $this->comptes->regenerer($ecole);

                return 'Nouveau lien créé : l\'ancien lien et l\'ancien QR code ne marchent plus.';
            })(),
        };

        return redirect()->route('comptes-enseignants.index')->with('success', $message);
    }

    public function traiter(Request $request)
    {
        $ecole = $this->ecole();
        $data = $request->validate([
            'action' => 'required|in:valider,refuser',
            'ids' => 'required|array|min:1|max:300',
            'ids.*' => 'integer',
            'fiche' => 'nullable|array',
            'fiche.*' => ['nullable', 'regex:/^(nouvelle|\d+)$/'],
            'motif' => 'nullable|string|max:255',
        ], ['ids.required' => 'Cochez au moins une demande.']);

        if ($data['action'] === 'refuser') {
            $n = $this->comptes->refuser((int) $ecole->idEcole, $data['ids'], Auth::user(), $data['motif'] ?? null);

            return back()->with('success', $n.' demande(s) refusée(s).');
        }

        // Fiches choisies : seulement celles que l'utilisateur voit (ordres d'enseignement d'un gestionnaire).
        $visibles = Enseignant::query()->pluck('id_enseignant')->flip();
        $choix = collect($data['fiche'] ?? [])->filter(fn ($v) => $v === 'nouvelle' || ($v && $visibles->has((int) $v)))->all();
        $resultat = $this->comptes->valider((int) $ecole->idEcole, $data['ids'], Auth::user(), $choix);

        $retour = back()->with('success', $resultat['validees'].' compte(s) ouvert(s) : chaque enseignant se connecte avec son téléphone et le mot de passe qu\'il a choisi.');

        return $resultat['ignorees'] ? $retour->with('error', 'Non validées : '.implode(' ; ', $resultat['ignorees']).'.') : $retour;
    }

    /** Création en groupe : fiche PDF à découper, produite une seule fois (les mots de passe ne sont gardés nulle part). */
    public function creerEnGroupe(Request $request)
    {
        $ecole = $this->ecole();
        $cle = 'comptes-enseignants-groupe:'.Auth::id();
        if (RateLimiter::tooManyAttempts($cle, 5)) {
            return back()->with('error', 'Trop de tentatives. Réessayez dans quelques minutes.');
        }
        $data = $request->validate([
            'enseignants' => 'required|array|min:1|max:500',
            'enseignants.*' => 'integer',
            'pwd_confirmation_admin' => 'required|string',
        ], [
            'enseignants.required' => 'Cochez au moins un enseignant.',
            'pwd_confirmation_admin.required' => 'Redonnez votre mot de passe pour créer les comptes.',
        ]);
        if (!Hash::check($data['pwd_confirmation_admin'], (string) Auth::user()->pwd)) {
            RateLimiter::hit($cle, 600);

            return back()->withErrors(['pwd_confirmation_admin' => 'Mot de passe incorrect : saisissez le mot de passe du compte connecté ('.Auth::user()->nomPrenom.'), celui qui sert à vous connecter à KalanNet.']);
        }
        RateLimiter::clear($cle);

        $ids = $this->sansCompte($ecole)->whereIn('id_enseignant', array_map('intval', $data['enseignants']))->pluck('id_enseignant')->all();
        $resultat = $this->comptes->creerEnGroupe($ecole, $ids);
        if ($resultat['comptes'] === []) {
            return back()->with('error', 'Aucun compte créé'.($resultat['ignores'] ? ' : '.implode(' ; ', $resultat['ignores']) : '').'.');
        }

        $pdf = Pdf::loadView('pdf.comptes-enseignants-fiche', [
            'ecole' => $ecole,
            'comptes' => $resultat['comptes'],
            'ignores' => $resultat['ignores'],
            'site' => rtrim(config('app.url'), '/'),
            'finValidite' => now()->addHours(ComptesEnseignants::DUREE_FICHE_HEURES)->format('d/m/Y à H:i'),
        ])->setPaper('a4');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="comptes-enseignants-'.now()->format('Y-m-d-His').'.pdf"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private',
            'Pragma' => 'no-cache',
        ]);
    }

    // ───────────── Outils ─────────────

    private function ecole(): Ecole
    {
        $user = Auth::user();
        abort_unless(ComptesEnseignants::peutValider($user), 403);
        $idEcole = (int) (session('idEcole') ?: $user->idEcole);
        abort_if($idEcole <= 0, 403);

        return Ecole::withoutGlobalScopes()->findOrFail($idEcole);
    }

    /** Enseignants sans compte que l'utilisateur voit (un gestionnaire : ceux de ses ordres d'enseignement). */
    private function sansCompte(Ecole $ecole)
    {
        $visibles = Enseignant::query()->pluck('id_enseignant')->flip();

        return $this->comptes->sansCompte((int) $ecole->idEcole)->filter(fn ($e) => $visibles->has($e->id_enseignant))->values();
    }
}
