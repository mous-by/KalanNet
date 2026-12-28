<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use Illuminate\Support\Facades\DB;

/** Bouton « Écouter l'explication » : la bonne explication sur chaque page, dans la langue choisie. */
class GuideVocalTest extends IntegrationTestCase
{
    public function test_chaque_page_compliquee_a_son_explication_dans_les_trois_langues(): void
    {
        $this->withoutMiddleware(EnsureActiveSubscription::class);
        $admin = $this->compte('Admin', 17);
        $ligne = DB::table('ligne_evaluation as l')->join('classe as c', 'c.id_classe', '=', 'l.id_classe')
            ->where('c.idEcole', 17)->orderByDesc('l.id_ligneEvaluation')->select('l.id_evaluation', 'l.id_classe')->first();

        $pages = [
            '/enseignants/emargements' => 'emargement_pour_enseignant',
            '/pedagogie/timetable' => 'emploi_du_temps',
            '/evaluations' => 'notes',
            '/pedagogie/bulletins' => 'bulletins',
            '/configuration/utilisateurs' => 'comptes',
            '/configuration/utilisateurs/create' => 'compte_enseignant',
        ];
        if ($ligne) {
            $pages['/evaluations/'.$ligne->id_evaluation.'/edit'] = 'notes_saisie';
            $pages['/pedagogie/classes/'.$ligne->id_classe.'/bulletins'] = 'bulletins';
        }

        foreach (['fr', 'en', 'ar'] as $langue) {
            app()->setLocale($langue);
            if (\App\Support\SchemaExiste::colonne('utilisateurs', 'locale_preference')) {
                $admin->forceFill(['locale_preference' => $langue]); // la préférence du compte l'emporte sur la session
            }
            foreach ($pages as $page => $guide) {
                $html = $this->actingAs($admin)->withSession(['idEcole' => 17, 'locale' => $langue, 'app_locale' => $langue])
                    ->get($page)->assertOk()->getContent();
                $textes = $this->textesDuGuide($html);
                $this->assertArrayHasKey($guide, $textes, $page);
                $this->assertSame(trans('guides.'.$guide.'.titre', [], $langue), $textes[$guide]['titre'], $page.' '.$langue);
                $this->assertNotEmpty($textes[$guide]['etapes']);
            }
        }
    }

    public function test_l_enseignant_entend_comment_faire_son_propre_emargement(): void
    {
        $this->withoutMiddleware(EnsureActiveSubscription::class);
        $enseignant = $this->compte('enseignant', 17);
        DB::table('user_permission')->insertOrIgnore([
            'user_id' => $enseignant->idUtilisateur,
            'permission_id' => DB::table('permissions')->where('name', 'emargement_faire')->value('id'),
        ]);

        $html = $this->actingAs($enseignant)->withSession(['idEcole' => 17])->get('/enseignants/emargements')->assertOk()->getContent();
        $this->assertSame(['emargement_enseignant'], array_keys($this->textesDuGuide($html)));
    }

    /** @return array<string, array{titre: string, etapes: list<string>}> */
    private function textesDuGuide(string $html): array
    {
        $this->assertMatchesRegularExpression("/data-textes='([^']*)'/", $html);
        preg_match("/data-textes='([^']*)'/", $html, $m);

        return json_decode(html_entity_decode($m[1]), true);
    }
}
