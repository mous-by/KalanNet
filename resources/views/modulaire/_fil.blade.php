<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Formation modulaire</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                <li class="breadcrumb-item"><a href="{{ route('modulaire.index') }}">Classes</a></li>
                @foreach($fil ?? [] as $libelle => $lien)
                    <li class="breadcrumb-item {{ $lien ? '' : 'active' }}">@if($lien)<a href="{{ $lien }}">{{ $libelle }}</a>@else{{ $libelle }}@endif</li>
                @endforeach
            </ol>
        </nav>
    </div>
</div>
@if(session('success'))
    <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">{{ $errors->first() }}</div>
@endif
