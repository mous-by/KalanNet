<?php

namespace App\Support\Universite;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\LmdParcours;
use App\Support\LogoEcole;

/** Données communes des documents de la licence (procès-verbal, relevés) : établissement, tutelle, signataire. */
class DocumentsLmd
{
    public static function donnees(Classe $classe, ?AnneeScolaire $annee, ResultatsLmd $resultats): array
    {
        $ecole = Ecole::withoutGlobalScopes()->with('pays')->find($classe->idEcole);
        $parcours = LmdParcours::withoutGlobalScopes()->find($classe->id_lmd_parcours);

        return [
            'classe' => $classe,
            'annee' => $annee,
            'resultats' => $resultats,
            'parcours' => $parcours,
            'deliberation' => $resultats->deliberation,
            'e' => [
                'ecole' => trim((string) $ecole?->nomEcole),
                'tutelle' => $resultats->regles['tutelle'],
                'republique' => trim((string) ($ecole?->pays?->entete_document_droite ?? '')) ?: 'RÉPUBLIQUE DU MALI'."\n".'Un Peuple – Un But – Une Foi',
                'adresse' => $ecole?->adresse,
                'telephone' => $ecole?->telephone,
                'logo' => LogoEcole::dataUri($ecole),
                'ville' => trim((string) ($ecole?->adresse ?? '')),
                'date' => now()->format('d/m/Y'),
                'signataire_titre' => $resultats->regles['signataire_titre'],
                'signataire_nom' => $resultats->regles['signataire_nom'],
            ],
        ];
    }
}
