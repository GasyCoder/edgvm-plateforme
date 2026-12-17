{{-- Liste des candidats (Évaluations > Candidats) : en-tête, titre et QR code répétés sur chaque feuille, A4 portrait --}}
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 4.15cm 1cm 1.15cm 1cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 9.5pt; color: #1b1b1b; margin: 0; }
    table { border-collapse: collapse; }
    .haut { position: fixed; top: -3.6cm; left: 0; right: 0; }
    .haut.long { top: -4.1cm; }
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
    .intitule { width: 100%; margin-top: 3pt; }
    .intitule td { vertical-align: middle; }
    .intitule .cote { width: 2.2cm; text-align: right; }
    .intitule .cote img { width: 1.7cm; height: 1.7cm; }
    h1 { text-align: center; font-size: 13pt; margin: 0 0 2pt; line-height: 1.2; }
    .precisions { text-align: center; font-size: 9pt; margin: 0; color: #333; }
    .liste { width: 100%; table-layout: fixed; }
    .liste th { background: #14563f; color: #fff; text-align: left; font-size: 9.3pt; padding: 5pt 6pt; border: 0.6pt solid #14563f; }
    .liste td { padding: 4.5pt 6pt; border: 0.6pt solid #b9c2bd; vertical-align: top; line-height: 1.2; word-wrap: break-word; }
    .liste tr { page-break-inside: avoid; }
    .liste .centre { text-align: center; }
    .liste .encadrant { font-size: 8pt; }
    .equipes { margin: 7pt 0 0; font-size: 7.5pt; color: #444; line-height: 1.35; }
    .signature { width: 100%; margin-top: 10pt; page-break-inside: avoid; }
    .signature td { vertical-align: top; }
    .signature .legende-qr { width: 55%; font-size: 7.5pt; color: #444; line-height: 1.3; }
    .signature .place { height: 1.5cm; }
    .pied { position: fixed; bottom: -0.7cm; left: 0; right: 0; border-top: 0.5pt solid #999; padding-top: 3pt; font-size: 7pt; color: #555; }
</style>
</head>
<body>
<div class="pied">{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}, {{ \App\Support\ReglagesApplication::texte('ecole.universite') }}. {{ \App\Support\ReglagesApplication::texte('ecole.arrete') }}</div>

<div class="haut">
    @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])
    <table class="intitule">
        <tr>
            <td class="cote"></td>
            <td><h1>{{ $titre }}</h1><p class="precisions">{{ $precisions }}</p></td>
            <td class="cote"><img src="{{ $qr }}" alt="QR code"></td>
        </tr>
    </table>
</div>

<table class="liste">
    <thead>
        <tr>
            <th class="centre" style="width: 7%">N°</th>
            @if ($references)<th class="centre" style="width: 13%">Réf. dossier</th>@endif
            <th style="width: {{ $references ? 40 : 42 }}%">Nom et prénom(s)</th>
            <th>Université ou diplôme</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lignes as $ligne)
            <tr>
                <td class="centre">{{ $ligne['numero'] }}</td>
                @if ($references)<td class="centre">{{ $ligne['reference'] }}</td>@endif
                <td><strong>{{ $ligne['nom'] }}</strong></td>
                <td>{{ $ligne['diplome'] }}@if ($ligne['diplome'] !== '' && $ligne['universite'] !== '')<br>@endif{{ $ligne['universite'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="signature">
    <tr>
        <td class="legende-qr">Liste arrêtée à {{ $lignes->count() }} {{ $lignes->count() > 1 ? 'candidats' : 'candidat' }}.<br>Le QR code en haut de chaque feuille permet de vérifier son authenticité.</td>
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
