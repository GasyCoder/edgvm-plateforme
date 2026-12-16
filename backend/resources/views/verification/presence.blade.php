@extends('verification.gabarit')

@section('titre', 'Vérification d\'une fiche de présence')

@section('contenu')
    @if (! $fiche)
        <div class="etat annule">Aucune fiche de présence ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, ou le code a été mal recopié.</p>
    @else
        <div class="etat valide">Fiche de présence authentique</div>
        <dl>
            <dt>Titre</dt><dd>{{ $fiche['titre'] }}</dd>
            @if ($fiche['date'])<dt>Date</dt><dd>{{ \App\Support\GabaritActe::dateLongue($fiche['date']) }}</dd>@endif
            @if ($fiche['moment'])<dt>Moment</dt><dd>{{ $fiche['moment'] }}</dd>@endif
            @if ($fiche['lieu'] !== '')<dt>Lieu</dt><dd>{{ $fiche['lieu'] }}</dd>@endif
            <dt>Établie le</dt><dd>{{ \App\Support\GabaritActe::dateLongue($fiche['etablie_le']) }}</dd>
            <dt>Lignes</dt><dd>{{ $fiche['lignes'] }}</dd>
        </dl>
        <p class="note">Le modèle de la fiche vient de l'École. Les noms et les signatures sont écrits à la main le jour même : la plateforme ne les connaît pas.</p>
    @endif
@endsection
