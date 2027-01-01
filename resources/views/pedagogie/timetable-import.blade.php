@extends('layouts.app')

@section('title', 'Importer des emplois du temps (Word ou PDF)')

@section('content')
<div class="mb-3"><a href="{{ route('pedagogie.timetable') }}" class="small"><i class="bi bi-arrow-left"></i> Emploi du temps</a></div>
@include('pedagogie._resultats-edt')
@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

<div class="card theme-card shadow-sm">
    <div class="card-header theme-header"><h5 class="mb-0 fw-bold"><i class="bi bi-file-earmark-word me-2"></i>Importer des emplois du temps faits sous Word (ou en PDF)</h5></div>
    <div class="card-body">
        <p>Déposez les fichiers Word (.docx) ou PDF des emplois du temps : un fichier par classe, ou un seul fichier avec tous les tableaux (une page par classe en PDF).
            Chaque tableau doit avoir une ligne avec les jours (Lundi, Mardi…) et les heures dans la première colonne.</p>
        <ul class="small text-muted">
            <li>Vous vérifiez tout avant l'enregistrement : la classe de chaque tableau et la matière de chaque libellé (MATH, H/G, ECM…).</li>
            <li>L'enseignant de chaque cours est celui de la matière dans la classe : pensez à affecter les enseignants aux matières des classes.</li>
            <li>Un PDF fait depuis Word ou Excel se lit ; un PDF scanné (une image) ne peut pas être lu : demandez alors le fichier Word d'origine.</li>
            <li>Un ancien .doc : ouvrez-le dans Word, « Enregistrer sous » .docx.</li>
        </ul>
        <form method="POST" action="{{ route('pedagogie.timetable.import.analyser') }}" enctype="multipart/form-data" class="row g-3 align-items-end">
            @csrf
            <div class="col-md-6">
                <label class="form-label">Fichiers Word (.docx) ou PDF</label>
                <input type="file" name="fichiers[]" class="form-control" accept=".docx,.pdf,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" multiple required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Année scolaire</label>
                <select name="id_annee" class="form-select" required>
                    @foreach($annees as $a)<option value="{{ $a->id_anneeScolaire }}" @selected($a->id_anneeScolaire == $idAnnee)>{{ $a->annee }}</option>@endforeach
                </select>
            </div>
            <div class="col-md-3"><button class="btn btn-primary w-100"><i class="bi bi-search me-1"></i>Lire les fichiers</button></div>
        </form>
    </div>
</div>
@endsection
