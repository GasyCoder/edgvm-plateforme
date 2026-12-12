<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.1cm 1.7cm 1.1cm 1.7cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 10pt; color: #1f2a26; margin: 0; }
    .page { position: relative; height: 27.2cm; page-break-after: always; }
    .page.derniere { page-break-after: auto; }
    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: top; }

    .entete td { vertical-align: middle; padding-bottom: 8pt; border-bottom: 1.2pt solid #14563f; }
    .entete .cote { width: 2.6cm; }
    .entete .centre { text-align: center; line-height: 1.35; }
    .universite { font-size: 9pt; color: #4b5a54; }
    .ecole { font-size: 11pt; font-weight: bold; color: #14563f; }

    h1 { text-align: center; font-size: 25pt; color: #14563f; margin: 17pt 0 0; line-height: 1.1; }
    .sous-titre { text-align: center; font-size: 11.5pt; color: #4b5a54; margin: 3pt 0 0; }
    .provisoire { text-align: center; font-size: 10pt; font-weight: bold; color: #8a5a00; margin: 6pt 0 0; }
    .invitation { text-align: center; margin: 15pt 0 5pt; line-height: 1.45; }
    .candidat { text-align: center; font-size: 17pt; font-weight: bold; margin: 0 0 11pt; }
    .these { background: #edf5f1; color: #14563f; text-align: center; font-weight: bold; line-height: 1.38; padding: 13pt 18pt; }

    .reperes { margin-top: 12pt; }
    .reperes td { width: 33.3%; text-align: center; padding: 8pt 6pt; border: 0.7pt solid #cfdad5; }
    .libelle { font-size: 8pt; color: #66756f; }
    .reperes .valeur { font-size: 11.5pt; font-weight: bold; margin-top: 3pt; line-height: 1.25; }

    .rattachement { margin-top: 10pt; }
    .rattachement td { padding: 2.5pt 0; line-height: 1.3; }
    .rattachement .libelle { width: 3.4cm; font-size: 9pt; padding-top: 3.2pt; }

    h2 { font-size: 11.5pt; color: #14563f; margin: 13pt 0 3pt; }
    .jury td { padding: 4.6pt 0; border-bottom: 0.5pt solid #dfe6e3; line-height: 1.28; }
    .jury .role { width: 4.6cm; color: #4b5a54; padding-right: 8pt; }
    .jury .qualite { font-size: 9pt; color: #4b5a54; }

    .bas { position: absolute; left: 0; right: 0; top: 21.2cm; height: 5.2cm; }
    .bas .qr { width: 2.6cm; vertical-align: bottom; }
    .bas .qr img { width: 2.3cm; height: 2.3cm; }
    .bas .verifier { width: 6.2cm; vertical-align: bottom; font-size: 8pt; color: #4b5a54; line-height: 1.4; padding-bottom: 5pt; }
    .bas .signataire { text-align: center; line-height: 1.35; }
    .signature-image { height: 3.1cm; }
    .signature-place { height: 2.2cm; }
    .pied { position: absolute; left: 0; right: 0; top: 26.65cm; text-align: center; font-size: 7.5pt; color: #66756f; border-top: 0.5pt solid #cfdad5; padding-top: 4pt; }

    .compact h1 { font-size: 21pt; margin-top: 10pt; }
    .compact .invitation { margin: 9pt 0 3pt; }
    .compact .candidat { font-size: 15pt; margin-bottom: 7pt; }
    .compact .these { padding: 9pt 14pt; line-height: 1.3; }
    .compact .reperes { margin-top: 8pt; }
    .compact .reperes td { padding: 5.5pt 6pt; }
    .compact .rattachement { margin-top: 6pt; }
    .compact h2 { margin-top: 8pt; }
    .compact .jury td { padding: 2.6pt 0; line-height: 1.2; font-size: 9.5pt; }
    .compact .jury .qualite { font-size: 8.5pt; }
    .dense .jury td { padding: 2.4pt 0; }
    .dense .these { padding: 7pt 12pt; }
</style>
</head>
<body>
@foreach ($pages as $page)
    <div class="page{{ $loop->last ? ' derniere' : '' }} {{ $page['densite'] }}">
        <table class="entete">
            <tr>
                <td class="cote">@if ($logo_gauche)<img src="{{ $logo_gauche }}" style="height: 1.5cm" alt="">@endif</td>
                <td class="centre">
                    <div class="universite">{{ \App\Support\ReglagesApplication::texte('ecole.universite') }}</div>
                    <div class="ecole">{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}</div>
                </td>
                <td class="cote" style="text-align: right">@if ($logo_droite)<img src="{{ $logo_droite }}" style="height: 1.8cm" alt="">@endif</td>
            </tr>
        </table>

        <h1>Avis de soutenance</h1>
        <p class="sous-titre">Thèse de doctorat</p>
        @if ($page['provisoire'])<p class="provisoire">PROVISOIRE : soutenance à confirmer par l'École</p>@endif

        <p class="invitation">La Direction de l'École doctorale a le plaisir d'informer le public<br>de la soutenance de thèse de</p>
        <p class="candidat">{{ trim($page['civilite'].' '.$page['nom']) }}</p>

        <div class="these" style="font-size: {{ $page['taille_titre'] }}pt">{{ $page['titre'] }}</div>

        <table class="reperes">
            <tr>
                <td><div class="libelle">Date</div><div class="valeur">{{ $page['date'] }}</div></td>
                <td><div class="libelle">Heure</div><div class="valeur">{{ $page['heure'] }}</div></td>
                <td><div class="libelle">Lieu</div><div class="valeur">{{ $page['lieu'] }}</div></td>
            </tr>
        </table>

        <table class="rattachement">
            @if ($page['equipe'])<tr><td class="libelle">Équipe d'accueil</td><td>{{ $page['equipe'] }}</td></tr>@endif
            @if ($page['specialite'])<tr><td class="libelle">Spécialité</td><td>{{ $page['specialite'] }}</td></tr>@endif
        </table>

        <h2>Composition du jury</h2>
        <table class="jury">
            @foreach ($page['jury'] as $membre)
                <tr>
                    <td class="role">{{ $membre['role'] }}</td>
                    <td><strong>{{ $membre['nom'] }}</strong>@if ($membre['qualite']){!! str_contains($page['densite'], 'dense') ? ', ' : '<br>' !!}<span class="qualite">{{ $membre['qualite'] }}</span>@endif</td>
                </tr>
            @endforeach
        </table>

        <div class="bas">
        <table>
            <tr>
                <td class="qr"><img src="{{ $page['qr'] }}" alt="QR code"></td>
                <td class="verifier"><strong>Vérifier cet avis</strong><br>Scannez le code pour confirmer<br>la date, l'heure et le lieu.</td>
                <td class="signataire">
                    Fait à {{ $ville }}, le {{ $fait_le }}<br>
                    {{ $fonction }}<br>
                    @if ($page['signature'])
                        <img class="signature-image" src="{{ $page['signature'] }}" alt="">
                        @if ($afficher_nom)<br><strong>{{ $directeur }}</strong><br>{{ $grade }}@endif
                    @else
                        <div class="signature-place"></div>
                        <strong>{{ $directeur }}</strong><br>{{ $grade }}
                    @endif
                </td>
            </tr>
        </table>
        </div>

        <div class="pied">{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}, {{ \App\Support\ReglagesApplication::texte('ecole.universite') }}. {{ \App\Support\ReglagesApplication::texte('ecole.arrete') }}</div>
    </div>
@endforeach
</body>
</html>
