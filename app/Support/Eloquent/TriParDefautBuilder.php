<?php

namespace App\Support\Eloquent;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

/**
 * Listes dans un ordre par défaut (alphabétique) quand la requête n'en demande
 * aucun : un écran qui trie déjà (orderBy, latest…) garde son ordre.
 *
 * Aucun tri ajouté aux requêtes groupées, DISTINCT, UNION, agrégats, ni à une
 * table prise sous un alias. Le tri est posé sur une copie de la requête, qui
 * reste intacte pour la suite (count, update…).
 *
 * Le modèle fournit trierParDefaut(Builder $requete) : void.
 */
class TriParDefautBuilder extends Builder
{
    public function get($columns = ['*'])
    {
        if ($this->doitTrier()) {
            $copie = clone $this;
            $this->model->trierParDefaut($copie);

            return $copie->getSansTriParDefaut($columns);
        }

        return parent::get($columns);
    }

    public function pluck($column, $key = null)
    {
        if ($this->doitTrier()) {
            $copie = clone $this;
            $this->model->trierParDefaut($copie);

            return $copie->pluckSansTriParDefaut($column, $key);
        }

        return parent::pluck($column, $key);
    }

    protected function getSansTriParDefaut($columns)
    {
        return parent::get($columns);
    }

    protected function pluckSansTriParDefaut($column, $key)
    {
        return parent::pluck($column, $key);
    }

    private function doitTrier(): bool
    {
        $q = $this->getQuery();
        if (!empty($q->orders) || !empty($q->unionOrders) || !empty($q->groups) || !empty($q->havings)
            || !empty($q->unions) || $q->distinct || $q->aggregate || $q->from !== $this->model->getTable()) {
            return false;
        }
        foreach ((array) $q->columns as $colonne) {
            $texte = $colonne instanceof Expression ? (string) $colonne->getValue($q->getGrammar()) : (is_string($colonne) ? $colonne : '');
            if (preg_match('/\b(count|sum|avg|min|max|group_concat)\s*\(/i', $texte)) {
                return false;
            }
        }

        return true;
    }
}
