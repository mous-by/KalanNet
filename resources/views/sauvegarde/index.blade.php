@extends('layouts.app')

@section('title', 'Sauvegarde de la base')

@section('content')
@php
    $taille = function (int $octets): string {
        foreach (['o', 'Ko', 'Mo', 'Go'] as $i => $unite) {
            if ($octets < 1024 ** ($i + 1) || $unite === 'Go') {
                return number_format($octets / 1024 ** $i, $i ? 1 : 0, ',', ' ').' '.$unite;
            }
        }
    };
    $nombre = fn (int $n) => number_format($n, 0, ',', ' ');
@endphp

<div class="row g-4">
<div class="col-12 col-lg-3">
    @include('configuration._menu')
</div>
<div class="col-12 col-lg-9">

@if(session('success'))
    <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
@endif

<div class="card theme-card shadow-sm mb-4">
    <div class="card-header theme-header">
        <h5 class="mb-0 fw-bold"><i class="bi bi-database-down me-2"></i>Sauvegarde de la base de données</h5>
    </div>
    <div class="card-body">
        <p class="mb-2">
            {{ count($tables) }} tables, environ <strong>{{ $taille($octets) }}</strong> sur le serveur (index compris).
            Le fichier SQL est compressé (.sql.gz) et produit au fil du téléchargement : rien n'est gardé sur le serveur.
        </p>
        <div class="alert alert-warning border-0 small mb-0">
            <i class="bi bi-shield-exclamation me-1"></i>
            Ce fichier contient toutes les données personnelles des écoles (élèves, parents, enseignants, paiements).
            Gardez-le en lieu sûr et ne l'envoyez à personne. Chaque téléchargement est noté dans le journal ci-dessous.
        </div>
    </div>
</div>

@if(!$confirmee)
    <div class="card theme-card shadow-sm mb-4">
        <div class="card-body">
            <h6 class="fw-bold mb-2">Confirmez votre identité</h6>
            <p class="text-muted small">Redonnez votre mot de passe : les téléchargements resteront ouverts 30 minutes.</p>
            <form method="POST" action="{{ route('configuration.sauvegarde.confirmer') }}" class="d-flex gap-2 flex-wrap" style="max-width:480px">
                @csrf
                <input type="password" name="pwd" class="form-control @error('pwd') is-invalid @enderror" autocomplete="current-password" placeholder="Mot de passe" required>
                <button type="submit" class="btn btn-primary">Confirmer</button>
                @error('pwd')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </form>
        </div>
    </div>
@else
    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="card theme-card shadow-sm h-100">
                <div class="card-body">
                    <h6 class="fw-bold">Base complète en un seul fichier</h6>
                    <p class="text-muted small">
                        Toutes les tables, structure et données. Avec une grosse base, l'hébergeur peut couper le
                        téléchargement avant la fin : le fichier serait alors incomplet (la dernière ligne
                        « -- Fin de la sauvegarde » manquerait). Dans ce cas, utilisez le téléchargement par morceaux.
                    </p>
                    <a href="{{ route('configuration.sauvegarde.telecharger', ['mode' => 'complet']) }}" class="btn btn-primary">
                        <i class="bi bi-download me-1"></i>Télécharger la base complète
                    </a>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card theme-card shadow-sm h-100">
                <div class="card-body">
                    <h6 class="fw-bold">Par morceaux</h6>
                    <ol class="small text-muted mb-3">
                        <li>Le <strong>socle</strong> : la structure de toutes les tables et les données des tables de taille normale.</li>
                        <li>Puis chaque morceau des grosses tables (environ {{ $nombre(\App\Support\Sauvegarde\ExportSql::LIGNES_PAR_MORCEAU) }} lignes chacun).</li>
                        <li>Pour restaurer : importer le socle d'abord, puis les morceaux dans n'importe quel ordre.</li>
                    </ol>
                    <a href="{{ route('configuration.sauvegarde.telecharger', ['mode' => 'socle']) }}" class="btn btn-outline-primary">
                        <i class="bi bi-download me-1"></i>Télécharger le socle
                    </a>
                </div>
            </div>
        </div>
    </div>

    @if($decoupees !== [])
        <div class="card theme-card shadow-sm mb-4">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold">Grosses tables</h6></div>
            <div class="card-body">
                <p class="text-muted small">Les données étant lues au moment de chaque téléchargement, téléchargez les morceaux dans la foulée du socle (de préférence hors des heures de saisie).</p>
                @foreach($decoupees as $table)
                    <div class="mb-3">
                        <div class="fw-bold">{{ $table['nom'] }}
                            <span class="text-muted small fw-normal">— environ {{ $nombre($table['lignes']) }} lignes, {{ $taille($table['octets']) }}, {{ count($table['morceaux']) }} morceau(x)</span>
                        </div>
                        <div class="d-flex flex-wrap gap-1 mt-1">
                            @foreach($table['morceaux'] as $i => $morceau)
                                <a class="btn btn-sm btn-outline-secondary"
                                   href="{{ route('configuration.sauvegarde.telecharger', array_filter(['mode' => 'morceau', 'table' => $table['nom'], 'de' => $morceau['de'], 'a' => $morceau['a'], 'numero' => $i + 1], fn ($v) => $v !== null)) }}">{{ $i + 1 }}</a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
@endif

<div class="card theme-card shadow-sm">
    <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-clock-history me-2"></i>Journal des téléchargements</h6></div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-striped align-middle mb-0 small">
                <thead>
                    <tr><th>Début</th><th>Par</th><th>Contenu</th><th>Adresse IP</th><th>État</th><th class="text-end">Taille</th><th class="text-end">Lignes</th></tr>
                </thead>
                <tbody>
                    @forelse($journal as $ligne)
                        <tr>
                            <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($ligne->debut_at)->format('d/m/Y H:i') }}</td>
                            <td>{{ $ligne->auteur ?? '—' }}</td>
                            <td>{{ $ligne->contenu }}</td>
                            <td>{{ $ligne->ip }}</td>
                            <td>
                                @if($ligne->termine_at)
                                    <span class="badge bg-success">Terminé</span>
                                @else
                                    <span class="badge bg-secondary">Non terminé</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">{{ $ligne->octets !== null ? $taille((int) $ligne->octets) : '—' }}</td>
                            <td class="text-end text-nowrap">{{ $ligne->lignes !== null ? $nombre((int) $ligne->lignes) : '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-muted">Aucun téléchargement pour l'instant.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
</div>
@endsection
