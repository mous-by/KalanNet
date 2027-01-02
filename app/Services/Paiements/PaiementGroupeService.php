<?php

namespace App\Services\Paiements;

use App\Models\Caisse;
use App\Models\Eleve;
use App\Models\Encaissement;
use App\Models\LignePaiementEleve;
use App\Models\Paiement;
use App\Models\Planification;
use App\Rules\PaysPhone;
use App\Support\CasSocial;
use App\Support\SubventionEtat;
use App\Support\Telephone;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Paiements d'une classe (écran « Paiements » du web et application mobile) :
 * une seule règle pour les deux.
 *
 * Chaque élève est enregistré dans sa propre transaction, qui commence par
 * bloquer la caisse de l'école : deux caissiers qui encaissent en même temps
 * passent l'un après l'autre, et le reste à payer est toujours calculé sur les
 * paiements déjà enregistrés.
 */
class PaiementGroupeService
{
    public function __construct(private readonly ReferencePaiementService $referenceService)
    {
    }

    /**
     * @param  array{id_classe:int|string, id_annee:int|string, id_trimestre:int|string, date_paiement:string, mode_reglement?:string|null}  $entete
     * @param  array<int, array{id_eleve:mixed, id_planification:mixed, motif?:mixed, montant_recu:mixed, parent_id?:mixed, autre_personne_nom?:mixed, autre_personne_telephone?:mixed}>  $lignes
     * @return array{created_payment_ids: int[], errors: string[]}
     */
    public function enregistrer(int $idEcole, array $entete, array $lignes): array
    {
        $idClasse = (int) $entete['id_classe'];
        $idAnnee = (int) $entete['id_annee'];
        $mode = $entete['mode_reglement'] ?? null ?: 'especes';
        $noms = Eleve::where('id_ecole', $idEcole)
            ->whereIn('id_eleve', collect($lignes)->pluck('id_eleve')->map(fn ($id) => (int) $id)->all())
            ->get(['id_eleve', 'prenom_eleve', 'nom_eleve'])
            ->mapWithKeys(fn ($e) => [(int) $e->id_eleve => trim($e->prenom_eleve . ' ' . $e->nom_eleve)]);

        $crees = [];
        $erreurs = [];
        $dejaVus = [];

        foreach ($lignes as $ligne) {
            $eleveId = (int) ($ligne['id_eleve'] ?? 0);
            $nom = $noms[$eleveId] ?? 'Élève inconnu';
            $cleLigne = $eleveId . '-' . (int) ($ligne['id_planification'] ?? 0);
            if (isset($dejaVus[$cleLigne])) {
                $erreurs[] = "{$nom} : ligne en double, enregistrée une seule fois.";
                continue;
            }
            $dejaVus[$cleLigne] = true;

            try {
                $crees[] = DB::transaction(fn () => $this->enregistrerLigne($idEcole, $idClasse, $idAnnee, $entete, $mode, $ligne));
            } catch (ValidationException $exception) {
                $erreurs[] = "{$nom} : " . collect($exception->errors())->flatten()->first();
            } catch (\Throwable $exception) {
                report($exception);
                $erreurs[] = "{$nom} : paiement non enregistré, réessayez.";
            }
        }

        return ['created_payment_ids' => $crees, 'errors' => $erreurs];
    }

