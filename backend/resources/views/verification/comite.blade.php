@extends('verification.gabarit')

@section('titre', 'Vérification d\'un formulaire du comité de suivi')

@section('contenu')
    @php($inscription = $formulaire['inscription'] ?? null)
    @if (! $formulaire)
        <div class="etat annule">Aucun formulaire ne correspond à ce code</div>
        <p class="note">Le document présenté n'a pas été produit par la plateforme de l'École, ou le code a été mal recopié.</p>
    @elseif (! $formulaire['vierge'] && ! $inscription)
        <div class="etat annule">Formulaire qui n'est plus valable</div>
        <p class="explication">L'inscription de ce formulaire a été annulée ou modifiée. Demandez un nouveau formulaire.</p>
    @else
        <div class="etat valide">Formulaire de l'École</div>
        <dl>
            <dt>Document</dt><dd>{{ $formulaire['type']->document() }}{{ $formulaire['vierge'] ? ', vierge' : '' }}</dd>
            @if ($inscription)
                <dt>Doctorant</dt><dd>{{ $inscription->doctorant->nomComplet() }}</dd>
                <dt>N° d'inscription</dt><dd>{{ $inscription->doctorant->matricule }}</dd>
            @endif
            <dt>Imprimé le</dt><dd>{{ \App\Support\GabaritActe::dateLongue($formulaire['etabli_le']) }}</dd>
        </dl>
        <p class="note">Les avis, les remarques et les signatures ont été écrits à la main : la plateforme ne les connaît pas.</p>
    @endif
@endsection
