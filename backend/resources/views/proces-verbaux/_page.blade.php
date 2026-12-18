{{-- Une fiche d'évaluation (doctorant ou candidat) : $fiche, logos, $qr, $adresse, et $numero pour une fiche délivrée comme acte --}}
@php($pv = $fiche['pv'])
@php($candidature = $fiche['candidature'] ?? false)
    @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])

    <table class="titre">
        <tr>
            <td class="cote"></td>
            <td><h1>FICHE D'ÉVALUATION</h1></td>
            <td class="cote">@if ($fiche['numero_programme'] ?? null)<span class="numero">N° {{ $fiche['numero_programme'] }}</span><br><span class="horaire">{{ $fiche['horaire'] }}</span>@endif</td>
        </tr>
    </table>

    <div class="infos">
        <p>Nom du {{ $candidature ? 'candidat' : 'doctorant' }} : <strong>{{ $fiche['doctorant'] }}</strong></p>
        <p>Niveau : <strong>{{ $fiche['niveau'] ?? '' }}</strong></p>
        @if ($fiche['equipe'])
            <p>{{ $fiche['equipe']['sigle'] }} : <strong>{{ $fiche['equipe']['nom'] }}</strong></p>
        @else
            <p>Équipe d'accueil : <strong></strong></p>
        @endif
        <p class="these">Titre de la thèse : <strong>{{ $fiche['these'] ?? '' }}</strong></p>
        <p>Nom du Directeur de thèse : <strong>{{ $fiche['directeur'] ?? '' }}</strong></p>
        @if ($fiche['co_directeur'])
            <p>Nom du Co-directeur de thèse : <strong>{{ $fiche['co_directeur'] }}</strong></p>
        @endif
    </div>

    <table class="grille{{ $candidature ? '' : ' quatre' }}">
        <tr>
            <th class="critere">{{ $candidature ? 'Évaluation du projet de thèse' : $fiche['libelles']['tableau_rapport'] }}</th>
            <th class="valide">Validé</th>
            <th class="non-valide">Non validé</th>
            @unless ($candidature)<th class="ajourne">Ajourné(e)</th>@endunless
            <th class="reserve">Validé sous réserve</th>
            @if ($candidature)
            <th class="remarques"><span class="une-ligne">Remarques et Recommandations</span></th>
            @else
            <th class="remarques"><span class="une-ligne">Remarques et Recommandations</span><br><span class="une-ligne">(Crédits accordés @if ($pv && $pv['credits'] !== null)<span class="saisie">{{ $pv['credits'] }}</span>@else&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;@endif/150)</span></th>
            @endif
        </tr>
        <tr class="ligne">
            <td>{{ $candidature ? 'Pertinence, originalité et faisabilité du projet présenté' : $fiche['libelles']['critere_rapport'] }}</td>
            @foreach ($candidature ? ['valide', 'non_valide', 'valide_sous_reserve'] : ['valide', 'non_valide', 'ajourne', 'valide_sous_reserve'] as $avis)
                <td class="coche">@if ($pv && $pv['avis_rapport'] === $avis)<span class="saisie">X</span>@endif</td>
            @endforeach
            <td class="saisie">@if ($pv)@foreach ($pv['remarques_rapport'] as $ligne)<p>{!! nl2br(e($ligne)) !!}</p>@endforeach @endif</td>
        </tr>
    </table>

    @unless ($candidature)
    <table class="grille quatre">
        <tr>
            <th class="critere">{{ $fiche['libelles']['tableau_document'] }}</th>
            <th class="valide">Validé</th>
            <th class="non-valide">Non validé</th>
            <th class="ajourne">Ajourné(e)</th>
            <th class="reserve">Validé sous réserve</th>
            <th class="remarques"><span class="une-ligne">Remarques et Recommandations</span><br><span class="une-ligne">réservées à l'École Doctorale</span></th>
        </tr>
        <tr class="ligne">
            <td class="saisie">{{ $pv['formations'] ?? '' }}</td>
            @foreach (['valide', 'non_valide', 'ajourne', 'valide_sous_reserve'] as $avis)
                <td class="coche">@if ($pv && $pv['avis_document'] === $avis)<span class="saisie">X</span>@endif</td>
            @endforeach
            <td class="saisie">@if ($pv && $pv['remarques_ecole']){!! nl2br(e($pv['remarques_ecole'])) !!}@endif</td>
        </tr>
    </table>
    @endunless

    @if ($candidature)
    <div class="comite-titre">Avis du jury sur le projet :</div>
    <table class="grille">
        <tr>
            <th class="comite-valide">Admis</th>
            <th class="non-valide">Ajourné</th>
            <th class="reserve">Non admis</th>
            <th class="remarques-generales"><span class="une-ligne">Remarques et Recommandations</span><br>Générales</th>
            <th class="libre"></th>
        </tr>
        <tr class="ligne-comite">@foreach (['admis', 'ajourne', 'non_admis'] as $decision)<td class="coche">@if ($pv && ($pv['decision'] ?? null) === $decision)<span class="saisie">X</span>@endif</td>@endforeach<td class="saisie">@if ($pv)@foreach ($pv['remarques_generales'] as $ligne)<p>{!! nl2br(e($ligne)) !!}</p>@endforeach @endif</td><td></td></tr>
    </table>

    <ul class="regles">
        <li>Admis : le candidat est inscrit en première année de doctorat (D1)</li>
        <li>Ajourné : le candidat présente de nouveau son projet, corrigé, lors d'une prochaine séance</li>
        <li>Non admis : la candidature est close.</li>
    </ul>
    @else
    <div class="comite-titre">Avis du comité de suivi sur le projet :</div>
    <table class="grille quatre">
        <tr>
            <th class="comite-valide">Validé</th>
            <th class="non-valide">Non validé</th>
            <th class="ajourne">Ajourné(e)</th>
            <th class="reserve">Validé sous réserve</th>
            <th class="remarques-generales"><span class="une-ligne">Remarques et Recommandations</span><br>Générales</th>
            <th class="libre"></th>
        </tr>
        <tr class="ligne-comite">
            @foreach (['valide', 'non_valide', 'ajourne', 'valide_sous_reserve'] as $avis)
                <td class="coche">@if ($pv && $pv['avis_comite'] === $avis)<span class="saisie">X</span>@endif</td>
            @endforeach
            <td class="saisie">@if ($pv)@foreach ($pv['remarques_generales'] as $ligne)<p>{!! nl2br(e($ligne)) !!}</p>@endforeach @endif</td>
            <td class="saisie">@if ($pv && $pv['observation']){!! nl2br(e($pv['observation'])) !!}@endif</td>
        </tr>
    </table>

    @unless ($pv['sans_decision'] ?? false)
    <div class="admis">ADMIS :
        <span class="case">@if ($pv && $pv['admis'] === true)<span class="saisie">X</span>@endif</span> Oui
        <span class="espace"></span>
        <span class="case">@if ($pv && $pv['admis'] === false)<span class="saisie">X</span>@endif</span> Non
        @if ($pv && ($pv['decision'] ?? null))<span class="espace"></span><span class="saisie">{{ $pv['decision'] }}</span>@endif
    </div>
    @endunless

    <ul class="regles">
        <li>{{ $fiche['libelles']['regle_validation'] }}</li>
        <li>La validation sous réserve implique une acceptation suite aux modifications demandées par le jury</li>
        <li>La non validation implique une présentation du document modifié et éventuellement d'un exposé dans un délai de deux semaines après la première évaluation.</li>
    </ul>
    @endif

    @if ($pv)
        <div class="date">Date : <span class="saisie" style="font-size: 10pt">{{ $pv['date'][0] }} / {{ $pv['date'][1] }} / {{ $pv['date'][2] }}</span></div>
    @else
        <div class="date">Date : ........ / ........ / ..............</div>
    @endif

    <table class="fiche-pied"><tr><td class="pied-signatures">
    <div class="signatures">
        <p class="directeur">Nom et signature du directeur de thèse : @if ($fiche['directeur'])<strong>{{ $fiche['directeur'] }}</strong>@endif</p>
        <p>{{ $candidature ? 'Nom et signatures des membres du jury :' : 'Nom et signatures des autres membres du comité de suivi du doctorant (en cas de création) :' }}</p>
        @if ($fiche['comite'])
            <table class="membres">
                @foreach (array_chunk($fiche['comite'], 2) as $rangee)
                    <tr @class(['dernier' => $loop->last])>@foreach ($rangee as $membre)<td>{{ $membre }}</td>@endforeach @if (count($rangee) === 1)<td></td>@endif</tr>
                @endforeach
            </table>
        @endif
    </div>
    </td><td class="fiche-pied-qr">
        @if ($qr)<img class="qr" src="{{ $qr }}" alt="QR code">@endif
        <div class="qr-legende">@if ($numero ?? null)<strong>N° {{ $numero }}</strong><br>Authenticité :<br>{!! str_replace('/verifier/', '/verifier/<br>', e($adresse)) !!}@else Authenticité :<br><span class="qr-adresse">{{ $adresse }}</span>@endif</div>
    </td></tr></table>
