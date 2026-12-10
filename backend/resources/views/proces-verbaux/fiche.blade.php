<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.1cm 1.6cm 1.1cm 1.6cm; }
    body { font-family: 'Times-Roman', 'Times New Roman', serif; font-size: 11pt; color: #111; margin: 0; }
    .page { page-break-after: always; }
    .page.derniere { page-break-after: auto; }
    table { border-collapse: collapse; }
    .entete { width: 100%; border-bottom: 2.4pt solid #1b1b1b; }
    .entete td { vertical-align: middle; padding-bottom: 5pt; }
    .entete .gauche { width: 21%; text-align: center; }
    .entete .centre { text-align: center; font-family: 'Helvetica', sans-serif; }
    .entete .droite { width: 17%; text-align: center; }
    .legende { font-family: 'Helvetica', sans-serif; font-size: 7pt; font-weight: bold; margin-top: 3pt; }
    .pays, .universite { font-weight: bold; font-size: 11pt; }
    .devise { font-style: italic; font-size: 7.5pt; margin-top: 1pt; }
    .etoiles { font-size: 6pt; letter-spacing: 0.5pt; line-height: 1; margin: 1pt 0; }
    .ecole { font-weight: bold; font-size: 8.6pt; }
    h1 { text-align: center; font-size: 17pt; font-weight: bold; text-decoration: underline; margin: 10pt 0 8pt; }
    .infos { margin: 0 0 12pt 1.2cm; }
    .infos p { margin: 0 0 7pt; }
    .infos .these { min-height: 0.9cm; }
    .infos strong { font-weight: bold; }
    .grille { width: 100%; margin-bottom: 8pt; }
    .grille th, .grille td { border: 0.8pt solid #111; padding: 3pt 4pt; vertical-align: top; text-align: left; font-weight: normal; }
    .grille th { font-size: 10.5pt; }
    .grille .critere { width: 30%; }
    .grille .valide { width: 8%; white-space: nowrap; }
    .grille .non-valide { width: 11%; white-space: nowrap; }
    .grille .reserve { width: 17%; white-space: nowrap; }
    .grille .remarques { width: 34%; }
    .grille .comite-valide { width: 9%; white-space: nowrap; }
    .grille .remarques-generales { width: 35%; }
    .grille .libre { width: 28%; }
    .grille .une-ligne { white-space: nowrap; }
    .grille td.coche { text-align: center; vertical-align: middle; }
    .saisie { font-family: 'Helvetica', sans-serif; font-size: 9.5pt; color: #14376b; }
    .coche .saisie { font-size: 15pt; font-weight: bold; }
    .saisie p { margin: 0 0 3pt; }
    .grille .ligne td { height: 1.15cm; }
    .grille .ligne-comite td { height: 1.5cm; }
    .admis { font-weight: bold; font-size: 11.5pt; margin: 0 0 6pt 12pt; }
    .admis .case { display: inline-block; width: 11pt; height: 11pt; border: 0.9pt solid #111; text-align: center; line-height: 11pt; vertical-align: middle; margin: 0 3pt 0 8pt; }
    .admis .case .saisie { font-size: 10pt; font-weight: bold; }
    .admis .espace { display: inline-block; width: 14pt; }
    .comite-titre { font-weight: bold; font-size: 12pt; margin: 2pt 0 5pt 12pt; }
    .regles { margin: 0 0 6pt 22pt; padding: 0; font-size: 9.5pt; line-height: 1.35; }
    .date { text-align: right; font-family: 'Helvetica', sans-serif; font-size: 10pt; margin: 2pt 0 8pt; }
    .signatures { font-family: 'Helvetica', sans-serif; font-size: 10pt; margin-left: 0.6cm; }
    .signatures p { margin: 0 0 4pt; }
    .signatures .directeur { margin-bottom: 1.2cm; }
    .membres { width: 100%; table-layout: fixed; margin-top: 4pt; }
    .membres td { padding: 0 6pt 22pt 0; vertical-align: top; }
    .pied { width: 100%; }
    .pied td { vertical-align: top; padding: 0; }
    .pied-qr { width: 4cm; text-align: center; }
    .qr-adresse { white-space: nowrap; }
    .qr { width: 2.1cm; height: 2.1cm; }
    .qr-legende { font-family: 'Helvetica', sans-serif; font-size: 6.5pt; color: #444; margin-top: 2pt; line-height: 1.25; }
</style>
</head>
<body>
@foreach ($fiches as $fiche)
    @php($pv = $fiche['pv'])
    @php($candidature = $fiche['candidature'])
    <div class="page{{ $loop->last ? ' derniere' : '' }}">
        @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])

        <h1>FICHE D'ÉVALUATION</h1>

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
            <p>Nom du Co-directeur de thèse : <strong>{{ $fiche['co_directeur'] ?? '' }}</strong></p>
        </div>

        <table class="grille">
            <tr>
                <th class="critere">{{ $candidature ? 'Évaluation du projet de thèse' : $fiche['libelles']['tableau_rapport'] }}</th>
                <th class="valide">Validé</th>
                <th class="non-valide">Non validé</th>
                <th class="reserve">Validé sous réserve</th>
                @if ($candidature)
                <th class="remarques"><span class="une-ligne">Remarques et Recommandations</span></th>
                @else
                <th class="remarques"><span class="une-ligne">Remarques et Recommandations</span><br><span class="une-ligne">(Crédits accordés @if ($pv && $pv['credits'] !== null)<span class="saisie">{{ $pv['credits'] }}</span>@else&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;@endif/150)</span></th>
                @endif
            </tr>
            <tr class="ligne">
                <td>{{ $candidature ? 'Pertinence, originalité et faisabilité du projet présenté' : $fiche['libelles']['critere_rapport'] }}</td>
                @foreach (['valide', 'non_valide', 'valide_sous_reserve'] as $avis)
                    <td class="coche">@if ($pv && $pv['avis_rapport'] === $avis)<span class="saisie">X</span>@endif</td>
                @endforeach
                <td class="saisie">@if ($pv)@foreach ($pv['remarques_rapport'] as $ligne)<p>{!! nl2br(e($ligne)) !!}</p>@endforeach @endif</td>
            </tr>
        </table>

        @unless ($candidature)
        <table class="grille">
            <tr>
                <th class="critere">{{ $fiche['libelles']['tableau_document'] }}</th>
                <th class="valide">Validé</th>
                <th class="non-valide">Non validé</th>
                <th class="reserve">Validé sous réserve</th>
                <th class="remarques"><span class="une-ligne">Remarques et Recommandations</span><br><span class="une-ligne">réservées à l'École Doctorale</span></th>
            </tr>
            <tr class="ligne">
                <td class="saisie">{{ $pv['formations'] ?? '' }}</td>
                @foreach (['valide', 'non_valide', 'valide_sous_reserve'] as $avis)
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
            <tr class="ligne-comite"><td></td><td></td><td></td><td></td><td></td></tr>
        </table>

        <ul class="regles">
            <li>Admis : le candidat est inscrit en première année de doctorat (D1)</li>
            <li>Ajourné : le candidat présente de nouveau son projet, corrigé, lors d'une prochaine séance</li>
            <li>Non admis : la candidature est close.</li>
        </ul>
        @else
        <div class="comite-titre">Avis du comité de suivi sur le projet :</div>
        <table class="grille">
            <tr>
                <th class="comite-valide">Validé</th>
                <th class="non-valide">Non validé</th>
                <th class="reserve">Validé sous réserve</th>
                <th class="remarques-generales"><span class="une-ligne">Remarques et Recommandations</span><br>Générales</th>
                <th class="libre"></th>
            </tr>
            <tr class="ligne-comite">
                @foreach (['valide', 'non_valide', 'valide_sous_reserve'] as $avis)
                    <td class="coche">@if ($pv && $pv['avis_comite'] === $avis)<span class="saisie">X</span>@endif</td>
                @endforeach
                <td class="saisie">@if ($pv)@foreach ($pv['remarques_generales'] as $ligne)<p>{!! nl2br(e($ligne)) !!}</p>@endforeach @endif</td>
                <td class="saisie">@if ($pv && $pv['observation']){!! nl2br(e($pv['observation'])) !!}@endif</td>
            </tr>
        </table>

        <div class="admis">ADMIS :
            <span class="case">@if ($pv && $pv['admis'] === true)<span class="saisie">X</span>@endif</span> Oui
            <span class="espace"></span>
            <span class="case">@if ($pv && $pv['admis'] === false)<span class="saisie">X</span>@endif</span> Non
        </div>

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

        <table class="pied"><tr><td class="pied-signatures">
        <div class="signatures">
            <p class="directeur">Nom et signature du directeur de thèse : @if ($fiche['directeur'])<strong>{{ $fiche['directeur'] }}</strong>@endif</p>
            <p>{{ $candidature ? 'Nom et signatures des membres du jury :' : 'Nom et signatures des autres membres du comité de suivi du doctorant (en cas de création) :' }}</p>
            @if ($fiche['comite'])
                <table class="membres">
                    @foreach (array_chunk($fiche['comite'], 2) as $rangee)
                        <tr>@foreach ($rangee as $membre)<td>{{ $membre }}</td>@endforeach @if (count($rangee) === 1)<td></td>@endif</tr>
                    @endforeach
                </table>
            @endif
        </div>
        </td><td class="pied-qr">
            <img class="qr" src="{{ $qr }}" alt="QR code">
            <div class="qr-legende">Authenticité :<br><span class="qr-adresse">{{ $plateforme }}</span></div>
        </td></tr></table>
    </div>
@endforeach
</body>
</html>
