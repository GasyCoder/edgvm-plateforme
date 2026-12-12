@extends('verification.gabarit')

@section('titre', 'Vérification d\'un avis de soutenance')

@section('contenu')
    @if (! $passage)
        <div class="etat annule">Aucun avis ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, la soutenance a été supprimée, ou le code a été mal recopié.</p>
    @else
        <div class="etat {{ $etat['classe'] }}">{{ $etat['titre'] }}</div>
        @if ($etat['explication'])<p class="explication">{{ $etat['explication'] }}</p>@endif
        @if ($details)
            <dl>
                <dt>Doctorant</dt><dd>{{ $passage->doctorant->nomComplet() }}</dd>
                <dt>Thèse</dt><dd>{{ \App\Support\AvisSoutenance::titreThese($passage) }}</dd>
                <dt>Date</dt><dd>{{ \App\Support\Courriel::date($passage->debut) }}</dd>
                <dt>Heure</dt><dd>{{ \App\Support\AvisSoutenance::heure($passage) }}</dd>
                @if ($passage->seance->lieu)<dt>Lieu</dt><dd>{{ $passage->seance->lieu }}</dd>@endif
            </dl>
        @endif
        <p class="note">Comparez ces informations avec l'avis présenté. En cas de doute, contactez la scolarité de l'École doctorale.</p>
    @endif
@endsection
