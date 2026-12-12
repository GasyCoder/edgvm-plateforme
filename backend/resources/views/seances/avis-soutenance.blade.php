{{-- Avis de soutenance, à l'identique du modèle officiel de l'École (Times, titre de la thèse en bleu dans un cadre), avec un QR code en plus --}}
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.2cm 1.6cm 0.7cm 1.9cm; }
    body { font-family: 'Times-Roman', 'Times New Roman', serif; font-size: 12.5pt; color: #111; margin: 0; }
    .page { page-break-after: always; }
    .page.derniere { page-break-after: auto; }
    table { border-collapse: collapse; }
    td { vertical-align: top; }
    p { margin: 0; }

    .entete { width: 100%; }
    .entete .cote { width: 3.7cm; text-align: center; }
    .entete .cote img { height: 2.7cm; }
    .entete .legende { font-family: 'Helvetica', sans-serif; font-size: 7pt; font-weight: bold; }
    .entete .centre { text-align: center; font-weight: bold; line-height: 1.2; padding: 0.35cm 0 0; font-size: 13pt; }
    .entete .ecole { margin-top: 13pt; }

    h1 { text-align: center; font-size: 13.5pt; font-weight: bold; text-decoration: underline; margin: 22pt 0 14pt; }
    .provisoire { text-align: center; font-weight: bold; color: #b3261e; margin: -6pt 0 10pt; }
    .annonce { line-height: 1.22; }
    .these { border: 0.9pt solid #333; color: #4472c4; font-weight: bold; text-align: center; font-size: 15pt; line-height: 1.62; padding: 2pt 22pt 10pt; margin: 14pt 0 16pt; }

    .rattachement { margin-left: 2.6cm; line-height: 1.2; }
    .rattachement td { padding-bottom: 10pt; }
    .rattachement .libelle { font-weight: bold; white-space: nowrap; padding-right: 4pt; }
    .rattachement .valeur { max-width: 10.6cm; }

    .devant { margin: 6pt 0 12pt; }
    .jury { width: 100%; line-height: 1.16; }
    .jury td { padding-bottom: 2pt; }
    .jury .role { width: 4.1cm; font-weight: bold; white-space: nowrap; }
    .jury .deux-points { width: 0.3cm; font-weight: bold; }
    .jury .qualite { font-style: italic; }

    .bas { width: 100%; margin-top: 8pt; page-break-inside: avoid; }
    .bas .verifier { width: 5.4cm; vertical-align: bottom; font-family: 'Helvetica', sans-serif; font-size: 7.5pt; color: #444; line-height: 1.3; padding-bottom: 0.5cm; }
    .bas .verifier img { width: 2.2cm; height: 2.2cm; }
    .bas .signataire { text-align: center; font-family: 'Helvetica', sans-serif; font-size: 11.5pt; line-height: 1.3; }
    .signature-image { height: 6.2cm; }
    .signature-place { height: 3.4cm; }

    .moyen .entete .cote img { height: 2.5cm; }
    .moyen .entete .centre { padding-top: 0.2cm; }
    .moyen .entete .ecole { margin-top: 9pt; }
    .moyen h1 { margin: 13pt 0 10pt; }
    .moyen .these { font-size: 14pt; line-height: 1.5; padding-bottom: 8pt; margin: 10pt 0 12pt; }
    .moyen .rattachement td { padding-bottom: 7pt; }
    .moyen .devant { margin: 3pt 0 8pt; }
    .moyen .jury { line-height: 1.12; }
    .moyen .bas { margin-top: 2pt; }
    .moyen .signature-image { height: 6cm; }

    /* Titre long ou jury nombreux : tout se resserre par étapes, la signature et le cachet restent grands */
    .serre { font-size: 12pt; }
    .serre .entete .cote img { height: 2.4cm; }
    .serre .entete .centre { padding-top: 0.2cm; font-size: 12.5pt; }
    .serre .entete .ecole { margin-top: 8pt; }
    .serre h1 { margin: 12pt 0 9pt; }
    .serre .these { font-size: 13.5pt; line-height: 1.4; padding-bottom: 7pt; margin: 9pt 0 10pt; }
    .serre .rattachement td { padding-bottom: 5pt; }
    .serre .devant { margin: 2pt 0 6pt; }
    .serre .jury { line-height: 1.08; }
    .serre .bas { margin-top: 3pt; }
    .serre .signature-image { height: 5.9cm; }
    .serre .signature-place { height: 2.8cm; }

    .dense { font-size: 11.5pt; }
    .dense .entete .cote img { height: 2.1cm; }
    .dense .entete .ecole { margin-top: 4pt; }
    .dense h1 { margin: 8pt 0 6pt; }
    .dense .these { font-size: 12pt; line-height: 1.28; padding: 2pt 14pt 5pt; margin: 6pt 0 7pt; }
    .dense .rattachement td { padding-bottom: 3pt; }
    .dense .devant { margin: 1pt 0 4pt; }
    .dense .jury { line-height: 1.04; }
    .dense .jury td { padding-bottom: 1pt; }
    .dense .signature-image { height: 5.6cm; }

    .mini .these { font-size: 11pt; line-height: 1.2; }
    .mini .signature-image { height: 5.3cm; }
    .mini .signature-place { height: 2.2cm; }
</style>
</head>
<body>
@foreach ($pages as $page)
    <div class="page{{ $loop->last ? ' derniere' : '' }} {{ $page['presentation'] }}">
        <table class="entete">
            <tr>
                <td class="cote">@if ($logo_gauche)<img src="{{ $logo_gauche }}" alt="">@endif @if ($legende_logo)<div class="legende">{{ \App\Support\ReglagesApplication::texte('ecole.universite') }}</div>@endif</td>
                <td class="centre">
                    {{ mb_strtoupper(\App\Support\ReglagesApplication::texte('ecole.universite')) }}
                    <div class="ecole">{{ mb_strtoupper(\App\Support\ReglagesApplication::texte('ecole.nom')) }}</div>
                </td>
                <td class="cote">@if ($logo_droite)<img src="{{ $logo_droite }}" alt="">@endif</td>
            </tr>
        </table>

        <h1>AVIS DE SOUTENANCE D'UNE THÈSE DE DOCTORAT</h1>
        @if ($page['provisoire'])<p class="provisoire">PROVISOIRE : soutenance à confirmer par l'École</p>@endif

        <p class="annonce">{{ $fonction }} de l'{{ \App\Support\ReglagesApplication::texte('ecole.nom') }} a le plaisir d'informer le public qu'une soutenance de thèse de Doctorat{{ $domaine ? " en « {$domaine} »" : '' }} <strong>aura lieu le {{ $page['date'] }} à {{ $page['heure'] }} {{ $page['lieu'] }}</strong>. La thèse sera présentée par <strong>{{ trim($page['civilite'].' '.$page['nom']) }},</strong> sous le thème :</p>

        <div class="these">{{ $page['titre'] }}</div>

        @foreach (array_filter(['Équipe d\'accueil' => $page['equipe'], 'Spécialité' => $page['specialite']]) as $libelle => $valeur)
            <table class="rattachement"><tr><td class="libelle">{{ $libelle }} :</td><td class="valeur"><div style="width: {{ mb_strlen($valeur) > 55 ? '10.6cm' : 'auto' }}">{{ $valeur }}</div></td></tr></table>
        @endforeach

        <p class="devant">Devant le jury composé de :</p>
        <table class="jury">
            @foreach ($page['jury'] as $membre)
                <tr>
                    <td class="role">{{ $membre['role'] }}</td>
                    <td class="deux-points">:</td>
                    <td><strong>{{ $membre['nom'] }}</strong>@if ($membre['qualite']){!! $page['presentation'] === 'dense mini' ? ', ' : '<br>' !!}<span class="qualite">{{ $membre['qualite'] }}</span>@endif</td>
                </tr>
            @endforeach
        </table>

        <table class="bas">
            <tr>
                <td class="verifier"><img src="{{ $page['qr'] }}" alt="QR code"><br>Scannez ce code pour vérifier<br>la date, l'heure et le lieu.</td>
                <td class="signataire">
                    Fait à {{ $ville }}, le {{ $fait_le }}<br>
                    <strong>{{ $fonction }},</strong><br>
                    @if ($page['signature'])
                        <img class="signature-image" src="{{ $page['signature'] }}" alt="">
                        @if ($afficher_nom)<br><strong>{{ $directeur }}</strong><br><em>{{ $grade }}</em>@endif
                    @else
                        <div class="signature-place"></div>
                        <strong>{{ $directeur }}</strong><br><em>{{ $grade }}</em>
                    @endif
                </td>
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
