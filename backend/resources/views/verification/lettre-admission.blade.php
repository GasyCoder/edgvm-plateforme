@extends('verification.gabarit')

@section('titre', 'Vérification d\'une lettre d\'admission')

@section('contenu')
    @if (! $lettre)
        <div class="etat annule">Aucune lettre d'admission ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, la présentation a été supprimée, ou le code a été mal recopié.</p>
    @else
        @if ($lettre['admis'])
            <div class="etat valide">Admission prononcée par le jury</div>
        @else
            <div class="etat annule">Décision du jury modifiée depuis cette lettre</div>
            <p class="explication">Cette lettre n'est plus valable. Renseignez-vous auprès de l'École.</p>
        @endif
        <dl>
            <dt>Document</dt><dd>Lettre d'admission en première année de doctorat</dd>
            <dt>Candidat(e)</dt><dd>{{ $lettre['nom'] }}</dd>
            <dt>Présentation</dt><dd>{{ \App\Support\GabaritActe::dateLongue($lettre['presentation']) }}</dd>
            <dt>Établie le</dt><dd>{{ \App\Support\GabaritActe::dateLongue($lettre['etablie_le']) }}</dd>
            @if ($lettre['admis'] && $lettre['lettre'])
                <dt>Lettre officielle</dt><dd>N° {{ $lettre['lettre']->numero }}, du {{ \App\Support\GabaritActe::dateLongue($lettre['lettre']->delivre_le) }}</dd>
            @endif
        </dl>
        <p class="note">Cette page ne confirme pas le texte imprimé : la lettre ne fait foi que signée par le directeur de l'École. En cas de doute, renseignez-vous à la scolarité.</p>
    @endif
@endsection
