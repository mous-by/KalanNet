<?php

namespace App\Support\Modulaire;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Enseignant;
use App\Models\ModuleFormation;
use App\Models\NoteModule;
use App\Models\Salaire;
use App\Models\SessionModule;
use Illuminate\Support\Collection;

/**
 * Frais de correction de la formation modulaire (DE de l'IFP de Ségou, décembre 2026) :
 * dans le public, 475 F CFA par copie corrigée, payés à part du salaire ; dans le privé, les enseignants
 * restent payés selon leur contrat (CDI, CDD, VCT), donc pas de frais par défaut. Réglable par l'école :
 * par copie, par copie pondérée (indice : copies × coefficient de la catégorie du module,
 * 3 pour une compétence particulière, 1,5 sinon), forfait par module (par session corrigée) ou aucun.
 */
class FraisCorrection
{
    public const COPIE = 'copie';
    public const INDICE = 'indice';
    public const MODULE = 'module';
    public const AUCUN = 'aucun';
    public const TARIF_PUBLIC = 475;

    public const MODES = [
        self::COPIE => 'Par copie corrigée',
        self::INDICE => 'Par copie pondérée par la catégorie (indice : copies × coefficient)',
        self::MODULE => 'Forfait par module corrigé',
        self::AUCUN => 'Pas de frais de correction',
    ];

    /** @return array{mode: string, montant: int, par_defaut: bool} */
    public static function reglage(?Ecole $ecole): array
    {
        $mode = $ecole?->modulaire_frais_mode;
        if (!isset(self::MODES[$mode ?? ''])) {
            $public = $ecole ? $ecole->estPublique() : true;

            return ['mode' => $public ? self::COPIE : self::AUCUN, 'montant' => $public ? self::TARIF_PUBLIC : 0, 'par_defaut' => true];
        }

        return ['mode' => $mode, 'montant' => $mode === self::AUCUN ? 0 : (int) $ecole->modulaire_frais_montant, 'par_defaut' => false];
    }

    /** Copies corrigées d'une session : les notes saisies, sans les absents. */
    public static function copies(SessionModule $session): int
    {
        return NoteModule::withoutGlobalScopes()->where('id_session_module', $session->id_session_module)
            ->where('absent', false)->whereNotNull('note')->count();
    }

    /** À l'arrêt : copies et frais figés avec le tarif du moment. */
    public static function figer(SessionModule $session): void
    {
        $r = self::reglage(Ecole::withoutGlobalScopes()->find($session->id_ecole));
        $copies = self::copies($session);
        $session->update([
            'copies' => $copies,
            'mode_correction' => $r['mode'],
            'tarif_correction' => $r['montant'],
            'frais_correction' => self::montant($r['mode'], $r['montant'], $copies, self::coefficient($session)),
        ]);
    }

    /** Note modifiée après l'arrêt : le nombre de copies change, le tarif figé reste. */
    public static function recompter(SessionModule $session): void
    {
        if (!$session->estArretee() || $session->mode_correction === null) {
            return;
        }
        $copies = self::copies($session);
        $session->update(['copies' => $copies, 'frais_correction' => self::montant($session->mode_correction, (int) $session->tarif_correction, $copies, self::coefficient($session))]);
    }

    /** Coefficient de la catégorie du module corrigé, selon le réglage de l'école. */
    public static function coefficient(SessionModule $session): float
    {
        return ModuleFormation::withoutGlobalScopes()->find($session->id_module)?->coefficient() ?? 1.0;
    }

    public static function montant(string $mode, int $tarif, int $copies, float $coefficient = 1.0): int
    {
        return match ($mode) {
            self::COPIE => $copies * $tarif,
            self::INDICE => (int) round($copies * $coefficient * $tarif),
            self::MODULE => $copies > 0 ? $tarif : 0,
            default => 0,
        };
    }

    /**
     * État d'un mois : sessions arrêtées dont la date (date de la session, sinon date d'arrêt) tombe dans le mois,
     * groupées par correcteur, avec ce qui a déjà été payé.
     * Historique repris sans date de session : ni rattachable à un mois, ni payable (aucun tarif figé) ; il est laissé de côté.
     *
     * @return array{enseignants: Collection, sans_correcteur: Collection, total: int, paye: int}
     */
    public static function etat(int $idEcole, int $annee, int $mois, ?int $idEnseignant = null): array
    {
        $debut = sprintf('%04d-%02d-01', $annee, $mois);

        return self::etatPeriode($idEcole, $debut, date('Y-m-t', strtotime($debut)), $idEnseignant);
    }

