<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->idUtilisateur,
            'nom_prenom' => $this->nomPrenom,
            'email' => $this->email,
            'telephone' => $this->telephone,
            'fonction' => $this->fonction,
            'genre' => $this->genre,
            'droit' => $this->droit,
            // Mot de passe donné par un Admin : l'app doit faire changer le mot de passe.
            'doit_changer_mdp' => (bool) $this->doit_changer_mdp,
            // Fin de validité du mot de passe temporaire (« 18/10/2026 à 14:30 »).
            'mdp_temporaire_valable_jusqu_au' => $this->doit_changer_mdp && $this->mdp_temporaire_expire_at ? $this->mdp_temporaire_expire_at->format('d/m/Y à H:i') : null,
            'statut' => $this->statut,
            'photo_url' => rtrim($request->root(), '/') . '/' . $this->photo_path,
            'permissions' => $this->droit === 'SupAdmin' ? [] : $this->permissionCanonicalNames(),
            'theme_preference' => $this->theme_preference,
            'locale_preference' => $this->locale_preference,
            'ecole' => $this->whenLoaded('ecole', fn () => $this->ecole ? [
                'id' => $this->ecole->idEcole,
                'nom' => $this->ecole->nomEcole,
                'type' => $this->ecole->typeEcole,
                'statut' => $this->ecole->statut,
                // École entièrement modulaire : l'application cache les écrans de l'évaluation classique.
                'modulaire_seul' => \App\Support\Modulaire\Acces::ecoleToutModulaire($this->resource),
                // Fonctions sans objet pour cette école (ProfilEcole) : l'application les cache, le serveur les refuse.
                'fonctions_sans_objet' => \App\Support\ProfilEcole::exclusions($this->resource),
                // Billet d'entrée (retards) : écoles avec des classes du secondaire général.
                'billet_entree' => \App\Http\Controllers\BilletEntreeController::ecoleConcernee((int) $this->ecole->idEcole),
                'logo' => $this->ecole->logoEcole,
                // Symbole/decimales de la devise du pays de l'ecole (FCFA par
                // defaut si le pays n'est pas resolu) — evite de coder "FCFA"
                // en dur cote mobile, comme pour le web (voir App\Support\Devise).
                'devise' => [
                    'code' => \App\Support\Devise::code($this->ecole),
                    'symbole' => \App\Support\Devise::symbole($this->ecole),
                    'decimales' => \App\Support\Devise::decimales($this->ecole),
                ],
            ] : null),
        ];
    }
}
