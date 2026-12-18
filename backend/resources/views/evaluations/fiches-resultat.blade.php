<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.2cm 2.2cm 3.2cm 2.2cm; }
    body { font-family: 'Times-Roman', 'Times New Roman', serif; font-size: 12.5pt; color: #111; margin: 0; }
    /* Le pied est posé dans la marge du bas : un texte trop long passe à la page suivante au lieu de le recouvrir */
    .page { position: relative; height: 25.1cm; page-break-after: always; }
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
    h1 { text-align: center; font-size: 15pt; text-decoration: underline; margin: 46pt 30pt 8pt; line-height: 1.3; }
    p { margin: 0 0 9pt; line-height: 1.35; }
    ul { margin: -3pt 0 9pt; padding-left: 1.27cm; }
    li { margin: 0; line-height: 1.35; }
    .mention { text-align: center; margin-bottom: 12pt; }
    .serree .mention { margin-bottom: 8pt; }
    .signature { width: 100%; margin-top: 22pt; page-break-inside: avoid; }
    .signature td { vertical-align: top; padding: 0 0 6pt; line-height: 1.35; }
    .signature .vide { width: 42%; }
    .signature .fait-a { width: 1%; white-space: nowrap; }
    .place { height: 3.2cm; }
    .serree h1 { font-size: 14pt; margin: 40pt 30pt 5pt; }
    .serree p { font-size: 11.5pt; margin-bottom: 5.5pt; line-height: 1.25; }
    .serree ul { margin: -1.5pt 0 5.5pt; }
    .serree li { font-size: 11.5pt; line-height: 1.25; }
    .serree .signature { margin-top: 16pt; }
    .serree .place { height: 2.2cm; }
    .tres-serree h1 { margin-top: 14pt; }
    .tres-serree p { font-size: 11pt; margin-bottom: 3.5pt; line-height: 1.17; }
    .tres-serree ul { margin: -1pt 0 4pt; }
    .tres-serree li { font-size: 11pt; line-height: 1.2; }
    .tres-serree .mention { margin-bottom: 6pt; }
    .tres-serree .signature { margin-top: 5pt; }
    .pied { position: absolute; bottom: -0.75cm; left: 0; width: 100%; border-top: 0.6pt solid #999; font-family: 'Helvetica', sans-serif; font-size: 7.5pt; line-height: 1.35; color: #444; }
    .pied td { vertical-align: middle; padding-top: 5pt; }
    .pied img { width: 1.9cm; height: 1.9cm; }
</style>
</head>
<body>
@foreach ($fiches as $fiche)
    <div class="page{{ $loop->last ? ' derniere' : '' }}{{ $fiche['serree'] ? ' serree' : '' }}{{ $fiche['tres_serree'] ? ' tres-serree' : '' }}">
        @include('pdf.entete')

        <h1>{{ $fiche['titre'] }}</h1>
        <p class="mention">{{ $mention }}</p>

        {{-- Encadrants et examinateurs en listes à puces, comme le modèle de l'École --}}
        @foreach ($fiche['lignes'] as $rang => $ligne)
            @if ($ligne['puce'] && ! ($fiche['lignes'][$rang - 1]['puce'] ?? false))<ul>@endif
            <{{ $ligne['puce'] ? 'li' : 'p' }}>@if ($ligne['section'])<strong>{{ $ligne['libelle'] }}</strong>@else{{ $ligne['libelle'] }}@endif{{ $ligne['valeur'] !== null ? $ligne['separateur'] : '' }}@if ($ligne['valeur'] !== null)@if ($ligne['gras'])<strong>{!! nl2br(e($ligne['valeur']), false) !!}</strong>@else{!! nl2br(e($ligne['valeur']), false) !!}@endif{{ $ligne['suite'] }}@endif</{{ $ligne['puce'] ? 'li' : 'p' }}>
            @if ($ligne['puce'] && ! ($fiche['lignes'][$rang + 1]['puce'] ?? false))</ul>@endif
        @endforeach

        {{-- « Le Directeur, » commence sous « Mahajanga » (demandé par l'utilisateur) --}}
        <table class="signature">
            <tr><td class="vide"></td><td class="fait-a">Fait à&nbsp;</td><td>{{ $lieu_date }}</td></tr>
            <tr><td class="vide"></td><td></td><td><strong>{{ $fonction }}</strong></td></tr>
        </table>
        <div class="place"></div>

        <table class="pied">
            <tr>
                <td style="width: 2.2cm"><img src="{{ $fiche['qr'] }}" alt="QR code"></td>
                <td>@include('pdf.pied-ecole')<br>Fiche vérifiable en scannant le code.</td>
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
