<?php

namespace App\Services\Enseignants;

use App\Http\Controllers\ConfigurationController;
use App\Models\Ecole;
use App\Models\Enseignant;
use App\Models\User;
use App\Support\MotDePasse;
use App\Support\Telephone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Comptes des enseignants sans rien envoyer (ni WhatsApp, ni SMS, ni e-mail) :
 * - l'enseignant demande son compte par le lien de son école et choisit son mot de passe ; l'Admin, ou qui a la
 *   permission « comptes_enseignants_valider », valide (une ou plusieurs demandes à la fois) ; l'enseignant se
 *   connecte alors avec son téléphone et son mot de passe ;
 * - ou l'école crée d'un coup les comptes des enseignants qui n'en ont pas, avec une fiche PDF à découper
 *   (identifiant et mot de passe temporaire de chacun).
 *
 * Le lien (ou son QR code) peut circuler hors de l'école, d'où :
 * - aucun compte sans validation, et un compte enseignant seulement (droits par défaut de l'enseignant) ;
 * - lien fermé par défaut, ouvert le temps voulu par l'école, et qu'on peut changer (l'ancien ne marche plus) ;
 * - la page publique ne dit jamais si un numéro a déjà un compte ;
 * - chaque demande a un code, montré à l'enseignant, à vérifier avec lui avant de valider ;
 * - deux demandes en attente pour un même numéro : validation bloquée tant que l'école n'a pas refusé l'intruse ;
 * - une demande dont le téléphone n'est sur aucune fiche enseignant n'est validée que si l'école le choisit.
 */
class ComptesEnseignants
{
    public const PERMISSION = 'comptes_enseignants_valider';

    /** Mot de passe temporaire de la fiche à découper : le temps de la distribuer. */
    public const DUREE_FICHE_HEURES = 7 * 24;

    /** Demandes en attente au plus, par école et par numéro : au-delà, rien n'est enregistré (sans le dire). */
    public const MAX_EN_ATTENTE_ECOLE = 500;
    public const MAX_EN_ATTENTE_NUMERO = 3;

    /** Durée d'ouverture du lien proposée (jours), et au plus. */
    public const JOURS_OUVERTURE = 7;
    public const JOURS_OUVERTURE_MAX = 30;

    public static function peutValider(?User $user): bool
    {
        return $user && (in_array($user->droit, ['SupAdmin', 'Admin'], true) || $user->userHasPermission(self::PERMISSION));
    }

    /** Code du lien d'inscription de l'école (créé à la première demande). */
    public function code(Ecole $ecole): string
    {
        $code = DB::table('ecole')->where('idEcole', $ecole->idEcole)->value('code_inscription_enseignants');

        return $code ?: $this->regenerer($ecole);
    }

    /** Nouveau lien : l'ancien ne marche plus (par exemple s'il a circulé hors de l'école). */
    public function regenerer(Ecole $ecole): string
    {
        do {
            $code = Str::lower(Str::random(10));
        } while (DB::table('ecole')->where('code_inscription_enseignants', $code)->exists());
        DB::table('ecole')->where('idEcole', $ecole->idEcole)->update(['code_inscription_enseignants' => $code]);

        return $code;
    }

    /** Fin d'ouverture du lien, ou null s'il est fermé. */
    public function ouvertJusquAu(Ecole $ecole): ?\Illuminate\Support\Carbon
    {
        $fin = DB::table('ecole')->where('idEcole', $ecole->idEcole)->value('inscription_enseignants_jusqu_au');

        return $fin && now()->lt($fin) ? \Illuminate\Support\Carbon::parse($fin) : null;
    }

    public function ouvrir(Ecole $ecole, int $jours): void
    {
        $this->code($ecole);
        $jours = max(1, min(self::JOURS_OUVERTURE_MAX, $jours));
        DB::table('ecole')->where('idEcole', $ecole->idEcole)->update(['inscription_enseignants_jusqu_au' => now()->addDays($jours)]);
    }

    public function fermer(Ecole $ecole): void
    {
        DB::table('ecole')->where('idEcole', $ecole->idEcole)->update(['inscription_enseignants_jusqu_au' => null]);
    }

    /** École du lien, seulement s'il est ouvert (fermé ou inconnu : même réponse, rien à deviner). */
    public function ecoleParCode(string $code): ?Ecole
    {
        if (!preg_match('/^[a-z0-9]{10}$/', $code)) {
            return null;
        }

        return Ecole::withoutGlobalScopes()->where('code_inscription_enseignants', $code)
            ->whereNotNull('inscription_enseignants_jusqu_au')->where('inscription_enseignants_jusqu_au', '>', now())->first();
    }

    /**
     * Demande d'un enseignant. Renvoie le code de la demande, à montrer à l'enseignant. La réponse est la même
     * quoi qu'il arrive (compte déjà ouvert avec ce numéro, trop de demandes) : la page publique ne renseigne
     * personne sur les comptes de l'école. Une nouvelle demande ne remplace jamais une demande en attente :
     * elle s'y ajoute, et l'école voit le doublon.
     */
    public function demander(Ecole $ecole, array $data, ?string $ip = null): string
    {
        $reference = self::nouvelleReference();
        $idEcole = (int) $ecole->idEcole;
        $telephone = Telephone::normalize($data['telephone'], $ecole);
        $enAttente = DB::table('demandes_comptes_enseignants')->where('id_ecole', $idEcole)->where('statut', 'en_attente');
        if ($this->compteExistant($idEcole, $telephone)
            || (clone $enAttente)->count() >= self::MAX_EN_ATTENTE_ECOLE
            || (clone $enAttente)->where('telephone', $telephone)->count() >= self::MAX_EN_ATTENTE_NUMERO) {
            return $reference;
        }
        DB::table('demandes_comptes_enseignants')->insert([
            'id_ecole' => $idEcole,
            'id_enseignant' => $this->ficheParTelephone($idEcole, $telephone)?->id_enseignant,
            'nom' => mb_substr(trim(preg_replace('/\s+/u', ' ', $data['nom'])), 0, 150),
            'telephone' => $telephone,
            'email' => trim((string) ($data['email'] ?? '')) ?: null,
            'pwd' => Hash::make($data['pwd']),
            'statut' => 'en_attente',
            'reference' => $reference,
            'ip' => $ip,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $reference;
    }

    /** 6 caractères faciles à lire et à dicter (sans 0/O, 1/I). */
    public static function nouvelleReference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $ref = '';
        for ($i = 0; $i < 6; $i++) {
            $ref .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $ref;
    }

    /** Demandes de l'école (en attente d'abord), avec la fiche enseignant trouvée. */
    public function demandes(int $idEcole, string $statut = 'en_attente'): Collection
    {
        $demandes = DB::table('demandes_comptes_enseignants')->where('id_ecole', $idEcole)
            ->when($statut !== 'toutes', fn ($q) => $q->where('statut', $statut))
            ->orderByRaw("CASE WHEN statut = 'en_attente' THEN 0 ELSE 1 END")->orderByDesc('updated_at')->limit(300)->get();
        $fiches = Enseignant::withoutGlobalScopes()->whereIn('id_enseignant', $demandes->pluck('id_enseignant')->filter())->get()->keyBy('id_enseignant');
        $doublons = $this->numerosEnDoublon($idEcole);

        return $demandes->map(function ($d) use ($fiches, $doublons) {
            $d->fiche = $d->id_enseignant ? $fiches->get($d->id_enseignant) : null;
            $d->doublon = $d->statut === 'en_attente' && isset($doublons[$d->telephone]);
            // Nom saisi différent de celui de la fiche trouvée par le téléphone : à vérifier.
            $d->nom_different = $d->fiche && !self::memesNoms($d->nom, (string) $d->fiche->nom_prenom_enseignant);

            return $d;
        });
    }

    /** Numéros qui ont plusieurs demandes en attente. */
    private function numerosEnDoublon(int $idEcole): array
    {
        return DB::table('demandes_comptes_enseignants')->where('id_ecole', $idEcole)->where('statut', 'en_attente')
            ->groupBy('telephone')->havingRaw('COUNT(*) > 1')->pluck('telephone')->flip()->all();
    }

    /** Mêmes mots, sans tenir compte des accents, de la casse ni de l'ordre (« TRAORE Awa » = « Awa Traoré »). */
    public static function memesNoms(string $a, string $b): bool
    {
        $mots = function (string $nom) {
            $mots = preg_split('/[^a-z]+/', Str::lower(Str::ascii($nom)), -1, PREG_SPLIT_NO_EMPTY);
            sort($mots);

            return $mots;
        };

        return $mots($a) === $mots($b);
    }

    public function nombreEnAttente(int $idEcole): int
    {
        return DB::table('demandes_comptes_enseignants')->where('id_ecole', $idEcole)->where('statut', 'en_attente')->count();
    }

    /**
     * Valide des demandes : compte ouvert avec le mot de passe choisi par l'enseignant. Fiche enseignant : celle
     * trouvée par le téléphone, ou celle choisie par l'école ($fichesChoisies : [id_demande => id_enseignant], ou
     * « nouvelle » pour créer la fiche avec le nom et le téléphone de la demande). Sans fiche ni choix : ignorée.
     *
     * @return array{validees: int, ignorees: array<int, string>}
     */
    public function valider(int $idEcole, array $ids, User $valideur, array $fichesChoisies = []): array
    {
        $validees = 0;
        $ignorees = [];
        $demandes = DB::table('demandes_comptes_enseignants')->where('id_ecole', $idEcole)->whereIn('id', array_map('intval', $ids))->where('statut', 'en_attente')->get();
        $doublons = $this->numerosEnDoublon($idEcole);
        foreach ($demandes as $d) {
            try {
                if (isset($doublons[$d->telephone])) {
                    throw new \RuntimeException('plusieurs demandes pour ce numéro : refusez celles qui ne sont pas de l\'enseignant');
                }
                DB::transaction(function () use ($d, $idEcole, $valideur, $fichesChoisies) {
                    if ($this->compteExistant($idEcole, $d->telephone)) {
                        throw new \RuntimeException('un compte existe déjà avec ce numéro');
                    }
                    $choix = (string) ($fichesChoisies[$d->id] ?? '');
                    if ($choix === 'nouvelle') {
                        $fiche = $this->creerFiche($idEcole, $d);
                    } else {
                        $idFiche = (int) $choix ?: (int) $d->id_enseignant;
                        if (!$idFiche) {
                            throw new \RuntimeException('aucune fiche enseignant avec ce numéro : choisissez la fiche, ou « créer la fiche »');
                        }
                        $fiche = Enseignant::withoutGlobalScopes()->where('id_ecole', $idEcole)->where('is_deleted', 0)->find($idFiche);
                        if (!$fiche) {
                            throw new \RuntimeException('fiche enseignant introuvable');
                        }
                    }
                    if (User::withoutGlobalScopes()->where('id_enseignant', $fiche->id_enseignant)->exists()) {
                        throw new \RuntimeException('cet enseignant a déjà un compte');
                    }
                    $user = User::withoutGlobalScopes()->create([
                        'id_enseignant' => $fiche->id_enseignant,
                        'nomPrenom' => $fiche->nom_prenom_enseignant ?: $d->nom,
                        'email' => $this->emailLibre($d->email ?: $fiche->email_enseignant),
                        'fonction' => 'enseignant',
                        'telephone' => $d->telephone,
                        'genre' => $fiche->genre_enseignant,
                        'droit' => 'enseignant',
                        'idEcole' => $idEcole,
                        'image' => $fiche->avatar_enseignant ?: 'default.png',
                        'statut' => 1,
                        // Mot de passe choisi par l'enseignant lui-même : rien à changer à la première connexion.
                        'pwd' => $d->pwd,
                        'doit_changer_mdp' => false,
                        'mdp_temporaire_expire_at' => null,
                    ]);
                    app(ConfigurationController::class)->syncDefaultPermissions($user, 0);
                    DB::table('demandes_comptes_enseignants')->where('id', $d->id)->update([
                        'statut' => 'validee', 'id_enseignant' => $fiche->id_enseignant, 'id_utilisateur' => $user->idUtilisateur,
                        'traitee_par' => $valideur->idUtilisateur, 'traitee_le' => now(), 'updated_at' => now(),
                    ]);
                });
                $validees++;
            } catch (\RuntimeException $e) {
                $ignorees[] = $d->nom.' ('.$e->getMessage().')';
            }
        }

        return ['validees' => $validees, 'ignorees' => $ignorees];
    }

    public function refuser(int $idEcole, array $ids, User $valideur, ?string $motif): int
    {
        return DB::table('demandes_comptes_enseignants')->where('id_ecole', $idEcole)->whereIn('id', array_map('intval', $ids))->where('statut', 'en_attente')
            ->update(['statut' => 'refusee', 'motif' => $motif ? mb_substr(trim($motif), 0, 255) : null,
                'traitee_par' => $valideur->idUtilisateur, 'traitee_le' => now(), 'updated_at' => now()]);
    }

    /** Demande en attente (ou refusée) qui correspond à ce téléphone et à ce mot de passe : message à la connexion. */
    public function demandeDe(string $identifiant, string $motDePasse): ?object
    {
        $telephone = Telephone::normalize(trim($identifiant));
        $demandes = DB::table('demandes_comptes_enseignants')->where('telephone', $telephone)
            ->whereIn('statut', ['en_attente', 'refusee'])->orderByDesc('updated_at')->limit(5)->get();

        return $demandes->first(fn ($d) => Hash::check($motDePasse, $d->pwd));
    }

    /** Message à la connexion quand l'identifiant et le mot de passe sont ceux d'une demande pas encore validée. */
    public function messageConnexion(string $identifiant, string $motDePasse): ?string
    {
        if ($motDePasse === '' || trim($identifiant) === '' || str_contains($identifiant, '@')) {
            return null;
        }
        $demande = $this->demandeDe($identifiant, $motDePasse);

        return match ($demande?->statut) {
            'en_attente' => "Votre demande de compte est en attente de validation par votre établissement.",
            'refusee' => "Votre demande de compte a été refusée par votre établissement. Rapprochez-vous de lui.",
            default => null,
        };
    }

    /** Enseignants actifs de l'école sans compte : ceux que la création en groupe peut servir. */
    public function sansCompte(int $idEcole): Collection
    {
        $avecCompte = User::withoutGlobalScopes()->whereNotNull('id_enseignant')->pluck('id_enseignant')->flip();

        return Enseignant::withoutGlobalScopes()->where('id_ecole', $idEcole)->where('is_deleted', 0)
            ->orderBy('nom_prenom_enseignant')->get()
            ->reject(fn ($e) => $avecCompte->has($e->id_enseignant))
            ->values();
    }

    /**
     * Crée d'un coup les comptes des enseignants choisis (sans compte) : identifiant = téléphone, mot de passe
     * temporaire à changer à la première connexion, valable le temps de distribuer la fiche.
     *
     * @return array{comptes: array<int, array{nom: string, identifiant: string, mot_de_passe: string}>, ignores: array<int, string>}
     */
    public function creerEnGroupe(Ecole $ecole, array $idsEnseignants): array
    {
        $comptes = [];
        $ignores = [];
        $fiches = $this->sansCompte((int) $ecole->idEcole)->whereIn('id_enseignant', array_map('intval', $idsEnseignants));
        foreach ($fiches as $fiche) {
            $telephone = trim((string) $fiche->telephone_enseignant) !== '' ? Telephone::normalize($fiche->telephone_enseignant, $ecole) : '';
            if ($telephone === '') {
                $ignores[] = $fiche->nom_prenom_enseignant.' (pas de téléphone sur sa fiche)';
                continue;
            }
            if ($this->compteExistant((int) $ecole->idEcole, $telephone)) {
                $ignores[] = $fiche->nom_prenom_enseignant.' (numéro déjà utilisé par un autre compte)';
                continue;
            }
            $motDePasse = MotDePasse::temporaire();
            DB::transaction(function () use ($fiche, $ecole, $telephone, $motDePasse) {
                $user = User::withoutGlobalScopes()->create([
                    'id_enseignant' => $fiche->id_enseignant,
                    'nomPrenom' => $fiche->nom_prenom_enseignant,
                    'email' => $this->emailLibre($fiche->email_enseignant),
                    'fonction' => 'enseignant',
                    'telephone' => $telephone,
                    'genre' => $fiche->genre_enseignant,
                    'droit' => 'enseignant',
                    'idEcole' => $ecole->idEcole,
                    'image' => $fiche->avatar_enseignant ?: 'default.png',
                    'statut' => 1,
                ] + array_merge(MotDePasse::champsTemporaire($motDePasse), ['mdp_temporaire_expire_at' => now()->addHours(self::DUREE_FICHE_HEURES)]));
                app(ConfigurationController::class)->syncDefaultPermissions($user, 0);
                // Une demande en attente de cet enseignant n'a plus d'objet.
                DB::table('demandes_comptes_enseignants')->where('id_ecole', $ecole->idEcole)->where('telephone', $telephone)
                    ->where('statut', 'en_attente')->update(['statut' => 'validee', 'id_enseignant' => $fiche->id_enseignant,
                        'id_utilisateur' => $user->idUtilisateur, 'traitee_le' => now(), 'updated_at' => now()]);
            });
            $comptes[] = ['nom' => (string) $fiche->nom_prenom_enseignant, 'identifiant' => $telephone, 'mot_de_passe' => $motDePasse];
        }

        return ['comptes' => $comptes, 'ignores' => $ignores];
    }

    private function compteExistant(int $idEcole, string $telephone): bool
    {
        return User::withoutGlobalScopes()->where('idEcole', $idEcole)->where('telephone', $telephone)->exists();
    }

    /** Fiche enseignant de l'école (active, sans compte) dont le téléphone est celui donné. */
    private function ficheParTelephone(int $idEcole, string $telephone): ?Enseignant
    {
        $avecCompte = User::withoutGlobalScopes()->whereNotNull('id_enseignant')->pluck('id_enseignant')->flip();

        return Enseignant::withoutGlobalScopes()->where('id_ecole', $idEcole)->where('is_deleted', 0)->whereNotNull('telephone_enseignant')->get()
            ->first(fn ($e) => !$avecCompte->has($e->id_enseignant) && Telephone::normalize((string) $e->telephone_enseignant, $idEcole) === $telephone);
    }

    private function creerFiche(int $idEcole, object $demande): Enseignant
    {
        $base = 'ENS-'.$idEcole.'-'.substr(preg_replace('/\D/', '', $demande->telephone), -6);
        $matricule = $base;
        for ($i = 2; Enseignant::withoutGlobalScopes()->where('matricule', $matricule)->exists(); $i++) {
            $matricule = $base.'-'.$i;
        }

        return Enseignant::withoutGlobalScopes()->create([
            'nom_prenom_enseignant' => $demande->nom,
            'telephone_enseignant' => $demande->telephone,
            'email_enseignant' => $demande->email,
            'matricule' => $matricule,
            'id_ecole' => $idEcole,
            'is_deleted' => 0,
        ]);
    }

    /** L'e-mail est facultatif ; déjà pris par un autre compte, il n'est pas repris. */
    private function emailLibre(?string $email): ?string
    {
        $email = trim((string) $email);

        return $email !== '' && !User::withoutGlobalScopes()->where('email', $email)->exists() ? $email : null;
    }
}
