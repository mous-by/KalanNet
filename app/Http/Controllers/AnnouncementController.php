<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\AppNotification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class AnnouncementController extends Controller
{
    public function index()
    {
        $this->authorizeAnnouncementAccess('annonces_apercu');
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;
        $isSupAdmin = $user->droit === 'SupAdmin';

        $annonces = collect();
        if (($schoolId || $isSupAdmin) && SchemaExiste::table('annonces_admin_gestionnaire')) {
            $annonces = DB::table('annonces_admin_gestionnaire as annonces')
                ->leftJoin('utilisateurs as users', 'users.idUtilisateur', '=', 'annonces.id_utilisateur')
                ->where(function ($query) use ($schoolId, $isSupAdmin) {
                    $query->where('annonces.id_ecole', $schoolId);
                    // Le SupAdmin voit aussi ses propres annonces globales (id_ecole = null),
                    // sinon il ne pourrait jamais les republier/archiver/supprimer.
                    if ($isSupAdmin) {
                        $query->orWhereNull('annonces.id_ecole');
                    }
                })
                ->select('annonces.*', 'users.nomPrenom as auteur')
                ->orderByDesc('annonces.date_publication')
                ->orderByDesc('annonces.id_annonce')
                ->paginate(15);
        }

        $announcementItems = method_exists($annonces, 'items') ? collect($annonces->items()) : collect($annonces);
        $filesByAnnouncement = $this->filesByAnnouncement($announcementItems->pluck('id_annonce')->all());

        return view('annonces.index', compact('annonces', 'filesByAnnouncement'));
    }

    public function store(Request $request)
    {
        $this->authorizeAnnouncementAccess('annonces_creation');
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;
        // Seul le SupAdmin peut diffuser une annonce à toutes les écoles à la fois.
        $isGlobal = $user->droit === 'SupAdmin' && $request->boolean('global');

        if (!SchemaExiste::table('annonces_admin_gestionnaire')) {
            return back()->with('error', 'Le module des annonces n’est pas encore disponible.');
        }
        // Sans école choisie (SupAdmin), une annonce ne peut viser que toutes les écoles : le dire, au lieu de
        // laisser croire que le module manque.
        if (!$isGlobal && !$schoolId) {
            return back()->withInput()->with('error', $user->droit === 'SupAdmin'
                ? 'Aucune école n’est choisie : activez « Diffuser à toutes les écoles » pour envoyer l’annonce à tous les administrateurs, ou choisissez d’abord une école.'
                : 'Aucune école n’est rattachée à votre compte : l’annonce ne peut pas être publiée.');
        }

        $data = $request->validate([
            'titre' => 'required|string|max:255',
            'contenu' => 'required|string',
            'public_cible' => 'required|string|in:tous,parents,enseignants,gestionnaires,admins',
            'statut_annonce' => 'required|string|in:publie,brouillon,archive',
            'fichiers' => 'nullable|array',
            'fichiers.*' => 'nullable|file|max:5120|mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx',
            'titres_fichiers' => 'nullable|array',
            'titres_fichiers.*' => 'nullable|string|max:255',
        ]);

        if ($isGlobal) {
            // Une diffusion globale cible toujours et uniquement les Admin — peu importe
            // ce qui a été soumis.
            $data['public_cible'] = 'admins';
        } elseif ($data['public_cible'] === 'admins') {
            // 'admins' n'a de sens que pour une diffusion globale.
            abort(422, 'Cible invalide pour une annonce d’école.');
        }

        DB::transaction(function () use ($request, $data, $schoolId, $isGlobal) {
            $storedFiles = $this->storeAttachments($request);
            $firstFile = $storedFiles[0] ?? [];

            $announcementId = DB::table('annonces_admin_gestionnaire')->insertGetId(array_merge([
                'id_ecole' => $isGlobal ? null : $schoolId,
                'titre' => $data['titre'],
                'contenu' => $data['contenu'],
                'public_cible' => $data['public_cible'],
                'id_utilisateur' => Auth::id(),
                'date_publication' => $data['statut_annonce'] === 'publie' ? now() : null,
            ], $this->optionalAnnouncementColumns([
                'statut_annonce' => $data['statut_annonce'],
                'fichier_joint' => $firstFile['path'] ?? null,
                'type_fichier' => $firstFile['mime'] ?? null,
                'taille_fichier' => $firstFile['size'] ?? null,
            ])));

            $this->insertAttachmentRows($announcementId, $storedFiles);

            if ($isGlobal && $data['statut_annonce'] === 'publie') {
                $this->notifyAllAdmins($announcementId, $data['titre']);
            }
        });

        return back()->with('success', $isGlobal ? 'Annonce diffusée à tous les Admin.' : 'Annonce enregistrée avec succès.');
    }

    /**
     * Announcements targeted at the current user's role (tous / their group)
     * that they have not marked read yet — the same feed the web layout pops
     * up automatically on login (annonces/_unread-modal.blade.php), available
     * to every authenticated user regardless of the annonces_apercu
     * management permission (that one only gates the admin listing/CRUD).
     */
    public function visibleUnread()
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$schoolId || !SchemaExiste::table('annonces_admin_gestionnaire')) {
            return response()->json(['annonces' => [], 'fichiers' => []]);
        }

        $query = static::visibleAnnouncementQuery($user, (int) $schoolId)
            ->leftJoin('utilisateurs as users', 'users.idUtilisateur', '=', 'annonces.id_utilisateur')
            ->select('annonces.*', 'users.nomPrenom as auteur');

        if (SchemaExiste::table('annonces_lues')) {
            $query->whereNotExists(function ($inner) use ($user) {
                $inner->select(DB::raw(1))
                    ->from('annonces_lues as lues')
                    ->whereColumn('lues.id_annonce', 'annonces.id_annonce')
                    ->where('lues.id_utilisateur', $user->idUtilisateur)
                    ->where('lues.type_annonce', 'admin_gestionnaire');
            });
        }

        $annonces = $query->limit(5)->get();

        return response()->json([
            'annonces' => $annonces,
            'fichiers' => $this->filesByAnnouncement($annonces->pluck('id_annonce')->all()),
        ]);
    }

    public function markVisibleAsRead()
    {
        if (!SchemaExiste::table('annonces_lues')) {
            return back();
        }

        $ids = $this->visibleUnreadAnnouncementIds();
        foreach ($ids as $id) {
            $readPayload = [
                'date_lecture' => now(),
            ];
            if (SchemaExiste::colonne('annonces_lues', 'created_at')) {
                $readPayload['created_at'] = now();
            }
            if (SchemaExiste::colonne('annonces_lues', 'updated_at')) {
                $readPayload['updated_at'] = now();
            }

            DB::table('annonces_lues')->updateOrInsert(
                [
                    'id_utilisateur' => Auth::id(),
                    'id_annonce' => $id,
                    'type_annonce' => 'admin_gestionnaire',
                ],
                $readPayload
            );
        }

        // Annonces de l'académie et du CAP affichées dans la même fenêtre.
        \App\Support\Territoire\AnnoncesTerritoire::marquerLues(Auth::user(), session('idEcole') ?: Auth::user()->idEcole);

        return back();
    }

    public function readers(int $id)
    {
        $this->authorizeAnnouncementAccess('annonces_apercu');
        $user = Auth::user();
        $isSupAdmin = $user->droit === 'SupAdmin';

        $annonce = $this->ownedAnnouncementQuery($id)->first();
        abort_if(!$annonce, 404);
        // Seul l'auteur de l'ecole ou un gestionnaire d'annonces peut consulter les
        // lecteurs -- meme regle que pour publier/archiver/supprimer cette annonce.
        if (!$isSupAdmin && !$user->userHasPermission('annonces_creation')) {
            abort(403);
        }

        $recipients = $this->announcementRecipients($annonce);

        $readAt = SchemaExiste::table('annonces_lues')
            ? DB::table('annonces_lues')
                ->where('id_annonce', $id)
                ->where('type_annonce', 'admin_gestionnaire')
                ->whereIn('id_utilisateur', $recipients->pluck('idUtilisateur'))
                ->pluck('date_lecture', 'id_utilisateur')
            : collect();

        $readers = $recipients->map(function ($recipient) use ($readAt) {
            $recipient->date_lecture = $readAt->get($recipient->idUtilisateur);
            return $recipient;
        })->sortBy([
            // Les non-lus d'abord : c'est l'information actionnable (a qui relancer).
            fn ($a, $b) => ($a->date_lecture ? 1 : 0) <=> ($b->date_lecture ? 1 : 0),
            fn ($a, $b) => strcasecmp((string) $a->nomPrenom, (string) $b->nomPrenom),
        ])->values();

        return response()->json([
            'annonce' => ['id_annonce' => $annonce->id_annonce, 'titre' => $annonce->titre],
            'total' => $readers->count(),
            'lus' => $readers->filter(fn ($r) => $r->date_lecture !== null)->count(),
            'lecteurs' => $readers->map(fn ($r) => [
                'nom' => $r->nomPrenom,
                'droit' => $r->droit,
                'ecole' => $r->nomEcole ?? null,
                'lu_le' => $r->date_lecture ? \Illuminate\Support\Carbon::parse($r->date_lecture)->format('d/m/Y H:i') : null,
            ]),
        ]);
    }

    /**
     * Destinataires reels d'une annonce, selon sa cible (public_cible) et son
     * perimetre (une ecole, ou toutes les ecoles pour une diffusion globale) --
     * reflete la logique de visibleAnnouncementQuery() mais du point de vue de
     * l'annonce plutot que du point de vue d'un utilisateur donne.
     */
    protected function announcementRecipients(object $annonce)
    {
        if ($annonce->id_ecole === null) {
            // Diffusion globale : store() force toujours public_cible = 'admins'.
            return User::where('droit', 'Admin')
                ->leftJoin('ecole', 'ecole.idEcole', '=', 'utilisateurs.idEcole')
                ->orderBy('utilisateurs.nomPrenom')
                ->get(['utilisateurs.idUtilisateur', 'utilisateurs.nomPrenom', 'utilisateurs.droit', 'ecole.nomEcole']);
        }

        $query = User::where('idEcole', $annonce->id_ecole);

        match ($annonce->public_cible) {
            'parents' => $query->where('droit', 'parent'),
            'enseignants' => $query->where('droit', 'enseignant'),
            'gestionnaires' => $query->whereNotIn('droit', ['parent', 'enseignant']),
            default => null, // 'tous' : pas de filtre supplementaire
        };

        return $query->orderBy('nomPrenom')->get(['idUtilisateur', 'nomPrenom', 'droit']);
    }

    public function publish(int $id)
    {
        $this->authorizeAnnouncementAccess('annonces_creation');
        $updates = $this->optionalAnnouncementColumns([
            'statut_annonce' => 'publie',
            'date_publication' => now(),
        ]);
        if (!empty($updates)) {
            $this->ownedAnnouncementQuery($id)->update($updates);
        }

        return back()->with('success', 'Annonce publiée.');
    }

    public function archive(int $id)
    {
        $this->authorizeAnnouncementAccess('annonces_creation');
        $updates = $this->optionalAnnouncementColumns([
            'statut_annonce' => 'archive',
        ]);
        if (!empty($updates)) {
            $this->ownedAnnouncementQuery($id)->update($updates);
        }

        return back()->with('success', 'Annonce archivée.');
    }

    public function destroy(int $id)
    {
        $this->authorizeAnnouncementAccess('annonces_supprimer');
        $annonce = $this->ownedAnnouncementQuery($id)->first();

        if (!$annonce) {
            abort(404);
        }

        if (!empty($annonce->fichier_joint)) {
            File::delete(public_path($annonce->fichier_joint));
        }

        foreach ($this->filesByAnnouncement([$id])->flatten(1) as $file) {
            File::delete(public_path($file->nom_fichier));
        }

        if (SchemaExiste::table('annonces_fichiers')) {
            DB::table('annonces_fichiers')
                ->where('id_annonce', $id)
                ->where('type_annonce', 'admin_gestionnaire')
                ->delete();
        }

        $this->ownedAnnouncementQuery($id)->delete();

        return back()->with('success', 'Annonce supprimée.');
    }

    protected function authorizeAnnouncementAccess(string $permission): void
    {
        $user = Auth::user();
        if ($user->droit === 'SupAdmin' || $user->userHasPermission($permission)) {
            return;
        }

        abort(403);
    }

    protected function ownedAnnouncementQuery(int $id)
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;
        $isSupAdmin = $user->droit === 'SupAdmin';

        return DB::table('annonces_admin_gestionnaire')
            ->where('id_annonce', $id)
            ->where(function ($query) use ($schoolId, $isSupAdmin) {
                $query->where('id_ecole', $schoolId);
                // Sinon le SupAdmin ne pourrait jamais republier/archiver/supprimer
                // une annonce globale (id_ecole = null) qu'il a lui-même créée.
                if ($isSupAdmin) {
                    $query->orWhereNull('id_ecole');
                }
            });
    }

    /**
     * Envoie une notification (cloche) à tous les comptes Admin de la plateforme
     * quand une annonce globale est publiée — le système d'annonces n'a sinon
     * aucune notification active, seulement une pop-up passive à la connexion.
     */
    protected function notifyAllAdmins(int $announcementId, string $titre): void
    {
        if (!SchemaExiste::table('app_notifications')) {
            return;
        }

        User::where('droit', 'Admin')->pluck('idUtilisateur')->each(function ($id) use ($announcementId, $titre) {
            AppNotification::create([
                'user_id' => $id,
                'type' => 'annonce_globale',
                'title' => 'Nouvelle annonce de la plateforme',
                'message' => $titre,
                'link' => route('annonces.index', [], false),
                'data' => ['id_annonce' => $announcementId],
            ]);
        });
    }

    protected function storeAttachments(Request $request): array
    {
        if (!$request->hasFile('fichiers')) {
            return [];
        }

        // public_path('annonces') entre en conflit avec la route /annonces :
        // des qu'un premier fichier est joint, ce dossier physique existe et
        // le .htaccess de Laravel (RewriteCond %{REQUEST_FILENAME} !-d) ne
        // renvoie alors plus jamais /annonces vers l'application (403 du
        // serveur web, avant meme d'atteindre Laravel). D'ou le prefixe
        // uploads/, comme les autres dossiers de fichiers utilisateur.
        $directory = public_path('uploads/annonces');
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $titles = $request->input('titres_fichiers', []);
        $stored = [];
        foreach ($request->file('fichiers', []) as $index => $file) {
            if (!$file) {
                continue;
            }

            $fileName = \App\Support\FichierTeleverse::nom($file, 'annonce_', \App\Support\FichierTeleverse::DOCUMENTS, 'fichiers');
            // getSize() doit etre lu AVANT move() : une fois le fichier
            // deplace, le chemin temporaire PHP d'origine n'existe plus et
            // getSize() echoue (stat failed) alors que getClientOriginalName()
            // / getClientMimeType() restent lisibles car deja en memoire.
            $originalName = $file->getClientOriginalName();
            $mimeType = $file->getClientMimeType();
            $size = $file->getSize();
            $file->move($directory, $fileName);
            $stored[] = [
                'title' => $titles[$index] ?? null,
                'path' => 'uploads/annonces/' . $fileName,
                'original' => $originalName,
                'mime' => $mimeType,
                'size' => $size,
            ];
        }

        return $stored;
    }

    protected function insertAttachmentRows(int $announcementId, array $files): void
    {
        if (empty($files) || !SchemaExiste::table('annonces_fichiers')) {
            return;
        }

        DB::table('annonces_fichiers')->insert(array_map(fn ($file) => [
            'id_annonce' => $announcementId,
            'type_annonce' => 'admin_gestionnaire',
            'titre' => $file['title'],
            'nom_fichier' => $file['path'],
            'nom_original' => $file['original'],
            'type_mime' => $file['mime'],
            'taille' => $file['size'],
            'date_ajout' => now(),
        ], $files));
    }

    protected function filesByAnnouncement(array $ids)
    {
        if (empty($ids) || !SchemaExiste::table('annonces_fichiers')) {
            return collect();
        }

        return DB::table('annonces_fichiers')
            ->whereIn('id_annonce', $ids)
            ->where('type_annonce', 'admin_gestionnaire')
            ->orderBy('id_fichier')
            ->get()
            ->groupBy('id_annonce');
    }

    protected function optionalAnnouncementColumns(array $values): array
    {
        return collect($values)
            ->filter(fn ($value, $column) => SchemaExiste::colonne('annonces_admin_gestionnaire', $column))
            ->all();
    }

    protected function visibleUnreadAnnouncementIds()
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: $user->idEcole;
        if (!$schoolId || !SchemaExiste::table('annonces_admin_gestionnaire')) {
            return collect();
        }

        return $this->visibleAnnouncementQuery($user, $schoolId)
            ->when(SchemaExiste::table('annonces_lues'), function ($query) use ($user) {
                $query->whereNotExists(function ($inner) use ($user) {
                    $inner->select(DB::raw(1))
                        ->from('annonces_lues as lues')
                        ->whereColumn('lues.id_annonce', 'annonces.id_annonce')
                        ->where('lues.id_utilisateur', $user->idUtilisateur)
                        ->where('lues.type_annonce', 'admin_gestionnaire');
                });
            })
            ->pluck('annonces.id_annonce');
    }

    public static function visibleAnnouncementQuery($user, int $schoolId)
    {
        $targets = ['tous'];
        if ($user->droit === 'parent') {
            $targets[] = 'parents';
            $targets[] = 'parent';
        } elseif ($user->droit === 'enseignant') {
            $targets[] = 'enseignants';
            $targets[] = 'enseignant';
        } else {
            $targets[] = 'gestionnaires';
            $targets[] = 'administration';
        }

        return DB::table('annonces_admin_gestionnaire as annonces')
            ->where(function ($query) use ($schoolId, $targets, $user) {
                $query->where(function ($local) use ($schoolId, $targets) {
                    $local->where('annonces.id_ecole', $schoolId)
                        ->whereIn('annonces.public_cible', $targets);
                });
                // Diffusion globale du SupAdmin (id_ecole = null) : réservée aux Admin.
                if ($user->droit === 'Admin') {
                    $query->orWhere(function ($global) {
                        $global->whereNull('annonces.id_ecole')
                            ->where('annonces.public_cible', 'admins');
                    });
                }
            })
            ->when(SchemaExiste::colonne('annonces_admin_gestionnaire', 'statut_annonce'), fn ($query) => $query->where('annonces.statut_annonce', 'publie'))
            ->orderByDesc('annonces.date_publication')
            ->orderByDesc('annonces.id_annonce');
    }
}
