<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.2cm 2.2cm 1.3cm 2.2cm; }
    body { font-family: 'Times-Roman', 'Times New Roman', serif; font-size: 12.5pt; color: #111; margin: 0; }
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
    h1 { text-align: center; font-size: 17pt; text-decoration: underline; margin: 22pt 20pt 8pt; line-height: 1.3; }
    p { margin: 0 0 9pt; line-height: 1.35; }
    .mention { text-align: center; margin-bottom: 12pt; }
    .serree .mention { margin-bottom: 8pt; }
    sub { font-size: 8.5pt; }
    .signature { width: 60%; margin: 22pt 0 0 40%; text-align: center; page-break-inside: avoid; }
    .signature p { margin-bottom: 6pt; }
    .place { height: 3.2cm; }
    .serree h1 { font-size: 15.5pt; margin: 12pt 10pt 5pt; }
    .serree p { font-size: 11.5pt; margin-bottom: 5.5pt; line-height: 1.25; }
    .serree .signature { margin-top: 10pt; }
    .serree .place { height: 2.6cm; }
</style>
</head>
<body>
@foreach ($fiches as $fiche)
    <div class="page{{ $loop->last ? ' derniere' : '' }}{{ $fiche['serree'] ? ' serree' : '' }}">
        @include('pdf.entete')

        <h1>{{ $fiche['titre'] }}</h1>
        <p class="mention">{{ $mention }}</p>

        @foreach ($fiche['lignes'] as $ligne)
            <p>
                @if ($ligne['section'])
                    <strong>{{ $ligne['libelle'] }}</strong>
                @else
                    {{ $ligne['libelle'] }}
                @endif
                @if ($ligne['valeur'] !== null && $ligne['gras'])
                    <strong>{!! nl2br(e($ligne['valeur']), false) !!}@if ($ligne['indice'] !== null)<sub>{{ $ligne['indice'] }}</sub>@endif</strong>
                @elseif ($ligne['valeur'] !== null)
                    {!! nl2br(e($ligne['valeur']), false) !!}
                @endif
            </p>
        @endforeach

        <div class="signature">
            <p>{{ $fait }}</p>
            <p><strong>{{ $fonction }}</strong></p>
            <div class="place"></div>
        </div>
    </div>
@endforeach
</body>
</html>
