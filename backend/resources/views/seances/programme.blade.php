<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0.7cm 1.2cm 1.1cm 1.2cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 9pt; color: #1b1b1b; margin: 0; }
    table { border-collapse: collapse; }
    .entete { width: 100%; border-bottom: 1.2pt solid #1b1b1b; }
    .entete td { vertical-align: middle; padding-bottom: 3pt; }
    .entete .gauche { width: 18%; text-align: center; }
    .entete .centre { text-align: center; line-height: 1.15; }
    .entete .droite { width: 18%; text-align: center; }
    .entete .gauche img { height: 1.1cm !important; }
    .entete .droite img { height: 1.5cm !important; }
    .legende { font-size: 6.5pt; font-weight: bold; margin-top: 1pt; }
    .pays, .universite { font-weight: bold; font-size: 9.5pt; }
    .devise { font-style: italic; font-size: 7pt; margin-bottom: 2pt; }
    .etoiles { display: none; }
    .ecole { font-weight: bold; font-size: 8.4pt; margin-top: 1pt; }
    .intitule { width: 100%; margin-top: 4pt; }
    .intitule td { vertical-align: middle; }
    .intitule .cote { width: 2.6cm; text-align: right; }
    .intitule .cote img { width: 1.9cm; height: 1.9cm; }
    h1 { text-align: center; font-size: 13pt; margin: 0; line-height: 1.15; }
    .titre { text-align: center; font-size: 12pt; font-weight: bold; margin: 0 0 2pt; line-height: 1.2; }
    .avis { text-align: center; font-size: 9pt; font-weight: bold; color: #a33a00; margin: 0 0 2pt; }
    .avis.annulee { color: #b3261e; }
    .infos { width: 100%; margin: 3pt 0 5pt; }
    .infos td { width: 33.3%; padding: 1.5pt 12pt 1.5pt 0; vertical-align: top; }
    .infos span { color: #555; }
    .programme { width: 100%; }
    .programme th { background: #14563f; color: #fff; text-align: left; font-size: 9pt; padding: 4pt 6pt; border: 0.6pt solid #14563f; }
    .programme td { padding: 3.5pt 5pt; border: 0.6pt solid #b9c2bd; vertical-align: top; line-height: 1.2; }
    .programme tr { page-break-inside: avoid; }
    .programme .etroit { white-space: nowrap; width: 1%; }
    .programme .nom { width: 17%; }
    .programme .remarque { font-style: italic; color: #a33a00; }
    .programme .comite { width: 27%; }
    /* Les sujets sont en majuscules, plus larges : un corps un peu plus petit garde autant de passages par feuille */
    .programme .sujet { font-size: 8.2pt; }
    .programme .comite div, .commun div { padding-left: 6pt; text-indent: -6pt; }
    .programme .comite .seul, .commun .seul { padding-left: 0; text-indent: 0; }
    .commun { width: 100%; margin: 0 0 5pt; }
    .commun td { vertical-align: top; padding: 0 12pt 1pt 0; }
    .commun .libelle { width: 1%; white-space: nowrap; color: #555; }
    .commun div { font-weight: bold; }
    .feuille { page-break-before: always; }
    .rappel { width: 100%; margin: 0 0 5pt; }
    .rappel td { vertical-align: bottom; font-size: 9pt; color: #333; }
    .rappel .cote { width: 2.6cm; text-align: right; }
    .rappel .cote img { width: 1.9cm; height: 1.9cm; }
    .programme .pause td { background: #f2f4f3; color: #444; font-style: italic; }
    .signature { width: 100%; margin-top: 6pt; page-break-inside: avoid; }
    .signature td { vertical-align: top; }
    .signature .qr { width: 2.3cm; }
    .signature .qr img { width: 2.1cm; height: 2.1cm; }
    .signature .legende-qr { width: 45%; vertical-align: middle; font-size: 7.5pt; color: #444; line-height: 1.3; }
    .signature .place { height: 1.3cm; }
    .pied { position: fixed; bottom: -0.65cm; left: 0; right: 0; border-top: 0.5pt solid #999; padding-top: 3pt; font-size: 7pt; color: #555; }

    /* Programme chargé : le tableau se resserre, puis tout le reste */
    .serre .programme th { font-size: 8.4pt; padding: 3pt 5pt; }
    .serre .programme td { font-size: 8.4pt; padding: 2.2pt 4.5pt; line-height: 1.12; }
    .serre .programme .comite { font-size: 7.8pt; }
    .serre .programme .sujet { font-size: 7.6pt; }
    .serre .signature { margin-top: 4pt; }
    .serre .signature .place { height: 1.1cm; }
    .dense .programme th { font-size: 7.8pt; padding: 2.2pt 4pt; }
    .dense .programme td { font-size: 7.6pt; padding: 1.3pt 4pt; line-height: 1.06; }
    .dense .programme .nom { width: 16%; }
    .dense .programme.un-nom .comite { width: 23%; }
    .dense .programme .sujet { font-size: 6.8pt; line-height: 1.12; }
    .dense .programme.un-nom .sujet { line-height: 1; }
    .dense .infos { margin: 1pt 0 3pt; font-size: 8.4pt; }
    .dense .infos td { padding-top: 0.5pt; padding-bottom: 0.5pt; }
    .dense .intitule { margin-top: 2pt; }
    .dense .intitule .cote img { width: 1.7cm; height: 1.7cm; }
    .dense h1 { font-size: 11.5pt; }
    .dense .titre { font-size: 10.5pt; margin-bottom: 0; }
    .dense .signature { margin-top: 3pt; font-size: 8.4pt; }
    .dense .signature .place { height: 1cm; }
    .dense .signature .qr img { width: 1.8cm; height: 1.8cm; }

    /* Feuilles suivantes, sans en-tête : la place libre va aux lignes */
    .serre .ample td, .dense .ample td, .aere .ample td { padding-top: 5pt; padding-bottom: 5pt; }
</style>
</head>
<body class="{{ $presentation }}">
<div class="pied">{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}, {{ \App\Support\ReglagesApplication::texte('ecole.universite') }}. {{ \App\Support\ReglagesApplication::texte('ecole.arrete') }}</div>

@include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])

<table class="intitule">
    <tr>
        <td class="cote"></td>
        <td>
            <h1>{{ $personnel ? 'PROGRAMME INDIVIDUEL' : 'PROGRAMME' }}</h1>
            <p class="titre">{{ $titre }}</p>
            @if ($mention)<p class="avis{{ $seance->statut === \App\Enums\StatutSeance::Annulee ? ' annulee' : '' }}">{{ $mention }}</p>@endif
            @if ($extrait)<p class="avis">{{ $extrait }}</p>@endif
        </td>
        <td class="cote"><img src="{{ $qr }}" alt="QR code"></td>
    </tr>
</table>

<table class="infos">
    @foreach (array_chunk($informations, 3, true) as $groupe)
        <tr>
            @foreach ($groupe as $libelle => $valeur)
                <td @if ($loop->last && $loop->count < 3) colspan="{{ 4 - $loop->count }}" @endif><span>{{ $libelle }} :</span> <strong>{{ $valeur }}</strong></td>
            @endforeach
        </tr>
    @endforeach
</table>
@foreach ($comite as $libelle => $noms)
    <table class="commun">
        @foreach (array_chunk($noms, 2) as $paire)
            <tr>
                <td class="libelle">@if ($loop->first){{ $libelle }} :@endif</td>
                @foreach ($paire as $nom)
                    <td><div @class(['seul' => count($noms) === 1])>{{ count($noms) > 1 ? '- ' : '' }}{{ $nom }}</div></td>
                @endforeach
                @if (count($paire) === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>
@endforeach

@php($colonnes = 5 + ($candidats ? 0 : 1) + ($comite_par_passage ? 1 : 0))
@foreach ($feuilles as $lignes)
@unless ($loop->first)
<table class="rappel feuille">
    <tr>
        <td><strong>{{ $titre }}</strong> (suite)<br>{{ $informations['Date'] }}@if ($seance->lieu), {{ $seance->lieu }}@endif @if ($mention)<br>{{ $mention }}@endif</td>
        <td class="cote"><img src="{{ $qr }}" alt="QR code"></td>
    </tr>
</table>
@endunless
<table @class(['programme', 'un-nom' => $lignes->every(fn (array $ligne) => count($ligne[$soutenance ? 'jury' : 'moderation'] ?? []) <= 1), 'ample' => ! $loop->first && (! $loop->last || $lignes->count() <= 7)])>
    <thead>
        <tr>
            <th class="etroit">N°</th>
            <th class="etroit">Horaire</th>
            <th class="nom">{{ $cas_speciaux ? 'Nom' : ($candidats ? 'Candidat' : 'Doctorant') }}</th>
            @unless ($candidats)<th class="etroit">Niveau</th>@endunless
            <th class="etroit">Équipe</th>
            <th>{{ $candidats && ! $cas_speciaux ? 'Projet de thèse' : 'Sujet' }}</th>
            @if ($comite_par_passage)
                <th class="comite">{{ $soutenance ? 'Jury' : 'Modération' }}</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach ($lignes as $ligne)
            @if ($ligne['pause'])
                <tr class="pause"><td></td><td class="etroit">{{ $ligne['debut'] }} - {{ $ligne['fin'] }}</td><td colspan="{{ $colonnes - 2 }}">{{ $ligne['nom'] }}</td></tr>
            @else
                <tr>
                    <td class="etroit">{{ $ligne['numero'] }}</td>
                    <td class="etroit"><strong>{{ $ligne['debut'] }} - {{ $ligne['fin'] }}</strong></td>
                    <td class="nom"><strong>{{ $ligne['nom'] }}</strong>@if ($ligne['remarque'])<div class="remarque">{{ $ligne['remarque'] }}</div>@endif</td>
                    @unless ($candidats)<td class="etroit">{{ $ligne['niveau'] }}</td>@endunless
                    <td class="etroit">{{ $ligne['equipe'] }}</td>
                    <td class="sujet">{{ $ligne['sujet'] }}</td>
                    @if ($comite_par_passage)
                        @php($noms = $soutenance ? $ligne['jury'] : $ligne['moderation'])
                        <td class="comite">@foreach ($noms as $nom)<div @class(['seul' => count($noms) === 1])>{{ count($noms) > 1 ? '- ' : '' }}{{ $nom }}</div>@endforeach</td>
                    @endif
                </tr>
            @endif
        @endforeach
    </tbody>
</table>
@endforeach

<table class="signature">
    <tr>
        <td class="qr"><img src="{{ $qr }}" alt="QR code"></td>
        <td class="legende-qr"><strong>Authenticité</strong><br>Scannez ce code pour vérifier<br>que le programme est à jour.</td>
        <td style="text-align: center">
            Fait à {{ $ville }}, le {{ $fait_le }}<br>
            {{ $fonction }}
            <div class="place"></div>
            <strong>{{ $directeur }}</strong>
        </td>
    </tr>
</table>
</body>
</html>
