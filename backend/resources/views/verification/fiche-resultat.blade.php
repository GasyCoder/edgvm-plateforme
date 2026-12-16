@extends('verification.gabarit')

@section('titre', 'Vérification d\'une fiche d\'évaluation')

@section('contenu')
    @if (! $fiche)
        <div class="etat annule">Aucune fiche d'évaluation ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, son évaluation a été supprimée, ou le code a été mal recopié.</p>
    @else
        @if ($fiche['a_jour'])
            <div class="etat valide">Fiche établie par l'École, à jour</div>
        @else
            <div class="etat attention">Évaluation modifiée depuis cette fiche</div>
            <p class="explication">Demandez à l'École la fiche à jour.</p>
        @endif
        <dl>
            <dt>Document</dt><dd>{{ $fiche['titre'] }}</dd>
            <dt>{{ $fiche['qualite'] }}</dt><dd>{{ $fiche['nom'] }}</dd>
            <dt>Audition</dt><dd>{{ \App\Support\GabaritActe::dateLongue($fiche['date']) }}</dd>
            <dt>Établie le</dt><dd>{{ \App\Support\GabaritActe::dateLongue($fiche['etablie_le']) }}</dd>
        </dl>
        <p class="note">Cette page ne confirme pas le texte imprimé : la fiche ne fait foi que signée par le directeur de l'École. En cas de doute, comparez-la avec l'exemplaire du dossier, à la scolarité.</p>
    @endif
@endsection
