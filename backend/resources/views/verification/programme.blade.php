@extends('verification.gabarit')

@section('titre', 'Vérification d\'un programme')

@section('contenu')
    @if (! $seance)
        <div class="etat annule">Aucun programme ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, la séance a été supprimée, ou le code a été mal recopié.</p>
    @else
        <div class="etat {{ $etat['classe'] }}">{{ $etat['titre'] }}</div>
        @if ($etat['explication'])<p class="explication">{{ $etat['explication'] }}</p>@endif
        <dl>
            <dt>Séance</dt><dd>{{ $seance->intitule() }}</dd>
            <dt>Date</dt><dd>{{ \App\Support\Courriel::date($seance->date) }}</dd>
            @if ($seance->lieu)<dt>Lieu</dt><dd>{{ $seance->lieu }}</dd>@endif
            @unless ($personnel)<dt>Passages</dt><dd>{{ $passages->count() }}</dd>@endunless
        </dl>
        @if ($passages->isNotEmpty())
            <table>
                <thead><tr><th>Horaire</th><th>{{ $seance->aDesCasSpeciaux() ? 'Nom' : ($seance->pourCandidats() ? 'Candidat' : 'Doctorant') }}</th><th>Équipe</th></tr></thead>
                <tbody>
                    @foreach ($passages as $passage)
                        <tr><td>{{ $passage['horaire'] }}</td><td>{{ $passage['initiales'] }}</td><td>{{ $passage['equipe'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        <p class="note">Comparez ces informations avec la fiche présentée. {{ $personnel ? 'C\'est le programme d\'une seule personne, son nom est réduit aux initiales.' : 'Les noms sont réduits aux initiales, et une fiche marquée « Extrait » ne montre qu\'une partie des passages.' }} En cas de doute, contactez la scolarité de l'École doctorale.</p>
    @endif
@endsection
