<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.2cm 1.9cm 1.3cm 1.9cm; }
    body { font-family: 'Times-Roman', 'Times New Roman', serif; font-size: 12.5pt; color: #111; margin: 0; }
    .page { position: relative; height: 26.3cm; page-break-after: always; }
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
    h1.titre { text-align: center; font-size: 16.5pt; font-weight: bold; text-decoration: underline; text-transform: uppercase; margin: 34pt 0 28pt; line-height: 1.3; }
    .corps { line-height: 1.65; text-align: left; }
    .corps p { margin: 0 0 10pt; }
    .corps h2, .corps h3, .corps h4 { margin: 12pt 0 8pt; font-size: 13pt; }
    .corps ul, .corps ol { margin: 0 0 10pt 18pt; padding: 0; }
    /* Fiche : lignes « Libellé : valeur » en tableau (MiseEnFormeFiche) */
    .corps table.champs { width: 100%; margin: 2pt 0 8pt; line-height: 1.35; }
    .corps table.champs th { width: 33%; text-align: left; vertical-align: top; font-family: 'Helvetica', sans-serif; font-weight: normal; font-size: 9.5pt; color: #555; padding: 6pt 10pt 5pt 0; border-bottom: 0.5pt solid #d6d6d6; }
    .corps table.champs td { vertical-align: top; padding: 5pt 0; border-bottom: 0.5pt solid #d6d6d6; }
    .corps table.champs tr.section th { width: auto; font-weight: bold; font-size: 9.5pt; color: #111; text-transform: uppercase; letter-spacing: 0.6pt; padding: 12pt 0 4pt; border-bottom: 0.9pt solid #111; }
    .compact .corps table.champs { line-height: 1.22; margin-bottom: 4pt; }
    .compact .corps table.champs th { padding-top: 3.5pt; padding-bottom: 2.5pt; }
    .compact .corps table.champs td { padding-top: 2.5pt; padding-bottom: 2.5pt; }
    .compact .corps table.champs tr.section th { padding-top: 7pt; padding-bottom: 3pt; }
    .bloc-signature { width: 100%; margin-top: 26pt; }
    .bloc-signature td { vertical-align: top; }
    .bloc-signature .vide { width: 42%; }
    .bloc-signature .fait-a { width: 1%; white-space: nowrap; }
    .bloc-signature .contenu { text-align: left; }
    /* Le cachet est posé sous « Le Directeur, », le haut du cercle juste sous le mot « Le », comme sur les lettres
       signées de l'École (demandé par l'utilisateur) : le centre du cercle est 0,6 cm avant le « L », cercle de 4 cm. */
    .bloc-signature .cachet { text-align: left; }
    .bloc-signature .cachet .image-signature { display: block; margin-left: -2.6cm; }
    .fait { margin-bottom: 6pt; }
    /* Signature et cachet à leur taille réelle sur le papier (cachet de 4 cm environ, demandé par l'utilisateur), quelle que soit la mise en page */
    .image-signature { height: 4.6cm; margin-top: -9pt; margin-bottom: 2pt; }
    .espace-signature { height: 5.8cm; }
    .fonction-signataire { font-weight: bold; }
    .nom-signataire { font-weight: bold; }
    .titre-signataire { font-style: italic; font-size: 11pt; }
    .pied { position: absolute; bottom: 0.7cm; left: 0; width: 100%; border-top: 0.6pt solid #999; padding-top: 5pt; font-family: 'Helvetica', sans-serif; font-size: 7.5pt; color: #444; }
    .pied td { vertical-align: middle; }
    .pied .qr img { width: 1.9cm; height: 1.9cm; }
    .compact h1.titre { margin: 18pt 0 14pt; }
    .compact .corps { line-height: 1.38; font-size: 12pt; }
    .compact .corps p { margin: 0 0 5.5pt; }
    .compact .bloc-signature { margin-top: 12pt; }
    .compact .espace-signature { height: 5.4cm; }
    /* Fiche : titre coupé comme sur le modèle de l'École ; chargée, elle se resserre pour garder la signature sur la page */
    .fiche h1.titre { padding: 0 2.25cm; }
    .dense h1.titre { margin: 12pt 0 8pt; font-size: 15.5pt; }
    .dense .corps { font-size: 11pt; }
    .dense .corps p { margin-bottom: 7pt; }
    .dense .corps table.champs { line-height: 1.15; }
    .dense .corps table.champs th { font-size: 8.8pt; padding-top: 2.8pt; padding-bottom: 1.8pt; }
    .dense .corps table.champs td { padding-top: 2pt; padding-bottom: 2pt; }
    .dense .bloc-signature { margin-top: 6pt; }
    .dense .fait { margin-bottom: 3pt; }
    .tres-dense h1.titre { margin: 8pt 0 5pt; font-size: 14.5pt; padding: 0 2.8cm; }
    .tres-dense .corps { font-size: 10pt; }
    .tres-dense .corps p { margin-bottom: 5pt; }
    .tres-dense .corps table.champs { line-height: 1.1; }
    .tres-dense .corps table.champs th { font-size: 8.3pt; padding-top: 1.8pt; padding-bottom: 1.2pt; }
    .tres-dense .corps table.champs td { padding-top: 1.2pt; padding-bottom: 1.2pt; }
    .tres-dense .bloc-signature { margin-top: 5pt; }
    .tres-dense .fait { margin-bottom: 2pt; }
    .tres-dense .espace-signature { height: 5cm; }
    /* Fiche au modèle de l'École (demandé par l'utilisateur) : paragraphes, encadrants et examinateurs en puces, comme la fiche exportée.
       Placé après les règles « compact » et « dense » : ces réglages l'emportent pour ce modèle. */
    .modele-ecole h1.titre { margin: 30pt 0 6pt; font-size: 15pt; line-height: 1.3; }
    .modele-ecole .corps { line-height: 1.35; font-size: 12.5pt; }
    .modele-ecole .corps p { margin: 0 0 8pt; }
    .modele-ecole .corps ul { margin: -2pt 0 8pt; padding-left: 1.27cm; }
    .modele-ecole .corps li { margin: 0; }
    .modele-ecole .corps li p { margin: 0; }
    .modele-ecole .bloc-signature { margin-top: 12pt; }
    .modele-ecole.dense h1.titre { margin: 18pt 0 5pt; font-size: 14pt; }
    .modele-ecole.dense .corps { font-size: 11.5pt; line-height: 1.25; }
    .modele-ecole.dense .corps p { margin-bottom: 5pt; }
    .modele-ecole.dense .corps ul { margin: -1pt 0 5pt; }
    .modele-ecole.dense .bloc-signature { margin-top: 6pt; }
    .modele-ecole.tres-dense h1.titre { margin: 8pt 0 4pt; font-size: 13.5pt; }
    .modele-ecole.tres-dense .corps { font-size: 10.5pt; line-height: 1.2; }
    .modele-ecole.tres-dense .corps p { margin-bottom: 3.5pt; }
    .modele-ecole.tres-dense .corps ul { margin: 0 0 3.5pt; }
    /* Lettre de l'École (lettre d'admission) : pas de titre, destinataire centré, texte justifié et resserré pour tenir sur une page
       avec la signature et le cachet. Placé après les règles « compact ». */
    .lettre .corps { margin-top: 12pt; font-size: 11.5pt; line-height: 1.3; }
    .lettre .corps p { margin: 0 0 4pt; }
    .lettre .corps p:first-child { margin-bottom: 10pt; }
    .lettre .corps ul { margin: 0 0 4pt; padding-left: 0.9cm; }
    .lettre .corps li { margin: 0; }
    .lettre .bloc-signature { margin-top: 6pt; font-size: 11.5pt; }
    .lettre .fait { margin-bottom: 3pt; }
    .lettre .espace-signature { height: 4.4cm; }
    .filigrane { position: absolute; top: 11cm; left: 0; width: 100%; text-align: center; font-family: 'Helvetica', sans-serif; font-size: 72pt; font-weight: bold; color: #c62828; opacity: 0.18; transform: rotate(-28deg); }
    .filigrane.apercu { color: #14563f; }
</style>
</head>
<body>
@foreach ($pages as $page)
    @php($acte = $page['acte'])
    <div class="page{{ $loop->last ? ' derniere' : '' }}{{ $page['compact'] ? ' compact' : '' }}{{ $page['fiche'] ? ' fiche' : '' }}{{ $page['lettre'] ? ' lettre' : '' }}{{ $page['modele_ecole'] ? ' modele-ecole' : '' }}{{ $page['densite'] ? ' '.$page['densite'] : '' }}">
        @include('pdf.entete', ['logo_gauche' => $page['logo_gauche'], 'logo_droite' => $page['logo_droite']])

        @unless ($page['lettre'])
            <h1 class="titre">{{ $page['titre'] }}</h1>
        @endunless

        <div class="corps">{!! $page['contenu'] !!}</div>

        <table class="bloc-signature">
            <tr>
                {{-- « Le Directeur, » commence sous « Mahajanga » (demandé par l'utilisateur) --}}
                <td class="vide"></td>
                <td class="fait-a">Fait à&nbsp;</td>
                <td class="contenu">
                    <div class="fait">{{ $acte->signataire['ville'] ?? 'Mahajanga' }}, le {{ $page['date'] }}</div>
                    <div class="fonction-signataire">{{ $acte->signataire['fonction'] ?? '' }}</div>
                    <div class="cachet">
                        @if ($page['signature'])
                            <img class="image-signature" src="{{ $page['signature'] }}" alt="">
                        @else
                            <div class="espace-signature"></div>
                        @endif
                        @if (! empty($acte->signataire['afficher_nom']))
                            <div class="nom-signataire">{{ $acte->signataire['nom'] ?? '' }}</div>
                            <div class="titre-signataire">{{ $acte->signataire['titre'] ?? '' }}</div>
                        @endif
                    </div>
                </td>
            </tr>
        </table>

        <table class="pied">
            <tr>
                @if ($page['qr'])
                    <td class="qr" style="width: 2.2cm"><img src="{{ $page['qr'] }}" alt=""></td>
                @endif
                <td>
                    @if ($page['a_signer'])
                        {{-- Lettre exportée avant l'admission : pas de numéro, la lettre officielle est délivrée à l'admission --}}
                        @if ($page['qr'])Lettre vérifiable en scannant le code.<br>@endif
                        @include('pdf.pied-ecole')
                    @else
                    <strong>N° {{ $acte->numero }}</strong><br>
                    @if ($apercu)
                        Aperçu du modèle : sans valeur officielle.
                    @else
                        Authenticité vérifiable en scannant le code ou sur {{ $acte->urlVerification() }}
                    @endif
                    <br>@include('pdf.pied-ecole')
                    @endif
                </td>
            </tr>
        </table>

        @if ($apercu)
            <div class="filigrane apercu">APERÇU</div>
        @elseif ($acte->estAnnule())
            <div class="filigrane">ANNULÉ</div>
        @endif
    </div>
@endforeach
</body>
</html>
