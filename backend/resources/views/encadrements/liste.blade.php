{{-- Directeurs de thèse et doctorants encadrés : en-tête, titre et QR code répétés sur chaque feuille --}}
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 4.15cm 1cm 1.15cm 1cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 8.6pt; color: #1b1b1b; margin: 0; }
    table { border-collapse: collapse; }
    .haut { position: fixed; top: -3.6cm; left: 0; right: 0; }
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
    .intitule { width: 100%; margin-top: 2pt; }
    .intitule td { vertical-align: middle; }
    .intitule .cote { width: 2.2cm; text-align: right; }
    .intitule .cote img { width: 1.6cm; height: 1.6cm; }
    h1 { text-align: center; font-size: 11pt; margin: 0; line-height: 1.1; }
    .precisions { text-align: center; font-size: 8.4pt; margin: 1pt 0 0; color: #333; line-height: 1.1; }
    .liste { width: 100%; table-layout: fixed; }
    .liste th { background: #14563f; color: #fff; text-align: left; font-size: 8pt; padding: 3.5pt 4pt; border: 0.6pt solid #14563f; }
    .liste td { padding: 3pt 4pt; border: 0.6pt solid #b9c2bd; vertical-align: top; line-height: 1.2; word-wrap: break-word; }
    .liste tr { page-break-inside: avoid; }
    .liste .centre { text-align: center; }
    .liste .nombre { text-align: center; }
    .liste .vide { color: #b3b3b3; }
    .liste .doctorants { font-size: 7.4pt; color: #444; line-height: 1.25; }
    .atteint { color: #b3261e; font-weight: bold; }
    .proche { color: #8a6d00; font-weight: bold; }
    .disponible { color: #14563f; }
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
            <th class="centre" style="width: 2.6%">N°</th>
            <th style="width: 15%">Directeur de thèse</th>
            <th class="centre" style="width: 4.6%">Équipe</th>
            <th class="centre" style="width: 3.2%">D1</th>
            <th class="centre" style="width: 3.2%">D2</th>
            <th class="centre" style="width: 3.2%">D3</th>
            <th class="centre" style="width: 4.6%">Dérog.</th>
            <th class="centre" style="width: 5.8%">Direction</th>
            <th class="centre" style="width: 4.6%">Co-dir.</th>
            <th class="centre" style="width: 5.4%">Co-encadr.</th>
            <th class="centre" style="width: 5.8%">Candidats</th>
            <th style="width: 8%">Nouveaux candidats</th>
            <th>Doctorants dirigés</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($lignes as $ligne)
            <tr>
                <td class="centre">{{ $loop->iteration }}</td>
                <td><strong>{{ $ligne['nom'] }}</strong></td>
                <td class="centre">{{ $ligne['equipe'] }}</td>
                @foreach (['D1', 'D2', 'D3', 'Dérogation'] as $niveau)
                    <td class="nombre{{ $ligne['niveaux'][$niveau] ? '' : ' vide' }}">{{ $ligne['niveaux'][$niveau] }}</td>
                @endforeach
                <td class="nombre"><strong>{{ str_replace('.', ',', (string) $ligne['charge']) }} / {{ $ligne['limite'] }}</strong></td>
                <td class="nombre{{ $ligne['co_direction'] ? '' : ' vide' }}">{{ $ligne['co_direction'] }}</td>
                <td class="nombre{{ $ligne['co_encadrement'] ? '' : ' vide' }}">{{ $ligne['co_encadrement'] }}</td>
                <td class="nombre{{ $ligne['candidats'] ? '' : ' vide' }}">{{ $ligne['candidats'] }}</td>
                <td class="{{ $ligne['etat'] }}">{{ $ligne['libelle_etat'] }}</td>
                <td class="doctorants">{{ collect($ligne['doctorants'])->where('role', 'directeur')->map(fn ($d) => $d['nom'].($d['niveau'] ? ' ('.$d['niveau'].')' : ''))->implode(', ') }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="signature">
    <tr>
        <td class="legende-qr">Liste arrêtée à {{ $lignes->count() }} directeur{{ $lignes->count() > 1 ? 's' : '' }} de thèse. Seuls les doctorants actifs sont comptés.<br>Le QR code en haut de chaque feuille permet de vérifier son authenticité.</td>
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
