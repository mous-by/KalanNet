@extends('layouts.guest')

@section('title', 'Demande envoyée')

@section('content')
    <h1><i class="bi bi-check-circle text-success me-1"></i>Demande envoyée</h1>
    <p>Votre demande a été transmise à <strong>{{ $ecole->nomEcole }}</strong>.</p>
    <div class="alert alert-info small">
        Code de votre demande :
        <div class="fs-3 fw-bold font-monospace text-center my-2" style="letter-spacing:.2em">{{ $reference }}</div>
        Notez-le : l'établissement peut vous le demander avant de valider votre compte, pour vérifier que la demande vient bien de vous.
    </div>
    <p class="small text-muted">
        Une fois votre compte validé, connectez-vous avec votre numéro de téléphone et votre mot de passe.
        Si vous aviez déjà un compte, connectez-vous directement : aucune nouvelle demande n'est nécessaire.
    </p>
    <div class="d-grid">
        <a href="{{ route('login') }}" class="btn btn-guest"><i class="bi bi-box-arrow-in-right me-1"></i>Aller à la connexion</a>
    </div>
@endsection
