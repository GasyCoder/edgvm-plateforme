@extends('verification.gabarit')

@section('titre', 'Vérification d\'une carte de doctorat')

@section('contenu')
    @if (! $doctorant)
        <div class="etat annule">Aucune carte ne correspond à ce code</div>
        <p class="note">La carte présentée n'a pas été produite par la plateforme de l'École, ou le code a été mal recopié.</p>
    @else
        <div class="etat {{ $etat['classe'] }}">{{ $etat['titre'] }}</div>
        @if ($etat['explication'])<p class="explication">{{ $etat['explication'] }}</p>@endif
        <dl>
            <dt>Doctorant</dt><dd>{{ $doctorant->nomComplet() }}</dd>
            <dt>N° d'inscription</dt><dd>{{ $doctorant->matricule }}</dd>
            @if ($etat['annee'])
                <dt>Inscription</dt><dd>{{ $etat['annee'] }}</dd>
                @if ($doctorant->equipeAccueil)<dt>Équipe</dt><dd>{{ $doctorant->equipeAccueil->sigle }}</dd>@endif
            @endif
        </dl>
        <p class="note">Comparez ces informations avec la carte, et la photo avec la personne qui la présente. En cas de doute, contactez la scolarité de l'École doctorale.</p>
    @endif
@endsection