    private function enregistrerLigne(int $idEcole, int $idClasse, int $idAnnee, array $entete, string $mode, array $ligne): int
    {
        // D'abord la caisse : elle sert de verrou pour toute l'école.
        $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->lockForUpdate()->first();
        if (!$caisse) {
            throw ValidationException::withMessages(['caisse' => 'Aucune caisse ouverte : ouvrez la caisse avant d’encaisser.']);
        }

        $eleve = Eleve::with('parents')
            ->where('id_ecole', $idEcole)
            ->where('id_classe', $idClasse)
            ->where('id_annee', $idAnnee)
            ->where('etat_dossier', 0)
            ->find((int) $ligne['id_eleve']);
        if (!$eleve) {
            throw ValidationException::withMessages(['id_eleve' => 'cet élève n’est pas (ou plus) inscrit dans cette classe.']);
        }

        if (SubventionEtat::estPrisEnCharge((int) $eleve->id_eleve, $idAnnee)) {
            throw ValidationException::withMessages(['montant_recu' => __('finances.eleve_pris_en_charge_etat_erreur')]);
        }

        $planification = Planification::where('id_classe', $idClasse)->where('id_annee', $idAnnee)
            ->find((int) $ligne['id_planification']);
        if (!$planification) {
            throw ValidationException::withMessages(['id_planification' => 'ce frais n’existe plus pour cette classe.']);
        }

        $montant = round((float) ($ligne['montant_recu'] ?? 0), 2);
        if ($montant <= 0) {
            throw ValidationException::withMessages(['montant_recu' => 'le montant reçu doit être supérieur à zéro.']);
        }
        $reste = $this->reste((int) $eleve->id_eleve, $planification, $idAnnee);
        if ($montant > $reste) {
            throw ValidationException::withMessages(['montant_recu' => $reste <= 0
                ? 'ce frais est déjà entièrement payé.'
                : 'le montant reçu (' . $this->format($montant) . ') dépasse le reste à payer (' . $this->format($reste) . ').']);
        }

        $payeur = $this->payeur($eleve, $ligne['parent_id'] ?? null, $ligne['autre_personne_nom'] ?? null, $ligne['autre_personne_telephone'] ?? null);
        $motif = trim((string) ($ligne['motif'] ?? ''));
        $motif = mb_substr($motif !== '' ? $motif : (string) $planification->motif, 0, 50);

        $paiement = Paiement::create([
            'montant' => $montant,
            'montant_paye' => $montant,
            'date_paiement' => $entete['date_paiement'],
            'mode_reglement' => $mode,
            'statut' => 'valide',
            'motif' => $motif,
            'mois_payes' => \App\Support\MoisPayes::normaliser($ligne['mois_payes'] ?? [], $this->moisDeLAnnee($idAnnee)),
            'id_classe' => $idClasse,
            'id_annee' => $idAnnee,
            'id_trimestre' => $entete['id_trimestre'],
            'reference' => $this->referenceService->nextReference(),
            'idEcole' => $idEcole,
            'id_eleve' => $eleve->id_eleve,
            'parent' => $payeur['parent'],
            'nom_payeur' => $payeur['nom_payeur'],
            'telephone' => $payeur['telephone'],
            'id_utilisateur' => Auth::id(),
            'id_caisse' => $caisse->id_caisse,
            'numero_recu' => $this->referenceService->nextReceiptNumber($idEcole),
            'id_planification' => $planification->id_planification,
        ]);

        $encaissement = Encaissement::create([
            'paiement_id' => $paiement->id_paiement,
            'type_operation' => 'Paiement eleve',
            'date_encaissement' => $entete['date_paiement'],
            'motif_encaissement' => $paiement->motif,
            'montant_encaissement' => $montant,
            'statut' => 'valide',
            'id_annee_scolaire' => $idAnnee,
            'id_caisse' => $caisse->id_caisse,
            'idUtilisateur' => Auth::id(),
        ]);

        $paiement->encaissement_id = $encaissement->id_encaissement;
        $paiement->save();

        LignePaiementEleve::create([
            'id_classe' => $idClasse,
            'id_annee' => $idAnnee,
            'id_paiement' => $paiement->id_paiement,
            'id_eleve' => $eleve->id_eleve,
            'id_trimestre' => $entete['id_trimestre'],
            'idEcole' => $idEcole,
        ]);

        $caisse->montant_net = (float) $caisse->montant_net + $montant;
        $caisse->save();

        $this->rattacherFormule((int) $eleve->id_eleve, $idClasse, $idAnnee, $planification);

        return (int) $paiement->id_paiement;
    }

