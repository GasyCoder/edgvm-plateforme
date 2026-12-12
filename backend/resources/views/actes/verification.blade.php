@extends('verification.gabarit')

@section('titre', 'Vérification d\'un acte')

@section('contenu')
    @if (! $acte)
        <div class="etat annule">Aucun acte ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été délivré par la plateforme de l'École, ou le code a été mal recopié.</p>
    @else
    @if ($acte->estAnnule())
        <div class="etat annule">Acte annulé le {{ $acte->annule_le->locale('fr')->translatedFormat('d F Y') }}</div>
    @else
        <div class="etat valide">Acte authentique et valide</div>
    @endif
    <dl>
        <dt>Document</dt><dd>{{ $acte->modele->nom }}</dd>
        <dt>Numéro</dt><dd>{{ $acte->numero }}</dd>
        <dt>Délivré à</dt><dd>{{ $acte->doctorant->nomComplet() }}</dd>
        <dt>Le</dt><dd>{{ $acte->delivre_le->locale('fr')->translatedFormat('d F Y') }}</dd>
    </dl>
    <p class="note">Comparez ces informations avec le document présenté. En cas de doute, contactez la scolarité de l'École doctorale.</p>
    @endif
@endsection
