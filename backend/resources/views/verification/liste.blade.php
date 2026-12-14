@extends('verification.gabarit')

@section('titre', 'Vérification d\'une liste')

@section('contenu')
    @if (! $liste)
        <div class="etat annule">Aucune liste ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, ou le code a été mal recopié.</p>
    @else
        <div class="etat valide">Liste authentique</div>
        <dl>
            <dt>Titre</dt><dd>{{ $liste['titre'] }}</dd>
            <dt>Établie le</dt><dd>{{ \App\Support\GabaritActe::dateLongue($liste['date']) }}</dd>
            <dt>Nombre</dt><dd>{{ $liste['nombre'] }}</dd>
        </dl>
        <p class="note">Comparez le titre, la date et le nombre avec la liste présentée. Les noms ne sont pas affichés ici. En cas de doute, contactez la scolarité de l'École doctorale.</p>
    @endif
@endsection