    /**
     * Élève payé sur une formule de sa classe alors que sa fiche n'en avait pas (ou celle d'une autre
     * classe) : la formule est enregistrée dans son inscription de l'année, pour les paiements suivants.
     */
    private function rattacherFormule(int $eleveId, int $idClasse, int $idAnnee, Planification $planification): void
    {
        // École publique : la coopérative sert déjà par défaut, rien à enregistrer.
        if (str_contains(mb_strtolower((string) $planification->motif), 'coop')) {
            return;
        }
        $lignes = DB::table('ligne_inscription')->where('id_eleve', $eleveId)->where('id_annee', $idAnnee)->get();
        $ligne = $lignes->firstWhere('id_classe', $idClasse) ?? $lignes->first();
        if (!$ligne) {
            DB::table('ligne_inscription')->insert(['id_eleve' => $eleveId, 'id_classe' => $idClasse, 'id_annee' => $idAnnee,
                'id_planification' => $planification->id_planification, 'date_inscription' => now()->toDateString()]);

            return;
        }
        $formuleDeLaClasse = $ligne->id_planification
            && Planification::whereKey($ligne->id_planification)->where('id_classe', $idClasse)->where('id_annee', $idAnnee)->exists();
        if (!$formuleDeLaClasse) {
            DB::table('ligne_inscription')->where('id_inscription', $ligne->id_inscription)->where('id_eleve', $eleveId)
                ->update(['id_classe' => $idClasse, 'id_planification' => $planification->id_planification, 'montant_cas_social' => null]);
        }
    }

    /** @var array<int, array<string, string>> mois de chaque année, pour ne pas les recalculer à chaque ligne */
    private array $moisParAnnee = [];

    private function moisDeLAnnee(int $idAnnee): array
    {
        return $this->moisParAnnee[$idAnnee] ??= \App\Support\MoisPayes::options(\App\Models\AnneeScolaire::find($idAnnee));
    }

    public function reste(int $eleveId, Planification $planification, int $anneeId): float
    {
        $paye = (float) Paiement::where('id_eleve', $eleveId)
            ->where('id_planification', $planification->id_planification)
            ->where('id_annee', $anneeId)
            ->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', 'valide'))
            ->sum(DB::raw('COALESCE(montant_paye, montant, 0)'));

        return max(0, round(CasSocial::montantDu($planification, $eleveId, $anneeId) - $paye, 2));
    }

    /**
     * Le payeur : le parent choisi (forcément lié à l'élève). Sans choix et avec
     * un seul parent connu, c'est lui. Sinon, nom et téléphone de la personne.
     */
    public function payeur(Eleve $eleve, $parentId, ?string $autreNom, ?string $autreTelephone): array
    {
        $autreNom = trim((string) $autreNom);
        $autreTelephone = trim((string) $autreTelephone);

        if (($parentId === null || $parentId === '') && $autreNom === '' && $autreTelephone === '') {
            $parents = $eleve->relationLoaded('parents') ? $eleve->parents : $eleve->parents()->get();
            if ($parents->count() === 1) {
                $parentId = $parents->first()->id_parent;
            }
        }

        if ($parentId !== null && $parentId !== '' && $parentId !== 'autre') {
            $parent = $eleve->parents()->where('parents.id_parent', (int) $parentId)->first();
            if (!$parent) {
                throw ValidationException::withMessages(['parent_id' => 'le parent choisi n’est pas lié à cet élève.']);
            }

            return [
                'parent' => (string) $parent->id_parent,
                'nom_payeur' => (string) $parent->nom_prenom_parent,
                'telephone' => (string) $parent->telephone_parent,
            ];
        }

        $telephone = Telephone::normalize($autreTelephone, $eleve->id_ecole);
        if ($autreNom === '' || $telephone === '') {
            throw ValidationException::withMessages(['nom_payeur' => 'choisissez le parent qui paie, ou écrivez le nom et le téléphone de la personne.']);
        }
        $invalide = false;
        (new PaysPhone($eleve->id_ecole))->validate('telephone', $telephone, function () use (&$invalide) {
            $invalide = true;
        });
        if ($invalide) {
            throw ValidationException::withMessages(['telephone' => 'le numéro de téléphone du payeur est invalide.']);
        }

        return ['parent' => 'Autre', 'nom_payeur' => mb_substr($autreNom, 0, 100), 'telephone' => $telephone];
    }

    private function format(float $montant): string
    {
        return \App\Support\Devise::format($montant);
    }
}
