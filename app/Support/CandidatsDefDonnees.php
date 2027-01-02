<?php

namespace App\Support;

use App\Models\Classe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Liste des candidats au DEF (modèle des CAP) : une ligne par élève de la classe d'examen du fondamental.
 * L'identité vient de la fiche de l'élève ; le reste est proposé par KalanNet (pays de l'école, parents, années tirées
 * des redoublements enregistrés, option selon l'école) et l'école le corrige ou le complète avant d'imprimer.
 */
class CandidatsDefDonnees
{
    /** Champs complétés par l'école, enregistrés par élève. */
    public const CHAMPS = [
        'prenom', 'nom', 'sexe', 'jour', 'mois', 'annee', 'lieu',
        'nationalite', 'prenom_pere', 'nom_pere', 'prenom_mere', 'nom_mere', 'option',
        'annee_recrutement', 'annee_7e', 'ajournement', 'ref_ajournement', 'sco_2c', 'sc_9e', 'statut_eleve',
    ];

    public const OPTIONS = ['Classique', 'Arabe'];

    public const STATUTS_ELEVE = ['Régulier', 'Libre'];

    public const STATUTS_ECOLE = ['Public', 'Privé', 'Communautaire', 'Médersa'];

    /** Classes de l'examen de fin du fondamental (DEF au Mali), dans l'ordre des noms. */
    public static function classes(int $idEcole)
    {
        return Classe::where('idEcole', $idEcole)->where('ordreEnseignement', 'fondamentale2')->orderBy('nom_classe')->get()
            ->filter(fn (Classe $c) => ExamenNational::pourClasse($c, $idEcole) !== null)->values();
    }

    public static function ecoleConcernee(?int $idEcole): bool
    {
        return $idEcole && !ModelesBulletin::estEcoleSante(DB::table('ecole')->where('idEcole', $idEcole)->value('typeEcole'))
            && self::classes($idEcole)->isNotEmpty();
    }

    /**
     * Lignes de la classe : identité de la fiche de l'élève, puis ce que l'école a enregistré, sinon la proposition
     * de KalanNet. Ordre alphabétique des noms, comme le demande le modèle.
     *
     * @param  array<int|string, array<string, mixed>>  $enregistrees
     * @return array<int, array<string, mixed>>
     */
    public static function lignes(Classe $classe, int $idAnnee, array $enregistrees = [], bool $recalculer = false): array
    {
        $idEcole = (int) $classe->idEcole;
        $eleves = DB::table('eleve')->where('id_ecole', $idEcole)->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)
            ->where('etat_dossier', 0)->orderBy('nom_eleve')->orderBy('prenom_eleve')->get();
        if ($eleves->isEmpty()) {
            return [];
        }
        $ids = $eleves->pluck('id_eleve');

        $parents = DB::table('ligneparents_eleves as l')->join('parents as p', 'p.id_parent', '=', 'l.id_parent')->whereIn('l.id_eleve', $ids)
            ->get(['l.id_eleve', 'l.lien_parent', 'p.nom_prenom_parent'])->groupBy('id_eleve');

        $debut = DB::table('anneescolaire')->where('id_anneeScolaire', $idAnnee)->value('date_debut');
        $anneeDebut = (int) substr((string) $debut, 0, 4);
        $doublees = DB::table('ligne_reinscription as lr')->join('reinscription as r', 'r.id_reinscription', '=', 'lr.id_reinscription')
            ->join('classe as c', 'c.id_classe', '=', 'lr.id_classe')->join('anneescolaire as a', 'a.id_anneeScolaire', '=', 'lr.id_annee')
            ->where('r.statut', 'redoublant')->whereIn('lr.id_eleve', $ids)->where('a.date_debut', '<=', $debut)
            ->orderBy('a.date_debut')->get(['lr.id_eleve', 'c.nom_classe'])->groupBy('id_eleve');

        $niveau = ExamenNational::extractClasseLevel($classe->nom_classe);
        $pays = Devise::resolvePays($idEcole);
        $nationalite = (string) ($pays->nom ?? $pays->nom_pays ?? '');
        $option = DB::table('ecole')->where('idEcole', $idEcole)->value('franco_arabe') ? 'Arabe' : 'Classique';

        $lignes = [];
        foreach ($eleves as $eleve) {
            $liens = $parents->get($eleve->id_eleve, collect());
            $parent = fn (array $mots) => $liens->first(fn ($p) => in_array(Str::lower(Str::ascii(trim((string) $p->lien_parent))), $mots, true))?->nom_prenom_parent;
            [$prenomPere, $nomPere] = self::separer($parent(['pere']), (string) $eleve->nom_eleve);
            [$prenomMere, $nomMere] = self::separer($parent(['mere']), null);

            $doublements = $doublees->get($eleve->id_eleve, collect())->map(fn ($d) => ExamenNational::extractClasseLevel($d->nom_classe))->filter()->values()->all();
            $annees = PropositionPassageDonnees::colonnesDetaillees($niveau, $doublements, $anneeDebut);
            $secondCycle = array_filter([$annees['annees_7'], $annees['annees_8'], $annees['annees_9']], fn ($n) => $n !== null);

            $propose = [
                'nationalite' => $nationalite,
                'prenom_pere' => $prenomPere,
                'nom_pere' => $nomPere,
                'prenom_mere' => $prenomMere,
                'nom_mere' => $nomMere,
                'option' => $option,
                'annee_recrutement' => $annees['annee_recrutement'],
                'annee_7e' => $annees['annee_7e'],
                // Une 9e déjà doublée : l'élève a été ajourné au DEF (à corriger par l'école au besoin).
                'ajournement' => ($annees['annees_9'] ?? 1) > 1 ? 'Oui' : 'Non',
                'ref_ajournement' => null,
                'sco_2c' => $secondCycle !== [] ? array_sum($secondCycle) : null,
                'sc_9e' => $annees['annees_9'],
                'statut_eleve' => 'Régulier',
            ];
            $date = (string) $eleve->date_naissance;
            $approx = DateNaissance::estApproximative($date);
            preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m);
            // Identité et naissance proposées d'après la fiche de l'élève ; l'école peut les corriger pour la liste.
            $propose = [
                'prenom' => (string) $eleve->prenom_eleve,
                'nom' => (string) $eleve->nom_eleve,
                'sexe' => PropositionPassageDonnees::fille($eleve->genre_eleve) ? 'F' : 'M',
                'jour' => $m[3] ?? null,
                'mois' => $m[2] ?? null,
                'annee' => $m[1] ?? ($approx ? trim(substr($date, strlen(DateNaissance::PREFIXE_VERS))) : null),
                'lieu' => DateNaissance::lieu($eleve->lieu_naiss),
            ] + $propose;
            $enregistree = $recalculer ? [] : array_intersect_key((array) ($enregistrees[$eleve->id_eleve] ?? []), array_flip(self::CHAMPS));
            $lignes[(int) $eleve->id_eleve] = ['id_eleve' => (int) $eleve->id_eleve, 'propose' => $propose] + $enregistree + $propose;
        }

        return $lignes;
    }

    /**
     * « Prénom(s) Nom » d'un parent en deux : le nom de famille de l'élève s'il y figure (au début ou à la fin),
     * sinon le dernier mot. Vide : [null, null].
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function separer(?string $complet, ?string $nomEleve): array
    {
        $complet = trim(preg_replace('/\s+/u', ' ', (string) $complet) ?? '');
        if ($complet === '') {
            return [null, null];
        }
        $nom = trim((string) $nomEleve);
        $cle = fn (string $t) => Str::lower(Str::ascii($t));
        if ($nom !== '' && $cle($complet) !== $cle($nom)) {
            if (str_ends_with($cle($complet), ' '.$cle($nom))) {
                return [trim(mb_substr($complet, 0, mb_strlen($complet) - mb_strlen($nom))), mb_substr($complet, -mb_strlen($nom))];
            }
            if (str_starts_with($cle($complet), $cle($nom).' ')) {
                return [trim(mb_substr($complet, mb_strlen($nom))), mb_substr($complet, 0, mb_strlen($nom))];
            }
        }
        $mots = explode(' ', $complet);
        if (count($mots) === 1) {
            return [null, $complet];
        }
        $dernier = array_pop($mots);

        return [implode(' ', $mots), $dernier];
    }

    /** En-tête du modèle : CAP, école, session (année de fin de l'année scolaire) et examen. */
    public static function entete(Classe $classe, object $annee, ?string $statutEcole = null): array
    {
        $ecole = DB::table('ecole as e')->leftJoin('cap as c', 'c.id_cap', '=', 'e.id_cap')->where('e.idEcole', $classe->idEcole)
            ->first(['e.nomEcole', 'e.nomFondamental', 'e.statut', 'e.franco_arabe', 'e.cap', 'c.nom_cap']);
        $fin = (int) substr((string) ($annee->date_fin ?? ''), 0, 4) ?: ((int) substr((string) ($annee->date_debut ?? ''), 0, 4) + 1);

        return [
            'cap' => $ecole->nom_cap ?: $ecole->cap,
            'ecole' => $ecole->nomFondamental ?: $ecole->nomEcole,
            'statut_ecole' => $statutEcole ?: self::statutEcole($ecole),
            'session' => $fin,
            'examen' => ExamenNational::pourClasse($classe, (int) $classe->idEcole) ?? 'DEF',
            'classe' => $classe->nom_classe,
            'annee' => $annee->annee,
        ];
    }

    private static function statutEcole(object $ecole): string
    {
        if ($ecole->franco_arabe) {
            return 'Médersa';
        }

        return $ecole->statut === 'public' ? 'Public' : 'Privé';
    }
}
