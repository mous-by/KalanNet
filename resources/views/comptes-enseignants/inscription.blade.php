@extends('layouts.guest')

@section('title', 'Demande de compte enseignant')

@section('content')
    <h1><i class="bi bi-person-plus me-1"></i>Demande de compte enseignant</h1>
    <p class="small text-muted mb-3">
        Établissement : <strong>{{ $ecole->nomEcole }}</strong>.<br>
        Votre compte ne sera ouvert qu'après validation par l'établissement. Vous vous connecterez ensuite avec votre
        numéro de téléphone et le mot de passe choisi ici.
    </p>

    @if($errors->any())
        <div class="alert alert-danger py-2 small">
            @foreach($errors->all() as $erreur)
                <div>{{ $erreur }}</div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('inscription-enseignant.demander', $code) }}" autocomplete="off">
        @csrf
        <input type="hidden" name="jeton" value="{{ $jeton }}">
        {{-- Champ piège : invisible pour une personne, rempli par les robots. --}}
        <div style="position:absolute;left:-10000px;top:auto;width:1px;height:1px;overflow:hidden" aria-hidden="true">
            <label for="site_web">Ne pas remplir</label>
            <input type="text" id="site_web" name="site_web" tabindex="-1" autocomplete="off">
        </div>

        <div class="mb-3">
            <label for="nom" class="form-label">Nom et prénom</label>
            <input type="text" id="nom" name="nom" value="{{ old('nom') }}" class="form-control @error('nom') is-invalid @enderror" required maxlength="150" autofocus>
        </div>
        <div class="mb-3">
            <label for="telephone" class="form-label">Téléphone</label>
            <input type="tel" id="telephone" name="telephone" value="{{ old('telephone') }}" class="form-control @error('telephone') is-invalid @enderror" required maxlength="20" inputmode="tel">
            <div class="form-text">Le numéro donné à l'établissement : il servira d'identifiant.</div>
        </div>
        <div class="mb-3">
            <label for="email" class="form-label">E-mail <span class="text-muted">(facultatif)</span></label>
            <input type="email" id="email" name="email" value="{{ old('email') }}" class="form-control @error('email') is-invalid @enderror" maxlength="150">
        </div>
        @foreach(['pwd' => 'Mot de passe', 'pwd_confirmation' => 'Confirmer le mot de passe'] as $champ => $libelle)
            <div class="mb-3">
                <label for="{{ $champ }}" class="form-label">{{ $libelle }}</label>
                <div class="input-group">
                    <input type="password" id="{{ $champ }}" name="{{ $champ }}" class="form-control @error('pwd') is-invalid @enderror" required maxlength="100" autocomplete="new-password">
                    <button type="button" class="btn btn-outline-secondary js-voir" data-cible="{{ $champ }}" aria-label="Afficher"><i class="bi bi-eye"></i></button>
                </div>
                @if($champ === 'pwd')
                    <div class="form-text">Au moins 8 caractères, avec des lettres et des chiffres. Ne le donnez à personne.</div>
                @endif
            </div>
        @endforeach

        <div class="d-grid">
            <button type="submit" class="btn btn-guest"><i class="bi bi-send me-1"></i>Envoyer ma demande</button>
        </div>
    </form>
    <div class="text-center mt-3">
        <a href="{{ route('login') }}" class="small text-muted">Déjà un compte ? Se connecter</a>
    </div>
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('.js-voir').forEach(function (b) {
            b.addEventListener('click', function () {
                const champ = document.getElementById(b.dataset.cible);
                champ.type = champ.type === 'password' ? 'text' : 'password';
            });
        });
    </script>
@endpush
