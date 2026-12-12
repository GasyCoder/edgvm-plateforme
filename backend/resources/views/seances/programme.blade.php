<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0.9cm 1.3cm 1.3cm 1.3cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 9pt; color: #1b1b1b; margin: 0; }
    table { border-collapse: collapse; }
    .entete { width: 100%; border-bottom: 1.6pt solid #1b1b1b; }
    .entete td { vertical-align: middle; padding-bottom: 5pt; }
    .entete .gauche { width: 18%; text-align: center; }
    .entete .centre { text-align: center; }
    .entete .droite { width: 18%; text-align: center; }
    .legende { font-size: 7pt; font-weight: bold; margin-top: 3pt; }
    .pays, .universite { font-weight: bold; font-size: 10.5pt; }
    .devise { font-style: italic; font-size: 7.5pt; margin-top: 1pt; }
    .etoiles { font-size: 6pt; letter-spacing: 0.5pt; line-height: 1; margin: 1pt 0; }
    .ecole { font-weight: bold; font-size: 8.6pt; }
    h1 { text-align: center; font-size: 15pt; margin: 8pt 0 2pt; }
    .titre { text-align: center; font-size: 12pt; margin: 0 0 4pt; }
    .avis { text-align: center; font-size: 9.5pt; font-weight: bold; color: #a33a00; margin: 0 0 4pt; }
    .avis.annulee { color: #b3261e; }
    .infos { width: 100%; margin: 6pt 0 8pt; }
    .infos td { width: 33.3%; padding: 2.5pt 12pt 2.5pt 0; vertical-align: top; }
    .infos span { color: #555; }
    .programme { width: 100%; }
    .programme th { background: #14563f; color: #fff; text-align: left; font-size: 9pt; padding: 5pt 6pt; border: 0.6pt solid #14563f; }
    .programme td { padding: 3.5pt 5pt; border: 0.6pt solid #b9c2bd; vertical-align: top; line-height: 1.2; }
    .programme tr { page-break-inside: avoid; }
    .programme .etroit { white-space: nowrap; width: 1%; }
    .programme .nom { width: 16%; }
    .programme .comite { width: 15%; }
    .programme .pause td { background: #f2f4f3; color: #444; font-style: italic; }
    .signature { width: 100%; margin-top: 8pt; page-break-inside: avoid; }
    .signature td { vertical-align: top; }
    .signature .qr { width: 2.6cm; }
    .signature .qr img { width: 2.4cm; height: 2.4cm; }
    .signature .legende-qr { width: 45%; vertical-align: middle; font-size: 8pt; color: #444; line-height: 1.35; }
    .signature .place { height: 1.3cm; }
    .pied { position: fixed; bottom: -0.75cm; left: 0; right: 0; border-top: 0.5pt solid #999; padding-top: 3pt; font-size: 7.5pt; color: #555; }
</style>
</head>
<body>
<div class="pied">{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}, {{ \App\Support\ReglagesApplication::texte('ecole.universite') }}. {{ \App\Support\ReglagesApplication::texte('ecole.arrete') }}</div>

@include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])

<h1>PROGRAMME</h1>
<p class="titre">{{ $titre }}</p>
@if ($mention)<p class="avis{{ $seance->statut === \App\Enums\StatutSeance::Annulee ? ' annulee' : '' }}">{{ $mention }}</p>@endif
@if ($extrait)<p class="avis">{{ \App\Support\ProgrammeSeance::texteExtrait() }}</p>@endif

<table class="infos">
    @foreach (array_chunk($informations, 3, true) as $groupe)
        <tr>
            @foreach ($groupe as $libelle => $valeur)
                <td><span>{{ $libelle }} :</span> <strong>{{ $valeur }}</strong></td>
            @endforeach
        </tr>
    @endforeach
    @foreach ($comite as $libelle => $valeur)
        <tr><td colspan="3"><span>{{ $libelle }} :</span> <strong>{{ $valeur }}</strong></td></tr>
    @endforeach
</table>

@php($colonnes = 5 + ($candidats ? 0 : 1) + ($comite_par_passage ? ($soutenance ? 1 : 2) : 0))
<table class="programme">
    <thead>
        <tr>
            <th class="etroit">N°</th>
            <th class="etroit">Horaire</th>
            <th class="nom">{{ $candidats ? 'Candidat' : 'Doctorant' }}</th>
            @unless ($candidats)<th class="etroit">Niveau</th>@endunless
            <th class="etroit">Équipe</th>
            <th>{{ $candidats ? 'Projet de thèse' : 'Sujet' }}</th>
            @if ($comite_par_passage)
                @unless ($soutenance)<th class="comite">Modération</th>@endunless
                <th class="comite">Jury</th>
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
                    <td class="nom"><strong>{{ $ligne['nom'] }}</strong></td>
                    @unless ($candidats)<td class="etroit">{{ $ligne['niveau'] }}</td>@endunless
                    <td class="etroit">{{ $ligne['equipe'] }}</td>
                    <td>{{ $ligne['sujet'] }}</td>
                    @if ($comite_par_passage)
                        @unless ($soutenance)<td class="comite">{{ $ligne['moderation'] }}</td>@endunless
                        <td class="comite">{{ $ligne['jury'] }}</td>
                    @endif
                </tr>
            @endif
        @endforeach
    </tbody>
</table>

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
