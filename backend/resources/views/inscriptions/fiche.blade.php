{{-- Fiche d'inscription en doctorat, deux pages par doctorant : une valeur connue est imprimée, sinon la place d'écrire reste en pointillés --}}
@php
    $case = fn (bool $cochee = false): string => '<span class="case">'.($cochee ? 'X' : '&nbsp;').'</span>';
    $valeur = fn (?string $texte): string => filled($texte) ? e($texte) : '&nbsp;';
@endphp
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0.8cm 1.4cm 1.75cm 1.4cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 9.5pt; color: #1b1b1b; margin: 0; line-height: 1.2; }
    table { border-collapse: collapse; width: 100%; }
    td, th { vertical-align: bottom; padding: 0; text-align: left; font-weight: normal; }
    .page { page-break-after: always; }
    .page.derniere { page-break-after: auto; }
    .entete { border-bottom: 1.2pt solid #14563f; }
    .entete td { vertical-align: middle; padding-bottom: 4pt; }
    .entete .gauche, .entete .droite { width: 21%; text-align: center; }
    .entete .centre { text-align: center; line-height: 1.2; }
    .entete .gauche img { height: 1.25cm !important; }
    .entete .droite img { height: 1.75cm !important; }
    .legende { font-size: 6.5pt; font-weight: bold; margin-top: 1pt; }
    .pays, .universite { font-weight: bold; font-size: 9.5pt; }
    .devise { font-style: italic; font-size: 7pt; margin-bottom: 2pt; }
    .etoiles { display: none; }
    .ecole { font-weight: bold; font-size: 8pt; }
    .intitule td { vertical-align: middle; height: 2.2cm; }
    .intitule .cote { width: 2.3cm; }
    .intitule .qr { text-align: right; }
    .intitule .qr img { width: 2cm; height: 2cm; }
    h1 { text-align: center; font-size: 15pt; margin: 0; color: #14563f; }
    .niveau { text-align: center; font-size: 11.5pt; font-weight: bold; margin: 3pt 0 0; }
    .annee { text-align: center; font-size: 10pt; margin: 2pt 0 0; }
    h2 { font-size: 9.5pt; margin: 8pt 0 3pt; padding: 3pt 6pt; background: #e6efea; color: #14563f; border-left: 3pt solid #14563f; }
    .ligne td { padding-top: 5.5pt; }
    .ligne .l { white-space: nowrap; width: 1%; padding-right: 5pt; color: #444; }
    .ligne .suite { padding-left: 10pt; }
    .ligne .v { border-bottom: 0.8pt dotted #777; font-weight: bold; }
    .choix { padding-top: 6pt; margin: 0; color: #444; }
    .case { display: inline-block; width: 7.5pt; height: 7.5pt; border: 0.8pt solid #1b1b1b; font-size: 7.5pt; line-height: 7.5pt; text-align: center; font-weight: bold; margin-right: 3pt; }
    .e { display: inline-block; padding-right: 10pt; }
    .sujet { font-weight: bold; margin: 5pt 0 0; line-height: 1.25; }
    .vide { border-bottom: 0.8pt dotted #777; height: 15pt; }
    .note { font-size: 7.8pt; color: #444; margin: 4pt 0 0; line-height: 1.25; }
    .grille { table-layout: fixed; margin-top: 5pt; }
    .grille th, .grille td { border: 0.7pt solid #8d9992; padding: 0 5pt; height: 0.62cm; vertical-align: middle; font-size: 8.8pt; line-height: 1.1; }
    .grille th { background: #f3f6f4; font-weight: bold; font-size: 8.6pt; }
    .grille td.v { font-weight: bold; }
    .grille .haute { height: 0.8cm; }
    .serre .grille th, .serre .grille td { height: 0.54cm; }
    .serre .grille .haute { height: 0.74cm; }
    .serre .ligne td { padding-top: 4.5pt; }
    .serre h2 { margin: 6pt 0 2pt; }
    .serre .sujet { font-size: 8.8pt; line-height: 1.15; }
    .rappel td { vertical-align: middle; border-bottom: 1.2pt solid #14563f; padding-bottom: 4pt; }
    .rappel .qr { width: 1.6cm; text-align: right; }
    .rappel .qr img { width: 1.4cm; height: 1.4cm; }
    .rappel strong { font-size: 10.5pt; }
    .avis { table-layout: fixed; margin-top: 5pt; }
    .avis td { border: 0.7pt solid #8d9992; vertical-align: top; padding: 6pt 8pt; height: 4.5cm; }
    .avis .t { font-weight: bold; color: #14563f; margin: 0 0 4pt; }
    .avis p { margin: 0 0 4pt; }
    .pieces td { vertical-align: top; width: 50%; padding: 0 8pt 0 0; }
    .pieces table td { width: auto; padding: 2.4pt 0 0; line-height: 1.15; font-size: 8.8pt; }
    .pieces table td.c { width: 12pt; }
    .charge .avis td { height: 3.7cm; padding-top: 4pt; }
    .charge .pieces table td { font-size: 7.6pt; line-height: 1.05; padding-top: 1.6pt; }
    .encadre { border: 0.8pt solid #14563f; margin-top: 7pt; }
    .encadre td { padding: 6pt 8pt; vertical-align: top; line-height: 1.35; }
    .pied { position: fixed; bottom: -1.35cm; left: 0; right: 0; border-top: 0.6pt solid #999; padding-top: 3pt; font-size: 7pt; color: #555; text-align: center; line-height: 1.25; }
</style>
</head>
<body>
<div class="pied">@include('pdf.pied-ecole')</div>

@foreach ($fiches as $f)
@php($v = $f['v'])
<div class="page{{ $f['serre'] ? ' serre' : '' }}">
    @include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])
    <table class="intitule"><tr>
        <td class="cote"></td>
        <td>
            <h1>FICHE D'INSCRIPTION EN DOCTORAT</h1>
            <p class="niveau">{{ $f['titre_niveau'] }}@if ($f['derogation']), avec dérogation @endif</p>
            <p class="annee">Année universitaire {{ $f['annee'] }}</p>
        </td>
        <td class="cote qr"><img src="{{ $f['qr'] }}" alt="QR code"></td>
    </tr></table>

    <h2 style="margin-top: 0">1. Inscription</h2>
    <table class="ligne"><tr>
        @if (! $f['premiere'] || $v['matricule'] !== '')<td class="l">N° d'inscription :</td><td class="v" style="width: 26%">{!! $valeur($v['matricule']) !!}</td><td class="l suite">Transfert :</td>@else<td class="l">Transfert :</td>@endif
        <td class="l">{!! $case() !!}Non &nbsp; {!! $case() !!}Oui, établissement d'origine :</td><td class="v">&nbsp;</td>
    </tr></table>
    <table class="ligne"><tr>
        <td class="l">{!! $case() !!}Cotutelle internationale (joindre la proposition de convention), pays :</td><td class="v" style="width: 16%">&nbsp;</td>
        <td class="l suite">établissement :</td><td class="v">&nbsp;</td>
    </tr></table>
    <p class="choix">{!! $case() !!}Dérogation de diplôme</p>

    <h2>2. État civil</h2>
    <table class="ligne"><tr><td class="l">Nom et prénom(s) :</td><td class="v">{!! $valeur($v['nom']) !!}</td></tr></table>
    <table class="ligne"><tr>
        <td class="l">Né(e) le :</td><td class="v" style="width: 17%">{!! $valeur($v['ne_le']) !!}</td>
        <td class="l suite">à :</td><td class="v">{!! $valeur($v['ne_a']) !!}</td>
        <td class="l suite">Nationalité :</td><td class="v" style="width: 22%">{!! $valeur($v['nationalite']) !!}</td>
    </tr></table>
    <table class="ligne"><tr><td class="l">Adresse :</td><td class="v">{!! $valeur($v['adresse']) !!}</td></tr></table>
    <table class="ligne"><tr>
        <td class="l">Téléphone :</td><td class="v" style="width: 24%">{!! $valeur($v['telephone']) !!}</td>
        <td class="l suite">E-mail :</td><td class="v">{!! $valeur($v['email']) !!}</td>
    </tr></table>

    <h2>3. Titre d'accès au doctorat</h2>
    <table class="ligne"><tr>
        <td class="l">{!! $case($v['est_master']) !!}Master &nbsp; {!! $case($v['diplome'] !== '' && ! $v['est_master']) !!}Autre diplôme, intitulé :</td><td class="v">{!! $valeur($v['diplome']) !!}</td>
    </tr></table>
    <table class="ligne"><tr>
        <td class="l">Année d'obtention :</td><td class="v" style="width: 14%">&nbsp;</td>
        <td class="l suite">Établissement :</td><td class="v">{!! $valeur($v['universite_diplome']) !!}</td>
    </tr></table>
    @if ($f['premiere'])
        <table class="ligne"><tr>
            <td class="l">Déjà inscrit(e) en doctorat : &nbsp; {!! $case() !!}Non &nbsp; {!! $case() !!}Oui, établissement :</td><td class="v">&nbsp;</td>
            <td class="l suite">première année :</td><td class="v" style="width: 13%">&nbsp;</td>
        </tr></table>
        <table class="ligne"><tr>
            <td class="l">Nombre d'inscriptions :</td><td class="v" style="width: 10%">&nbsp;</td>
            <td class="l suite">Motif : &nbsp; {!! $case() !!}Abandon &nbsp; {!! $case() !!}Autre :</td><td class="v">&nbsp;</td>
        </tr></table>
    @else
        <table class="ligne"><tr>
            <td class="l">Année de première inscription en doctorat :</td><td class="v">&nbsp;</td>
            <td class="l suite">Nombre d'inscriptions en doctorat :</td><td class="v" style="width: 14%">&nbsp;</td>
        </tr></table>
    @endif

    <h2>4. Thèse</h2>
    @if ($v['sujet'] !== '')
        <p class="sujet"><span style="font-weight: normal; color: #444">Sujet :</span> {{ $v['sujet'] }}</p>
    @else
        <table class="ligne"><tr><td class="l">Sujet :</td><td class="v">&nbsp;</td></tr></table>
        <div class="vide"></div>
    @endif
    @if ($v['equipe'] !== '')
        <p class="sujet"><span style="font-weight: normal; color: #444">Équipe d'accueil :</span> {{ $v['equipe'] }}</p>
    @else
        <p class="choix">Équipe d'accueil : &nbsp; @foreach ($sigles as $sigle)<span class="e">{!! $case() !!}{{ $sigle }}</span> @endforeach</p>
    @endif

    <h2>5. Encadrement</h2>
    <table class="grille">
        <tr><th style="width: 22%">&nbsp;</th>@foreach (array_keys($v['encadrement']) as $role)<th>{{ $role }}</th>@endforeach</tr>
        @foreach (['nom' => 'Nom et prénom(s)', 'grade' => 'Grade', 'part' => 'Part de l\'encadrement', 'telephone' => 'Téléphone', 'email' => 'E-mail', 'laboratoire' => 'Laboratoire d\'accueil', 'responsable' => 'Responsable du laboratoire', 'etablissement' => 'Établissement'] as $cle => $libelle)
            <tr><th>{{ $libelle }}</th>@foreach ($v['encadrement'] as $personne)<td class="v{{ $cle === 'nom' ? ' haute' : '' }}"@if ($cle === 'part') style="text-align: right; font-weight: normal"@elseif ($cle === 'email') style="font-size: 7.6pt"@endif>@if ($cle === 'part')%@else{!! $valeur($personne[$cle] ?? '') !!}@endif</td>@endforeach</tr>
        @endforeach
    </table>
    <p class="note">Trois personnes au plus : un directeur, un co-directeur et un co-encadrant, ou un directeur et deux co-encadrants. Directeur : au moins 40 % de l'encadrement, sauf conditions dûment motivées.
        Grades : professeur d'université, PU-PH, directeur de recherche, maître de conférences, chargé de recherche ou praticien hospitalier (titulaires de l'HDR ou d'un doctorat d'État pour diriger la thèse), autre sur avis du conseil scientifique de l'établissement.</p>
</div>

<div class="page{{ $f['charge'] ? ' charge' : '' }}{{ $loop->last ? ' derniere' : '' }}">
    <table class="rappel"><tr>
        <td><strong>{!! $v['nom'] !== '' ? e($v['nom']) : 'Nom et prénom(s) : .....................................................................' !!}</strong><br>Fiche d'inscription, {{ Str::lcfirst($f['titre_niveau']) }}, {{ $f['annee'] }}@if ($v['matricule'] !== ''), n° {{ $v['matricule'] }}@endif</td>
        <td class="qr"><img src="{{ $f['qr'] }}" alt="QR code"></td>
    </tr></table>

    <h2>6. Financement de la thèse et situation professionnelle</h2>
    <table class="ligne"><tr><td class="l">{!! $case($v['est_boursier']) !!}Financement spécifique, source et montant :</td><td class="v">{{ $v['est_boursier'] ? 'Bourse' : '' }}&nbsp;</td></tr></table>
    <p class="choix">{!! $case() !!}Activité professionnelle hors préparation de la thèse</p>
    <p class="choix">{!! $case() !!}Majoration de durée demandée pour activité professionnelle (formulaire à remplir au secrétariat de l'École)</p>
    <p class="choix">{!! $case() !!}Aucun financement (joindre l'engagement écrit à terminer la thèse en trois ans, signé par le doctorant et son directeur)</p>

    <h2>7. Signatures et avis</h2>
    <table class="avis">
        <tr>
            <td><p class="t">Doctorant(e)</p><p>Écrire à la main : « Je certifie l'exactitude des renseignements ci-dessus ».</p><p style="height: 21pt">&nbsp;</p><p>Date et signature :</p></td>
            <td><p class="t">Directeur de thèse</p><p>{!! $case() !!}Favorable &nbsp;&nbsp; {!! $case() !!}Défavorable</p><p style="height: 34pt">Motif (obligatoire pour une dérogation) :</p><p>Date et signature :</p></td>
        </tr>
        <tr>
            <td><p class="t">Directeur du laboratoire d'accueil</p><p>{!! $case() !!}Favorable &nbsp;&nbsp; {!! $case() !!}Défavorable</p><p style="height: 34pt">Motif (obligatoire pour une dérogation) :</p><p>Date et signature :</p></td>
            <td><p class="t">École doctorale</p><p>{!! $case() !!}Autorise &nbsp;&nbsp; {!! $case() !!}N'autorise pas l'inscription</p><p>{!! $case() !!}avec titre d'accès requis</p><p>{!! $case() !!}avec dérogation de diplôme</p><p style="height: 20pt">Motif :</p><p>Mahajanga, le</p></td>
        </tr>
    </table>

    <h2>8. Pièces à fournir</h2>
    <table class="pieces"><tr>
        @foreach (array_chunk($f['pieces'], max(1, (int) ceil(count($f['pieces']) / 2))) as $colonne)
            <td><table>@foreach ($colonne as $piece)<tr><td class="c">{!! $case() !!}</td><td>{{ $piece }}</td></tr>@endforeach</table></td>
        @endforeach
    </tr></table>

    <table class="encadre"><tr>
        <td>
            <strong>{{ $f['premiere'] ? "Droit d'inscription" : 'Droit de réinscription' }}</strong><br>
            @foreach ($f['droits'] as $libelle => $montant)<strong>{{ number_format($montant, 0, ',', ' ') }} Ar</strong>{{ $libelle === '' ? '' : ', '.$libelle }}<br>@endforeach
            @if ($compte){{ $compte['banque'] }}<br>Compte : <strong style="white-space: nowrap">{{ $compte['numero'] }}</strong><br>{{ $compte['titulaire'] }}@endif
        </td>
        <td style="width: 42%">
            <strong>Dossier à déposer à la scolarité</strong><br>
            @if ($date_limite)Avant le <strong>{{ \App\Support\GabaritActe::dateLongue($date_limite) }}</strong><br>@endif
            {{ \App\Support\ReglagesApplication::texte('ecole.contact_telephone') }}<br>{{ \App\Support\ReglagesApplication::texte('ecole.contact_email') }}
        </td>
    </tr></table>
</div>
@endforeach
</body>
</html>
