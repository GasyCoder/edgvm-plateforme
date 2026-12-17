{{-- Fiche de présence vierge : une feuille par lot de lignes, avec l'en-tête, le titre et le QR code sur chacune --}}
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0.7cm 1cm 1.1cm 1cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 9.5pt; color: #1b1b1b; margin: 0; }
    table { border-collapse: collapse; }
    .feuille { page-break-after: always; }
    .feuille.derniere { page-break-after: auto; }
    .entete { width: 100%; border-bottom: 1.2pt solid #1b1b1b; }
    .entete td { vertical-align: middle; padding-bottom: 3pt; }
    .entete .gauche, .entete .droite { width: {{ $portrait ? 20 : 18 }}%; text-align: center; }
    .entete .centre { text-align: center; line-height: 1.15; }
    .entete .gauche img { height: 1.1cm !important; }
    .entete .droite img { height: 1.5cm !important; }
    .legende { font-size: 6.5pt; font-weight: bold; margin-top: 1pt; }
    .pays, .universite { font-weight: bold; font-size: 9.5pt; }
    .devise { font-style: italic; font-size: 7pt; margin-bottom: 2pt; }
    .etoiles { display: none; }
    .ecole { font-weight: bold; font-size: {{ $portrait ? 7.6 : 8.4 }}pt; margin-top: 1pt; }
    .intitule { width: 100%; margin: 4pt 0 5pt; }
    .intitule td { vertical-align: middle; height: 1.9cm; }
    .intitule .cote { width: 2.1cm; text-align: right; }
    .intitule .cote img { width: 1.8cm; height: 1.8cm; }
    h1 { text-align: center; font-size: {{ $portrait ? 12 : 14 }}pt; margin: 0{{ $portrait ? '' : ' 1.5cm' }}; line-height: 1.2; }
    sup { font-size: 65%; vertical-align: super; line-height: 0; }
    .uni { white-space: nowrap; }
    .precisions { text-align: center; font-size: 10.5pt; margin: 4pt 0 0; line-height: 1.15; }
    .precisions.a-remplir { margin-top: 8pt; }
    .moment { text-align: center; font-size: 13pt; font-weight: bold; color: #14563f; line-height: 1.1; margin: 3pt 0 0; }
    .presence { width: 100%; table-layout: fixed; }
    .presence th { background: #14563f; color: #fff; text-align: left; font-size: 9.5pt; padding: 0 6pt; height: 0.7cm; border: 0.7pt solid #14563f; vertical-align: middle; }
    .presence td { height: {{ $portrait ? ($moment ? 0.85 : 0.88) : 0.85 }}cm; padding: 0 6pt; border: 0.7pt solid #8d9992; vertical-align: middle; }
    .presence .centre { text-align: center; padding: 0; }
    .pied { position: fixed; bottom: -0.65cm; left: 0; right: 0; border-top: 0.5pt solid #999; padding-top: 3pt; font-size: 7pt; color: #555; }
</style>
</head>
<body>
<div class="pied">{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}, {{ \App\Support\ReglagesApplication::texte('ecole.universite') }}</div>

@foreach ($feuilles as $numeros)
<div class="feuille{{ $loop->last ? ' derniere' : '' }}">
    @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])
    <table class="intitule">
        <tr>
            <td class="cote"></td>
            <td>
                <h1>{{ $titre }}</h1>
                @if ($moment)<p class="moment">{{ $moment }}</p>@endif
                <p class="precisions{{ $date ? '' : ' a-remplir' }}"><span class="uni"><strong>Date :</strong> {{ $date ?? '........... / ........... / ..................' }}</span>@if ($lieu)&nbsp;&nbsp;&nbsp;&nbsp; <strong>Lieu :</strong> {{ $lieu }}@endif</p>
            </td>
            <td class="cote"><img src="{{ $qr }}" alt="QR code"></td>
        </tr>
    </table>
    <table class="presence">
        <thead>
            <tr>
                <th class="centre" style="width: {{ $portrait ? 6 : 4 }}%">N°</th>
                <th>Nom et prénom(s)</th>
                <th style="width: {{ $portrait ? 16 : 14 }}%">Téléphone</th>
                <th style="width: {{ $colonne ? 20 : 25 }}%">E-mail</th>
                @if ($colonne)<th style="width: {{ $portrait ? 16 : 15 }}%">{{ $colonne }}</th>@endif
                <th style="width: {{ $portrait ? 17 : 18 }}%">Émargement</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($numeros as $numero)
                <tr><td class="centre">{{ $numero }}</td><td></td><td></td><td></td>@if ($colonne)<td></td>@endif<td></td></tr>
            @endforeach
        </tbody>
    </table>
</div>
@endforeach
</body>
</html>
