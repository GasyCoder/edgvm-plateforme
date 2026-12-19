{{--
    Formulaires du comité de suivi de thèse, d'après les deux modèles Word de l'École : mêmes textes, même ordre, même nombre de pages.
    Une valeur connue est imprimée, sinon la place d'écrire reste en pointillés.
--}}
@php
    $case = fn (bool $cochee = false): string => '<span class="case">'.($cochee ? 'X' : '&nbsp;').'</span>';
    $valeur = fn (?string $texte): string => filled($texte) ? e($texte) : '&nbsp;';
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1cm 1.8cm 1.9cm 1.8cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 10pt; color: #111; margin: 0; line-height: 1.25; }
    table { border-collapse: collapse; width: 100%; }
    td, th { padding: 0; text-align: left; vertical-align: top; }
    p { margin: 0; }
    sup { font-size: 70%; line-height: 1; }
    .page { page-break-after: always; }
    .page.derniere { page-break-after: auto; }
    .entete td { vertical-align: middle; }
    .entete .gauche, .entete .droite { width: 21%; text-align: center; }
    .entete .centre { text-align: center; line-height: 1.25; }
    .entete .gauche img { height: 1.35cm !important; }
    .entete .droite img { height: 2cm !important; }
    .legende { font-size: 6.5pt; font-weight: bold; margin-top: 1pt; }
    .pays, .universite { font-weight: bold; font-size: 10pt; }
    .devise { font-style: italic; font-size: 7.5pt; margin-bottom: 2pt; }
    .etoiles { display: none; }
    .ecole { font-weight: bold; font-size: 8.5pt; }
    .intitule { margin-top: 8pt; }
    .intitule td { vertical-align: middle; }
    .intitule .cote { width: 2.1cm; }
    .intitule .qr { text-align: right; }
    .intitule .qr img { width: 2cm; height: 2cm; }
    h1 { text-align: center; font-size: 15pt; margin: 0; text-decoration: underline; }
    .consigne { text-align: center; font-style: italic; font-size: 8.6pt; line-height: 1.3; margin-top: 5pt; }
    .case { display: inline-block; width: 8pt; height: 8pt; border: 0.8pt solid #111; font-size: 8pt; line-height: 8pt; text-align: center; font-weight: bold; margin-right: 4pt; }
    .rdv { margin: 12pt 0; table-layout: fixed; }
    .rdv td { text-align: center; padding: 0 6pt; }
    .rdv .t { font-size: 12pt; font-weight: bold; }
    .rdv .m { font-style: italic; font-size: 9pt; line-height: 1.2; margin-top: 2pt; }
    .cadre { border: 0.8pt solid #111; }
    .cadre td, .cadre th { border: 0.8pt solid #111; padding: 5pt 7pt; }
    .gras { font-weight: bold; }
    .centre-texte { text-align: center; }
    .ligne td { border: none; padding: 5pt 0 0; vertical-align: bottom; }
    .ligne .l { white-space: nowrap; width: 1%; padding-right: 5pt; font-weight: bold; }
    .ligne .v { border-bottom: 0.8pt dotted #555; }
    .points { border-bottom: 0.8pt dotted #555; height: 17pt; }
    .rappel { font-size: 8.5pt; color: #444; border-bottom: 0.6pt solid #999; padding-bottom: 3pt; margin-bottom: 12pt; }
    .avis { font-size: 11pt; margin: 9pt 0 0 14pt; }
    .haut { font-weight: bold; }
    .nom-signature { font-weight: bold; }
    .titre-signature { font-style: italic; font-weight: bold; }
    .criteres td, .criteres th { padding: 4.2pt 6pt; }
    .criteres .n, .criteres .a { text-align: center; }
    .signatures { table-layout: fixed; }
    .signatures td { height: 4.6cm; font-weight: bold; }
    .note { font-size: 9pt; font-weight: bold; margin-top: 3pt; }
    .regle { text-align: justify; line-height: 1.4; margin: 14pt 4pt; }
    .grise th { background: #d9d9d9; text-align: center; }
    .pied { position: fixed; bottom: -1.45cm; left: 0; right: 0; border-top: 0.6pt solid #999; padding-top: 3pt; font-size: 7pt; color: #555; text-align: center; line-height: 1.25; }
</style>
</head>
<body>
<div class="pied">@include('pdf.pied-ecole')</div>

@foreach ($formulaires as $f)
@php($v = $f['v'])
@php($rappel = $f['type']->document().($f['type']->estRapport() ? ', '.$f['type']->court() : '').' : '.($v['nom'] !== '' ? $v['nom'].($v['matricule'] !== '' ? ', n° '.$v['matricule'] : '') : '................................................................'))
@php($derniere = $loop->last ? ' derniere' : '')

@if ($f['type']->estRapport())
<div class="page">
    @php($v += ['p1' => $f['personnalites'][0]['nom_avec_titre'] ?? '', 'p2' => $f['personnalites'][1]['nom_avec_titre'] ?? ''])
    @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])
    <table class="intitule"><tr>
        <td class="cote"></td>
        <td><h1>RAPPORT DU COMITÉ DE THÈSE</h1></td>
        <td class="cote qr"><img src="{{ $f['qr'] }}" alt="QR code"></td>
    </tr></table>
    <p class="consigne">Ce formulaire constitue une aide à l'évaluation du doctorant par rapport à ses propres performances et à sa capacité à s'améliorer.<br>
        Cette évaluation vise à susciter une discussion constructive.<br>
        L'original est à adresser au secrétariat de l'école doctorale et des copies sont données au doctorant, au directeur de thèse et au directeur du laboratoire d'accueil.</p>

    <table class="rdv"><tr>
        @foreach ($rendez_vous as $rdv)
            <td><p class="t">{!! $case($rdv === $f['type']) !!}{{ $rdv->court() }}</p><p class="m">({{ $rdv->moment() }})</p></td>
        @endforeach
    </tr></table>

    <table class="cadre">
        <tr><th colspan="2" class="centre-texte" style="line-height: 1.7">RAPPORT SUR L'AVANCEMENT DES TRAVAUX<br>transmis aux membres du comité le ........ / ........ / ............</th></tr>
        <tr><td colspan="2" style="padding: 5pt 7pt 10pt">
            <table class="ligne"><tr><td class="l">NOM DU DOCTORANT :</td><td class="v">{!! $valeur($v['nom']) !!}</td></tr></table>
            <p class="gras" style="margin-top: 10pt">DATE DU COMITÉ : ........ / ........ / 20......</p>
        </td></tr>
        @foreach (['directeur' => 'Nom et prénom du directeur de thèse', 'co_directeur' => 'Nom et prénom du co-directeur', 'co_encadrant' => 'Nom et prénom du co-encadrant', 'p1' => 'Nom et prénom de la première personnalité extérieure', 'p2' => 'Nom et prénom de la deuxième personnalité extérieure'] as $cle => $libelle)
            <tr><td class="gras" style="width: 46%">{{ $libelle }}</td><td>{!! $valeur($v[$cle] ?? '') !!}</td></tr>
        @endforeach
    </table>

    <table class="cadre" style="margin-top: 12pt"><tr><td style="height: 6.6cm" class="gras">Rapport circonstancié pour inscription supplémentaire, financement prévu (information obligatoire)</td></tr></table>
</div>

<div class="page">
    <p class="rappel">{{ $rappel }}</p>
    <p class="gras" style="font-size: 13pt">Avis du Comité de thèse :</p>
    <p class="avis">{!! $case() !!}DÉFAVORABLE à la poursuite de la thèse</p>
    <p class="avis">{!! $case() !!}FAVORABLE à la soutenance avant le ........ / ........ / ............</p>
    <p class="avis">{!! $case() !!}FAVORABLE à la poursuite de la thèse</p>
    <table style="margin-top: 20pt; table-layout: fixed"><tr>
        <td class="centre-texte" style="height: 3.6cm; font-weight: bold">Signature du Président du Comité de thèse</td>
        <td class="centre-texte" style="font-weight: bold">Signature du Doctorant</td>
    </tr><tr>
        <td class="centre-texte"><p class="nom-signature">{{ $president['nom'] }}</p><p class="titre-signature">{{ $president['titre'] }}</p></td>
        <td class="centre-texte">{!! $v['nom'] !== '' ? '<span class="nom-signature">'.e($v['nom']).'</span>' : '..................................................' !!}</td>
    </tr></table>
    <table class="cadre" style="margin-top: 20pt"><tr><td style="height: 15.4cm">
        <p class="gras centre-texte" style="font-size: 13pt">Remarques du Doctorant</p>
        <p class="gras" style="margin-top: 3pt">(Ci-dessous), daté et signé, signature précédée du nom et prénom</p>
    </td></tr></table>
</div>

<div class="page">
    <p class="rappel">{{ $rappel }}</p>
    <p class="gras centre-texte" style="font-size: 12pt; margin-bottom: 8pt">FICHE D'ÉVALUATION</p>
    <table class="cadre criteres">
        <tr><th rowspan="2" style="width: 4%">&nbsp;</th><th rowspan="2" class="centre-texte" style="width: 43%">CRITÈRES</th><th colspan="2" class="centre-texte">AVIS*</th><th rowspan="2" class="centre-texte" style="width: 41%">Commentaires</th></tr>
        <tr><th class="centre-texte" style="width: 6%">-</th><th class="centre-texte" style="width: 6%">+</th></tr>
        @foreach ($criteres as $critere)
            <tr><td class="n">{{ $loop->iteration }}</td><td>{{ $critere }}</td><td class="a">&nbsp;</td><td class="a">&nbsp;</td><td>&nbsp;</td></tr>
        @endforeach
    </table>
    <p class="note">*(-) : point faible du doctorant ; (+) : point fort du doctorant</p>
    <table class="cadre" style="margin-top: 16pt"><tr><td style="height: 12.2cm" class="gras">Progression du projet et appréciation générale</td></tr></table>
</div>

<div class="page{{ $derniere }}">
    <p class="rappel">{{ $rappel }}</p>
    <table class="cadre"><tr><td style="height: 13.4cm" class="gras">Objectifs à réaliser dans l'année</td></tr></table>
    <table class="cadre signatures" style="margin-top: 14pt">
        <tr>
            <td><div style="height: 3.4cm">Signature du président du comité de thèse</div><p>{{ $president['nom'] }}</p><p class="titre-signature">{{ $president['titre'] }}</p></td>
            <td>Signature du directeur de thèse</td>
            <td>Signature du codirecteur ou du co-encadrant de la thèse</td>
        </tr>
        <tr>
            <td>Signature du co-encadrant de la thèse</td>
            <td>Signature du doctorant</td>
            <td>Signature de la personnalité extérieure (comité de suivi)</td>
        </tr>
    </table>
</div>
@else
<div class="page">
    @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])
    <table class="intitule" style="margin-top: 14pt"><tr>
        <td class="cote"></td>
        <td><h1>Composition du Comité de Suivi de Thèse</h1></td>
        <td class="cote qr"><img src="{{ $f['qr'] }}" alt="QR code"></td>
    </tr></table>
    <p class="consigne" style="font-size: 9.5pt; margin: 8pt 0 12pt">Document à remettre au directeur de thèse et à retourner au secrétariat de l'École doctorale</p>

    <table class="cadre"><tr><td style="padding: 8pt 12pt 14pt">
        <table class="ligne"><tr><td class="l">NOM et PRÉNOMS du doctorant :</td><td class="v">{!! $valeur($v['nom']) !!}</td></tr></table>
        <table class="ligne" style="margin-top: 5pt"><tr><td class="l">Date de 1<sup>ère</sup> inscription en doctorat :</td><td class="v">{!! $valeur($v['premiere_inscription']) !!}</td></tr></table>
        @if ($v['sujet'] !== '')
            <p style="margin-top: 10pt; line-height: 1.4"><strong>Sujet de la thèse :</strong> {{ $v['sujet'] }}</p>
        @else
            <table class="ligne" style="margin-top: 5pt"><tr><td class="l">Sujet de la thèse :</td><td class="v">&nbsp;</td></tr></table>
            <div class="points"></div><div class="points"></div><div class="points"></div>
        @endif
        <table class="ligne" style="margin-top: 5pt"><tr><td class="l">Laboratoire d'accueil :</td><td class="v">&nbsp;</td></tr></table>
        <div class="points"></div>
    </td></tr></table>

    <p class="regle">Il est constitué pour chaque étudiant un comité de suivi de thèse, proposé par le directeur de thèse, le co-directeur et le(s) co-encadrant(s), soumis à la validation du conseil de l'ED. Le comité est composé du directeur de thèse, des co-directeur et co-encadrant(s) s'il y a lieu et de deux chercheurs ou enseignants-chercheurs non impliqués dans le travail de thèse, dont l'un au moins est extérieur au laboratoire accueillant le doctorant et si possible extérieur à l'établissement, l'objectif étant de suivre le bon déroulement du travail de thèse et de lever tout dysfonctionnement. L'inscription est renouvelée au début de chaque année universitaire, après examen de l'avis écrit du comité de suivi de thèse, faisant suite à l'évaluation de l'évolution du projet.</p>

    <table class="cadre"><tr><td style="padding: 8pt 12pt 14pt">
        @foreach (['directeur' => 'Directeur de thèse :', 'co_directeur' => "Co-directeur ou co-encadrant (s'il y a lieu) :", 'co_encadrant' => "Co-encadrant (s'il y a lieu) :"] as $cle => $libelle)
            <table class="ligne" style="margin-top: 6pt"><tr><td class="l">{{ $libelle }}</td><td class="v">{!! $valeur($v[$cle]) !!}</td></tr></table>
        @endforeach
    </td></tr></table>
</div>

<div class="page{{ $derniere }}">
    <p class="rappel">{{ $rappel }}</p>
    <p class="regle" style="margin: 14pt 4pt">Le(s) soussigné(s), directeur(s) et co-encadrant(s) de thèse de l'étudiant sus-désigné, propose(nt) comme membres du Comité de Suivi de Thèse (CST) les deux personnalités suivantes :</p>
    <table class="cadre grise" style="table-layout: fixed">
        <tr><th style="width: 26%">Identification</th><th>1<sup>ère</sup> personnalité</th><th>2<sup>nde</sup> personnalité</th></tr>
        @foreach (['nom' => ['Nom et prénoms', 2], 'grade' => ['Grade', 1], 'etablissement' => ["Établissement d'affectation", 2], 'adresse' => ['Adresse complète', 2], 'contact' => ['Contact (tél. et e-mail)', 2]] as $cle => [$libelle, $lignes])
            <tr><td>{{ $libelle }}</td>@for ($i = 0; $i < 2; $i++)<td style="padding-bottom: 9pt">{!! filled($f['personnalites'][$i][$cle] ?? null) ? e($f['personnalites'][$i][$cle]) : str_repeat('<div class="points"></div>', $lignes) !!}</td>@endfor</tr>
        @endforeach
    </table>

    <table class="cadre grise" style="margin-top: 22pt; table-layout: fixed">
        <tr><th>Proposition de(s) encadrant(s)</th><th>Visa du laboratoire</th><th>Validation</th></tr>
        <tr>
            <td><div style="height: 2.4cm" class="centre-texte">Directeur de thèse<br>Co-directeur ou co-encadrant<br>Co-encadrant</div><div class="gras" style="height: 4.2cm">Signatures :</div><p>Date : .................................</p></td>
            <td><div style="height: 2.4cm">Nom et prénoms :<div class="points"></div><div class="points"></div></div><div class="gras" style="height: 4.2cm">Signature :</div><p>Date : .................................</p></td>
            <td><div style="height: 2.4cm">Conseil de l'ED en date du<div class="points"></div></div><div class="gras" style="height: 4.2cm">Le Directeur de l'ED</div><p>Date : .................................</p></td>
        </tr>
    </table>
</div>
@endif
@endforeach
</body>
</html>
