{{-- Liste des candidats (Évaluations > Candidats), sur le modèle de l'École : Times, filets noirs, deux colonnes, A4 portrait.
     En-tête, titre et QR code répétés sur chaque feuille. Présentations : App\Support\ListeCandidats::PRESENTATIONS. --}}
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 4.95cm 2cm 1.1cm 2cm; }
    body { font-family: 'Times-Roman', 'Times New Roman', serif; color: #000; margin: 0; }
    table { border-collapse: collapse; }
    .haut { position: fixed; top: -4.4cm; left: -0.7cm; right: -0.7cm; }
    .entete { width: 100%; }
    .entete td { vertical-align: middle; }
    .entete .gauche, .entete .droite { width: 18%; text-align: center; }
    .entete .centre { text-align: center; line-height: 1.12; }
    .entete .gauche img { height: 1.3cm !important; }
    .entete .droite img { height: 1.8cm !important; }
    .legende { font-size: 7pt; font-weight: bold; margin-top: 1pt; }
    .pays, .universite { font-weight: bold; font-size: 11pt; }
    .devise { font-style: italic; font-size: 8.5pt; margin-bottom: 2pt; }
    .etoiles { display: none; }
    .ecole { font-weight: bold; font-size: 10pt; }
    .intitule { width: 100%; margin-top: 6pt; }
    .intitule td { vertical-align: middle; }
    .intitule .cote { width: 2cm; text-align: right; }
    .intitule .cote img { width: 1.7cm; height: 1.7cm; }
    h1 { text-align: center; font-size: 12.5pt; margin: 0; line-height: 1.2; }
    .liste { width: 100%; table-layout: fixed; }
    .liste th, .liste td { border: 0.7pt solid #000; text-align: left; word-wrap: break-word; line-height: 1; }
    .liste th { font-weight: bold; }
    .liste .numero { text-align: center; }
    .liste tr { page-break-inside: avoid; }
    .fin { page-break-inside: avoid; }
    .arrete { margin: 7pt 0 5pt; font-size: 11.5pt; }
    .signature { width: 100%; font-size: 11.5pt; }
    .signature td { vertical-align: top; }
    .signature .vide { width: 45%; }
    .signature .fait-a { width: 1%; white-space: nowrap; }
    /* Signature et cachet à leur taille sur les actes, sous « Le Directeur, » */
    .signature .image { height: 4.6cm; margin-top: -3pt; margin-left: -2.6cm; display: block; }
    .signature .place { height: 3cm; }
    .pied { position: fixed; bottom: -0.75cm; left: -0.7cm; right: -0.7cm; border-top: 0.5pt solid #777; padding-top: 2pt; font-size: 7.5pt; color: #444; }

    .aere .liste th, .aere .liste td { font-size: 12pt; padding: 4.5pt 7pt; }
    .moyen .liste th, .moyen .liste td { font-size: 11.5pt; padding: 2.8pt 7pt; }
    .serre .liste th, .serre .liste td { font-size: 11pt; padding: 2pt 7pt 1.6pt; }
    .dense .liste th, .dense .liste td { font-size: 10.2pt; padding: 0.7pt 7pt 0.5pt; }
    .dense .arrete { margin: 4pt 0 3pt; }
    .dense .arrete, .dense .signature { font-size: 11pt; }
</style>
</head>
<body class="{{ $presentation }}">
<div class="pied">{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}, {{ \App\Support\ReglagesApplication::texte('ecole.universite') }}. {{ \App\Support\ReglagesApplication::texte('ecole.arrete') }}</div>

<div class="haut">
    @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])
    <table class="intitule">
        <tr>
            <td class="cote"></td>
            <td><h1>{!! implode('<br>', array_map(e(...), $titre)) !!}</h1></td>
            <td class="cote"><img src="{{ $qr }}" alt="QR code"></td>
        </tr>
    </table>
</div>

<table class="liste">
    <thead>
        <tr><th class="numero" style="width: 10%">N°</th><th style="width: 90%">Nom et prénom(s)</th></tr>
    </thead>
    <tbody>
        @foreach ($lignes as $ligne)
            <tr><td class="numero">{{ $ligne['numero'] }}</td><td><strong>{{ $ligne['nom'] }}</strong></td></tr>
        @endforeach
    </tbody>
</table>

<div class="fin">
    <p class="arrete">{{ $arrete }}</p>
    <table class="signature">
        <tr>
            <td class="vide"></td>
            <td class="fait-a">Fait à&nbsp;</td>
            <td>
                <div>{{ $ville }}, le {{ $fait_le }}</div>
                <div>{{ $fonction }}</div>
                @if ($signature)
                    <div><img class="image" src="{{ $signature }}" alt=""></div>
                @else
                    <div class="place"></div>
                @endif
                @if ($afficher_nom || ! $signature)
                    <strong>{{ $nom }}</strong><br>{{ $grade }}
                @endif
            </td>
        </tr>
    </table>
</div>
</body>
</html>
