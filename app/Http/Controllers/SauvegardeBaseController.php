<?php

namespace App\Http\Controllers;

use App\Support\Sauvegarde\ExportSql;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * SupAdmin : téléchargement de la base de KalanNet en SQL, après avoir redonné son mot de passe.
 * Chaque téléchargement est noté dans le journal (qui, quoi, quand, depuis où, terminé ou non).
 */
class SauvegardeBaseController extends Controller
{
    private const CLE_SESSION = 'sauvegarde_base_confirmee_at';

    private const VALIDITE_MINUTES = 30;

    public function index()
    {
        $this->autoriser();

        $tables = ExportSql::tables();
        $journal = DB::table('sauvegardes_base as s')
            ->leftJoin('utilisateurs as u', 'u.idUtilisateur', '=', 's.id_utilisateur')
            ->orderByDesc('s.debut_at')
            ->limit(30)
            ->get(['s.*', 'u.nomPrenom as auteur']);

        return view('sauvegarde.index', [
            'tables' => $tables,
            'decoupees' => array_values(array_filter($tables, fn ($t) => $t['morceaux'] !== [])),
            'octets' => array_sum(array_column($tables, 'octets')),
            'confirmee' => $this->confirmee(),
            'journal' => $journal,
        ]);
    }

    public function confirmer(Request $request)
    {
        $this->autoriser();
        $data = $request->validate(['pwd' => 'required|string'], ['pwd.required' => 'Saisissez votre mot de passe.']);

        if (!Hash::check($data['pwd'], (string) Auth::user()->pwd)) {
            return back()->withErrors(['pwd' => 'Mot de passe incorrect.']);
        }
        $request->session()->put(self::CLE_SESSION, now()->timestamp);

        return redirect()->route('configuration.sauvegarde')
            ->with('success', 'Identité confirmée : les téléchargements sont ouverts pendant '.self::VALIDITE_MINUTES.' minutes.');
    }

    public function telecharger(Request $request)
    {
        $this->autoriser();
        if (!$this->confirmee()) {
            return redirect()->route('configuration.sauvegarde')->with('error', 'Redonnez votre mot de passe avant de télécharger.');
        }
        $data = $request->validate([
            'mode' => 'required|in:complet,socle,morceau',
            'table' => 'required_if:mode,morceau|nullable|string|max:64',
            'de' => 'nullable|integer',
            'a' => 'nullable|integer',
            'numero' => 'nullable|integer|min:1',
        ]);
        $mode = $data['mode'];
        $table = $mode === 'morceau' ? $data['table'] : null;
        $de = $mode === 'morceau' && isset($data['de']) ? (int) $data['de'] : null;
        $a = $mode === 'morceau' && isset($data['a']) ? (int) $data['a'] : null;
        if ($mode === 'morceau') {
            abort_if(ExportSql::cleDe($table) === null || in_array($table, ExportSql::DONNEES_EXCLUES, true), 404);
        }

        $numero = (int) ($data['numero'] ?? 0);
        $contenu = match ($mode) {
            'complet' => 'Base complète',
            'socle' => 'Socle (structure et petites tables)',
            default => "Table {$table}".($numero ? " — morceau {$numero}" : '').' ['.($de ?? '…').' ; '.($a ?? '…').'[',
        };
        $suffixe = $mode === 'morceau' ? 'morceau-'.$table.($numero ? '-'.str_pad((string) $numero, 3, '0', STR_PAD_LEFT) : '') : $mode;
        $fichier = 'kalannet-'.now()->format('Ymd-His').'-'.$suffixe.'.sql.gz';

        $idJournal = DB::table('sauvegardes_base')->insertGetId([
            'id_utilisateur' => Auth::id(),
            'contenu' => mb_substr($contenu, 0, 190),
            'ip' => $request->ip(),
            'debut_at' => now(),
        ]);

        return response()->streamDownload(function () use ($mode, $table, $de, $a, $idJournal) {
            @set_time_limit(0);
            // Le fichier part au fur et à mesure : pas de tampon de sortie qui le garderait en mémoire
            // (sauf dans les tests, où la réponse est lue par ce tampon).
            if (!app()->runningUnitTests()) {
                while (ob_get_level() > 0 && @ob_end_flush()) {
                }
            }
            $bilan = (new ExportSql())->ecrire($mode, function (string $morceau) {
                echo $morceau;
                flush();
            }, $table, $de, $a);

            DB::table('sauvegardes_base')->where('id', $idJournal)->update([
                'termine_at' => now(),
                'octets' => $bilan['octets'],
                'lignes' => $bilan['lignes'],
            ]);
        }, $fichier, [
            'Content-Type' => 'application/gzip',
            'Cache-Control' => 'no-store, private',
            'X-Accel-Buffering' => 'no',
        ]);
    }

    private function autoriser(): void
    {
        abort_unless(Auth::user()?->droit === 'SupAdmin' && !session()->has('assistance'), 403);
    }

    private function confirmee(): bool
    {
        $depuis = (int) session(self::CLE_SESSION, 0);

        return $depuis > 0 && now()->timestamp - $depuis <= self::VALIDITE_MINUTES * 60;
    }
}
