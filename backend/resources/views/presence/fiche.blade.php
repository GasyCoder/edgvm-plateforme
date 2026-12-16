@php
    /* Largeurs en %, le nom prend le reste (écrit aussi : sinon dompdf partage mal la place avec les deux signatures) */
    $largeurs = $demi_journees
        ? ($portrait ? ['numero' => 6, 'telephone' => 15, 'email' => $colonne ? 16 : 20, 'colonne' => 14, 'signature' => 13] : ['numero' => 4, 'telephone' => 13, 'email' => $colonne ? 18 : 22, 'colonne' => 14, 'signature' => 12])
        : ($portrait ? ['numero' => 6, 'telephone' => 16, 'email' => $colonne ? 20 : 25, 'colonne' => 16, 'signature' => 17] : ['numero' => 4, 'telephone' => 14, 'email' => $colonne ? 20 : 25, 'colonne' => 15, 'signature' => 18]);
    $largeurs['nom'] = 100 - $largeurs['numero'] - $largeurs['telephone'] - $largeurs['email'] - ($colonne ? $largeurs['colonne'] : 0) - ($demi_journees ? 2 : 1) * $largeurs['signature'];
    $hauteur = $demi_journees ? ' rowspan="2"' : '';
@endphp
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
    .entete .gauche, .entete .droite { width: {{ $portrait ? 24 : 18 }}%; text-align: center; }
    .entete .centre { text-align: center; line-height: 1.15; }
    .entete .gauche img { height: 1.1cm !important; }
    .entete .droite img { height: 1.5cm !important; }
    .legende { font-size: 6.5pt; font-weight: bold; margin-top: 1pt; }
    .pays, .universite { font-weight: bold; font-size: 9.5pt; }
    .devise { font-style: italic; font-size: 7pt; margin-bottom: 2pt; }
    .etoiles { display: none; }
    .ecole { font-weight: bold; font-size: 8.4pt; margin-top: 1pt; }
    .intitule { width: 100%; margin: 4pt 0 5pt; }
    .intitule td { vertical-align: middle; height: 1.9cm; }
    .intitule .cote { width: 2.1cm; text-align: right; }
    .intitule .cote img { width: 1.8cm; height: 1.8cm; }
    h1 { text-align: center; font-size: {{ $portrait ? 12 : 14 }}pt; margin: 0{{ $portrait ? '' : ' 1.5cm' }}; line-height: 1.2; }
    sup { font-size: 65%; vertical-align: super; line-height: 0; }
    .uni { white-space: nowrap; }
    .precisions { text-align: center; font-size: 10pt; margin: 3pt 0 0; color: #333; }
    .presence { width: 100%; table-layout: fixed; }
    .presence th { background: #14563f; color: #fff; text-align: left; font-size: 9.5pt; padding: 0 6pt; height: 0.7cm; border: 0.7pt solid #14563f; vertical-align: middle; }
    .presence td { height: {{ $portrait ? ($demi_journees ? 0.86 : 0.9) : 0.88 }}cm; padding: 0 6pt; border: 0.7pt solid #8d9992; vertical-align: middle; }
    .presence .deux th { height: 0.45cm; }
    .presence th.signe { text-align: center; padding: 0; border-left: 0.9pt solid #fff; }
    .presence th.demi { border-top: 0.9pt solid #fff; }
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
            <td><h1>{{ $titre }}</h1>@if ((string) $precisions !== '')<p class="precisions">{{ $precisions }}</p>@endif</td>
            <td class="cote"><img src="{{ $qr }}" alt="QR code"></td>
        </tr>
    </table>
    <table class="presence">
        <thead>
            <tr{!! $demi_journees ? ' class="deux"' : '' !!}>
                <th{!! $hauteur !!} class="centre" style="width: {{ $largeurs['numero'] }}%">N°</th>
                <th{!! $hauteur !!} style="width: {{ $largeurs['nom'] }}%">Nom et prénom(s)</th>
                <th{!! $hauteur !!} style="width: {{ $largeurs['telephone'] }}%">Téléphone</th>
                <th{!! $hauteur !!} style="width: {{ $largeurs['email'] }}%">E-mail</th>
                @if ($colonne)<th{!! $hauteur !!} style="width: {{ $largeurs['colonne'] }}%">{{ $colonne }}</th>@endif
                @if ($demi_journees)
                    <th colspan="2" class="signe">Émargement</th>
                @else
                    <th style="width: {{ $largeurs['signature'] }}%">Émargement</th>
                @endif
            </tr>
            @if ($demi_journees)
                <tr class="deux">
                    <th class="signe demi" style="width: {{ $largeurs['signature'] }}%">Matin</th>
                    <th class="signe demi" style="width: {{ $largeurs['signature'] }}%">Après-midi</th>
                </tr>
            @endif
        </thead>
        <tbody>
            @foreach ($numeros as $numero)
                <tr><td class="centre">{{ $numero }}</td><td></td><td></td><td></td>@if ($colonne)<td></td>@endif<td></td>@if ($demi_journees)<td></td>@endif</tr>
            @endforeach
        </tbody>
    </table>
</div>
@endforeach
</body>
</html>
