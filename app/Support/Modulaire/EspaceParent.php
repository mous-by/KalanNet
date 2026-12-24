<?php

namespace App\Support\Modulaire;

use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\ModuleFormation;
use App\Models\NoteModule;
use App\Models\SessionModule;
use App\Models\User;
use App\Support\SchemaExiste;
use Illuminate\Support\Collection;

/**
 * Formation modulaire côté parents : pas de bulletin, mais les modules de l'enfant (note retenue, Validé ou
 * Session), la moyenne et la mention, d'après les seules sessions arrêtées. Avis dans l'application à l'arrêt.
 */
class EspaceParent
{
    /** Enfants inscrits dans une cohorte modulaire d'une école ouverte au modulaire. */
    public static function enfantsModulaires(Collection $enfants): Collection
    {
        $classes = Classe::withoutGlobalScopes()->whereIn('id_classe', $enfants->pluck('id_classe')->filter()->unique())
            ->where('mode_evaluation', Classe::MODE_MODULAIRE)->get()->keyBy('id_classe');
        if ($classes->isEmpty()) {
            return collect();
        }
        $ouvertes = Ecole::withoutGlobalScopes()->whereIn('idEcole', $classes->pluck('idEcole')->unique())
            ->where('formation_modulaire', true)->pluck('idEcole')->map(fn ($id) => (int) $id)->all();

        return $enfants->filter(fn ($e) => ($c = $classes->get($e->id_classe)) && in_array((int) $c->idEcole, $ouvertes, true))
            ->map(fn ($e) => ['enfant' => $e, 'classe' => $classes->get($e->id_classe)])->values();
    }

    /**
     * Résultats par enfant, pour le tableau de bord parent (web et application).
     *
     * @return Collection<int, array>
     */
    public static function resultats(Collection $enfants, bool $api = false): Collection
    {
        $cohortes = [];

        return self::enfantsModulaires($enfants)->map(function (array $x) use (&$cohortes, $api) {
            ['enfant' => $enfant, 'classe' => $classe] = $x;
            $r = $cohortes[$classe->id_classe] ??= new ResultatsCohorte($classe, true);
            $modules = $r->modules->filter(fn ($m) => $r->evaluePour($enfant->id_eleve, $m->id_module))->map(function (ModuleFormation $m) use ($r, $enfant) {
                $res = $r->resultat((int) $enfant->id_eleve, $m->id_module);

                return [
                    'numero' => $m->numero,
                    'intitule' => $m->intitule,
                    'annee' => $m->annee_formation,
                    'note' => $res['retenue'],
                    'observation' => $res['observation'],
                    'libelle' => CalculModulaire::LIBELLES[$res['observation']] ?? $res['observation'],
                    'sessions' => $res['sessions'],
                ];
            })->values();
            $chemin = fn (string $type) => $api
                ? "/parent/modulaire/{$enfant->id_eleve}/releve/{$type}"
                : route('parent.modulaire.releve', [$enfant->id_eleve, $type]);

            return [
                'id_eleve' => (int) $enfant->id_eleve,
                'nom' => trim($enfant->prenom_eleve.' '.$enfant->nom_eleve),
                'classe' => $classe->nom_classe,
                'modules_prevus' => $r->modules->count(),
                'evalues' => $modules->count(),
                'valides' => $modules->where('observation', CalculModulaire::VALIDE)->count(),
                'en_session' => $modules->where('observation', CalculModulaire::SESSION)->count(),
                'moyenne' => $r->moyenne((int) $enfant->id_eleve),
                'mention' => Mentions::pour($r->moyenne((int) $enfant->id_eleve, true)),
                'modules' => $modules,
                'releve_notes' => $modules->isNotEmpty() ? $chemin('notes') : null,
                'releve_competences' => $modules->isNotEmpty() ? $chemin('competences') : null,
            ];
        })->values();
    }

    /** À l'arrêt d'une session : chaque parent ayant un compte reçoit le résultat de son enfant dans l'application. */
    public static function notifierArret(SessionModule $session): int
    {
        if (!SchemaExiste::table('app_notifications')) {
            return 0;
        }
        $classe = Classe::withoutGlobalScopes()->find($session->id_classe);
        $module = ModuleFormation::withoutGlobalScopes()->find($session->id_module);
        if (!$classe || !$module) {
            return 0;
        }
        $notes = NoteModule::withoutGlobalScopes()->where('id_session_module', $session->id_session_module)->pluck('id_eleve');
        $resultats = new ResultatsCohorte($classe, true);
        $envoyes = 0;
        // WhatsApp, si l'école l'a activé et qu'un fournisseur est configuré ; aux parents à informer seulement.
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($classe->idEcole);
        $whatsapp = app(\App\Services\Notifications\WhatsApp::class);
        $whatsapp = $ecole && (!SchemaExiste::colonne('ecole', 'notification_whatsapp') || $ecole->notification_whatsapp) && $whatsapp->actif() ? $whatsapp : null;

        Eleve::withoutGlobalScopes()->with('parents')->whereIn('id_eleve', $notes)->where('etat_dossier', 0)->get()
            ->each(function (Eleve $eleve) use ($resultats, $module, $session, &$envoyes, $whatsapp, $ecole, $classe) {
                $r = $resultats->resultat((int) $eleve->id_eleve, $module->id_module);
                $note = $r['retenue'] === null ? '' : ', '.rtrim(rtrim(number_format($r['retenue'], 2, ',', ''), '0'), ',').'/100';
                $message = "{$eleve->prenom_eleve} {$eleve->nom_eleve} — module {$module->numero} « {$module->intitule} », session {$session->numero} : "
                    .(CalculModulaire::LIBELLES[$r['observation']] ?? $r['observation']).$note.'.';
                $comptes = User::withoutGlobalScopes()->whereIn('id_parent', $eleve->parents->pluck('id_parent'))->where('statut', 1)->pluck('idUtilisateur');
                foreach ($comptes as $idUtilisateur) {
                    AppNotification::create([
                        'user_id' => $idUtilisateur,
                        'type' => 'modulaire',
                        'title' => 'Résultat de module',
                        'message' => $message,
                        'link' => route('dashboard', [], false).'#modulaire-parent',
                        'data' => ['event' => 'MODULE_RESULT', 'id_eleve' => $eleve->id_eleve, 'id_module' => $module->id_module, 'session' => $session->numero],
                    ]);
                    $envoyes++;
                }
                if ($whatsapp) {
                    $contenu = [
                        'eleve' => trim($eleve->prenom_eleve.' '.$eleve->nom_eleve),
                        'module' => $module->numero.' « '.$module->intitule.' »',
                        'session' => $session->numero,
                        'resultat' => (CalculModulaire::LIBELLES[$r['observation']] ?? $r['observation']).$note
                            .($r['observation'] === CalculModulaire::SESSION ? ' — une reprise sera programmée' : ''),
                        'ecole' => (string) ($ecole->nomProfessionnel ?: $ecole->nomEcole),
                    ];
                    foreach ($eleve->parents as $parent) {
                        if (($parent->pivot->informer ?? 'Non') === 'Oui' && $parent->telephone_parent
                            && ($numero = \App\Services\Notifications\WhatsApp::numeroInternational((string) $parent->telephone_parent, (int) $classe->idEcole))) {
                            // Envoyé après la réponse : l'arrêt de la session n'attend pas WhatsApp.
                            app()->terminating(fn () => $whatsapp->envoyerResultatModule($numero, $contenu));
                        }
                    }
                }
            });

        return $envoyes;
    }
}
