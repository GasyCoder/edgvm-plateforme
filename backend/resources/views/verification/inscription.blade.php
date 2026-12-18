@extends('verification.gabarit')

@section('titre', 'Vérification d\'une fiche d\'inscription')

@section('contenu')
    @php($inscription = $fiche['inscription'] ?? null)
    @if (! $fiche)
        <div class="etat annule">Aucune fiche d'inscription ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, ou le code a été mal recopié.</p>
    @elseif ($fiche['vierge'])
        <div class="etat valide">Modèle de l'École</div>
        <dl>
            <dt>Document</dt><dd>Fiche d'inscription vierge</dd>
            <dt>Niveau</dt><dd>{{ $fiche['niveau'] }}</dd>
            <dt>Imprimée le</dt><dd>{{ \App\Support\GabaritActe::dateLongue($fiche['etablie_le']) }}</dd>
        </dl>
        <p class="note">Les informations ont été écrites à la main : la plateforme ne les connaît pas.</p>
    @elseif (! $inscription)
        <div class="etat annule">Fiche qui n'est plus valable</div>
        <p class="explication">L'inscription de cette fiche a été annulée ou modifiée. Demandez une nouvelle fiche.</p>
    @else
        @php($validee = $inscription->statut === \App\Enums\StatutInscription::Validee)
        <div class="etat {{ $validee ? 'valide' : 'attention' }}">{{ $validee ? 'Inscription validée' : 'Inscription pas encore validée' }}</div>
        <dl>
            <dt>Doctorant</dt><dd>{{ $inscription->doctorant->nomComplet() }}</dd>
            <dt>N° d'inscription</dt><dd>{{ $inscription->doctorant->matricule }}</dd>
            <dt>Année</dt><dd>{{ $inscription->anneeUniversitaire->libelle }}</dd>
            <dt>Niveau</dt><dd>{{ $fiche['niveau'] }}</dd>
            <dt>Imprimée le</dt><dd>{{ \App\Support\GabaritActe::dateLongue($fiche['etablie_le']) }}</dd>
        </dl>
        <p class="note">Cette fiche est une demande à compléter et à signer. Elle ne remplace pas l'attestation d'inscription délivrée par l'École.</p>
    @endif
@endsection