    /**
     * État sur une période quelconque (un mois, une année scolaire, du … au …). Les paiements restent rangés par
     * mois (référence COR-AAAA-MM-enseignant) : le payé d'une période est la somme de ceux de ses mois, et chaque
     * enseignant a le détail de ses mois (dû, payé, reste).
     */
    public static function etatPeriode(int $idEcole, string $debut, string $fin, ?int $idEnseignant = null): array
    {
        $sessions = SessionModule::withoutGlobalScopes()->where('id_ecole', $idEcole)->whereNotNull('arretee_le')
            ->whereRaw('COALESCE(date_session, DATE(arretee_le)) BETWEEN ? AND ?', [$debut, $fin])
            ->where(fn ($q) => $q->whereNotNull('date_session')->orWhereNotNull('mode_correction'))
            ->when($idEnseignant, fn ($q) => $q->where('id_enseignant', $idEnseignant))
            ->orderBy('id_enseignant')->orderByRaw('COALESCE(date_session, DATE(arretee_le))')->orderBy('id_classe')->orderBy('id_module')->orderBy('numero')
            ->get();

        $modules = ModuleFormation::withoutGlobalScopes()->whereIn('id_module', $sessions->pluck('id_module')->unique())->get()->keyBy('id_module');
        $classes = Classe::withoutGlobalScopes()->whereIn('id_classe', $sessions->pluck('id_classe')->unique())->pluck('nom_classe', 'id_classe');
        $ligne = fn (SessionModule $s) => [
            'session' => $s,
            'classe' => $classes[$s->id_classe] ?? '—',
            'module' => $modules->get($s->id_module),
            'date' => $s->date_session ?? $s->arretee_le,
        ];
        $moisDe = fn (SessionModule $s) => ($s->date_session ?? $s->arretee_le)?->format('Y-m');

        $enseignants = Enseignant::withoutGlobalScopes()->whereIn('id_enseignant', $sessions->pluck('id_enseignant')->filter()->unique())
            ->get(['id_enseignant', 'nom_prenom_enseignant', 'type_contrat_enseignant'])->keyBy('id_enseignant');

        $parEnseignant = $sessions->whereNotNull('id_enseignant')->groupBy('id_enseignant')
            ->map(function (Collection $liste, $id) use ($enseignants, $ligne, $moisDe) {
                $parMois = $liste->groupBy($moisDe)->map(function (Collection $duMois, $cle) use ($id) {
                    [$a, $m] = array_map('intval', explode('-', (string) $cle));
                    $du = (int) $duMois->sum('frais_correction');
                    $paye = (int) (Salaire::with('lignes')->where('reference', self::reference((int) $id, $a, $m))->first()?->lignes->sum('montant_verse') ?? 0);

                    return ['annee' => $a, 'mois' => $m, 'du' => $du, 'paye' => $paye, 'reste' => max($du - $paye, 0)];
                })->sortKeys()->values();

                return [
                    'enseignant' => $enseignants->get($id),
                    'lignes' => $liste->map($ligne)->values(),
                    'copies' => (int) $liste->sum('copies'),
                    'mois' => $parMois,
                    'du' => (int) $parMois->sum('du'),
                    'paye' => (int) $parMois->sum('paye'),
                    'reste' => (int) $parMois->sum('reste'),
                ];
            })
            ->filter(fn ($e) => $e['enseignant'])
            ->sortBy(fn ($e) => $e['enseignant']->nom_prenom_enseignant)
            ->values();

        return [
            'enseignants' => $parEnseignant,
            // Seules les sessions arrêtées dans KalanNet (tarif figé) donnent des frais : c'est pour elles qu'un correcteur manque.
            'sans_correcteur' => $sessions->whereNull('id_enseignant')->whereNotNull('mode_correction')->map($ligne)->values(),
            'total' => (int) $parEnseignant->sum('du'),
            'paye' => (int) $parEnseignant->sum('paye'),
        ];
    }

    /** Référence du paiement d'un mois de frais de correction (table salaire, type « correction »). */
    public static function reference(int $idEnseignant, int $annee, int $mois): string
    {
        return sprintf('COR-%04d-%02d-%d', $annee, $mois, $idEnseignant);
    }
}
