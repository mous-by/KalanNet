<?php

namespace App\Support\Universite;

use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\User;
use App\Support\SchemaExiste;
use Illuminate\Support\Collection;

/**
 * Licence côté parents (pas de compte étudiant) : résultats de l'enfant d'après la seule délibération arrêtée
 * — semestres, UE, crédits, dettes, décision — et ses relevés. Avis dans l'application à l'arrêt.
 */
class EspaceParent
{
    /** Enfants inscrits dans une classe de licence d'un établissement ouvert au supérieur. */
    public static function enfantsLicence(Collection $enfants): Collection
    {
        if (!SchemaExiste::colonne('ecole', 'enseignement_superieur')) {
            return collect();
        }
        $classes = Classe::withoutGlobalScopes()->whereIn('id_classe', $enfants->pluck('id_classe')->filter()->unique())
            ->where('mode_evaluation', Classe::MODE_LMD)->get()->keyBy('id_classe');
        if ($classes->isEmpty()) {
            return collect();
        }
        $ouvertes = Ecole::withoutGlobalScopes()->whereIn('idEcole', $classes->pluck('idEcole')->unique())
            ->where('enseignement_superieur', true)->pluck('idEcole')->map(fn ($id) => (int) $id)->all();

        return $enfants->filter(fn ($e) => ($c = $classes->get($e->id_classe)) && in_array((int) $c->idEcole, $ouvertes, true))
            ->map(fn ($e) => ['enfant' => $e, 'classe' => $classes->get($e->id_classe)])->values();
    }

    /** Année des résultats de l'enfant : celle de son inscription, sinon l'année affichée de l'établissement. */
    public static function anneeDe(Eleve $enfant, Classe $classe): ?AnneeScolaire
    {
        return ($enfant->id_annee ? AnneeScolaire::withoutGlobalScopes()->find($enfant->id_annee) : null)
            ?? \App\Support\AnneeAffichee::annee((int) $classe->idEcole);
    }

    /**
     * Résultats par enfant, pour le tableau de bord parent (web et application).
     *
     * @return Collection<int, array>
     */
    public static function resultats(Collection $enfants, bool $api = false): Collection
    {
        $calculs = [];

        return self::enfantsLicence($enfants)->map(function (array $x) use (&$calculs, $api) {
            ['enfant' => $enfant, 'classe' => $classe] = $x;
            $annee = self::anneeDe($enfant, $classe);
            $cle = $classe->id_classe.'-'.(int) $annee?->id_anneeScolaire;
            $r = $calculs[$cle] ??= new ResultatsLmd($classe, (int) $annee?->id_anneeScolaire);
            $ligne = [
                'id_eleve' => (int) $enfant->id_eleve,
                'nom' => trim($enfant->prenom_eleve.' '.$enfant->nom_eleve),
                'classe' => $classe->nom_classe,
                'annee' => $annee?->annee,
                'publie' => $r->estArretee(),
                'semestres' => [],
                'dettes' => [],
                'decision' => null,
                'moyenne' => null,
                'mention' => null,
                'credits' => null,
                'credits_acquis' => null,
                'releves' => [],
            ];
            if (!$ligne['publie'] || !$r->etudiants->contains('id_eleve', $enfant->id_eleve)) {
                $ligne['publie'] = false;

                return $ligne;
            }
            $c = $r->etudiant((int) $enfant->id_eleve);
            $chemin = fn (string $type) => $api
                ? "/parent/licence/{$enfant->id_eleve}/releve/{$type}"
                : route('parent.licence.releve', [$enfant->id_eleve, $type]);
            $ue = fn (array $u) => [
                'code' => $u['ue']->code,
                'intitule' => $u['ue']->intitule,
                'credits' => (int) $u['credits'],
                'moyenne' => $u['moyenne'],
                'statut' => $u['statut'],
                'libelle' => ResultatsLmd::LIBELLES_UE[$u['statut']] ?? '—',
                'capitalisee' => (bool) ($u['capitalisee'] ?? false),
            ];
            foreach ($c['semestres'] as $s => $sem) {
                $ligne['semestres'][] = [
                    'semestre' => 'S'.$s,
                    'moyenne' => $sem['moyenne'],
                    'credits' => (int) $sem['credits'],
                    'credits_acquis' => (int) $sem['credits_acquis'],
                    'valide' => $sem['valide'],
                    'mention' => $sem['mention'],
                    'ues' => array_values(array_map($ue, $sem['ues'])),
                ];
                $ligne['releves'][] = ['libelle' => 'Relevé S'.$s, 'url' => $chemin('S'.$s)];
            }
            $ligne['releves'][] = ['libelle' => 'Relevé annuel', 'url' => $chemin('annee')];
            $ligne['dettes'] = array_values(array_map($ue, $c['dettes']));
            $ligne['decision'] = ResultatsLmd::DECISIONS[$c['annee']['decision']] ?? $c['annee']['decision'];
            $ligne['code_decision'] = $c['annee']['decision'];
            $ligne['moyenne'] = $c['annee']['moyenne'];
            $ligne['mention'] = $c['annee']['mention'];
            $ligne['credits'] = (int) $c['annee']['credits'];
            $ligne['credits_acquis'] = (int) $c['annee']['credits_acquis'];

            return $ligne;
        })->values();
    }

    /** À l'arrêt de la délibération : chaque parent ayant un compte reçoit la décision de son enfant dans l'application. */
    public static function notifierArret(Classe $classe, ?AnneeScolaire $annee, ResultatsLmd $resultats): int
    {
        if (!SchemaExiste::table('app_notifications') || !$resultats->estArretee()) {
            return 0;
        }
        $envoyes = 0;
        $calcul = $resultats->tous();
        Eleve::withoutGlobalScopes()->with('parents')->whereIn('id_eleve', $resultats->etudiants->pluck('id_eleve'))->get()
            ->each(function (Eleve $eleve) use ($calcul, $classe, $annee, &$envoyes) {
                $a = $calcul[$eleve->id_eleve]['annee'] ?? null;
                if (!$a) {
                    return;
                }
                $moyenne = $a['moyenne'] === null ? '' : ', moyenne '.number_format($a['moyenne'], 2, ',', '').'/20';
                $message = "{$eleve->prenom_eleve} {$eleve->nom_eleve} — {$classe->nom_classe}".($annee ? " ({$annee->annee})" : '')
                    .' : '.(ResultatsLmd::DECISIONS[$a['decision']] ?? $a['decision']).$moyenne
                    .", {$a['credits_acquis']}/{$a['credits']} crédits.";
                $comptes = User::withoutGlobalScopes()->whereIn('id_parent', $eleve->parents->pluck('id_parent'))->where('statut', 1)->pluck('idUtilisateur');
                foreach ($comptes as $idUtilisateur) {
                    AppNotification::create([
                        'user_id' => $idUtilisateur,
                        'type' => 'universite',
                        'title' => 'Résultats de la délibération',
                        'message' => $message,
                        'link' => route('dashboard', [], false).'#licence-parent',
                        'data' => ['event' => 'LMD_RESULT', 'id_eleve' => $eleve->id_eleve, 'id_classe' => $classe->id_classe],
                    ]);
                    $envoyes++;
                }
            });

        return $envoyes;
    }
}
