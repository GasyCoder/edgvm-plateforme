{{-- Demande de dérogation, une page : les textes viennent de DemandeDerogation::contenu(), communs avec la version Word --}}
@php($valeur = fn (string $texte): string => $texte === '' ? '&nbsp;' : e($texte))
<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1cm 1.8cm 1.9cm 1.8cm; }
    body { font-family: 'Helvetica', sans-serif; font-size: 10pt; color: #1b1b1b; margin: 0; line-height: 1.25; }
    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: bottom; padding: 0; text-align: left; }
    p { margin: 0; }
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
    h1 { text-align: center; font-size: 15pt; margin: 12pt 0 0; color: #14563f; }
    .annee { text-align: center; margin: 2pt 0 8pt; }
    .haut td.bloc { vertical-align: top; }
    .ligne td { padding-top: 4.5pt; }
    .ligne .l { white-space: nowrap; width: 1%; padding-right: 5pt; color: #444; vertical-align: top; }
    .ligne .v { border-bottom: 0.8pt dotted #777; font-weight: bold; }
    .destinataire { margin-top: 12pt; line-height: 1.4; }
    .corps { margin-top: 9pt; text-align: justify; }
    .titre { font-weight: bold; margin: 8pt 0 3pt; }
    .cadre { border: 0.7pt solid #8d9992; }
    .motif { height: 3.7cm; }
    .avancement { height: 2.6cm; }
    .case { display: inline-block; width: 7.5pt; height: 7.5pt; border: 0.8pt solid #1b1b1b; margin: 0 3pt 0 8pt; }
    .signatures { table-layout: fixed; margin-top: 9pt; }
    .signatures td { border: 0.7pt solid #8d9992; vertical-align: top; padding: 5pt 8pt; height: 2.9cm; line-height: 1.4; }
    .signatures .t { font-weight: bold; color: #14563f; }
    .serre { font-size: 9pt; }
    .serre .ligne td { padding-top: 3pt; }
    .serre .titre { margin: 6pt 0 2pt; }
    .serre .signatures td { height: 2.6cm; }
    .serre .motif { height: 2.9cm; }
    .serre .avancement { height: 2cm; }
    .serre .corps { margin-top: 5pt; }
    .pied { position: fixed; bottom: -1.45cm; left: 0; right: 0; border-top: 0.6pt solid #999; padding-top: 3pt; font-size: 7pt; color: #555; text-align: center; line-height: 1.25; }
</style>
</head>
<body class="{{ $serre ? 'serre' : '' }}">
<div class="pied">@include('pdf.pied-ecole')</div>
@include('pdf.entete', ['logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite])

<h1>DEMANDE DE DÉROGATION</h1>
<p class="annee">Année universitaire {{ $annee }}</p>

<table class="haut"><tr>
    <td class="bloc" style="width: 54%">
        @foreach ($identite as $libelle => $texte)
            <table class="ligne"><tr><td class="l">{{ $libelle }} :</td><td class="v">{!! $valeur($texte) !!}</td></tr></table>
        @endforeach
    </td>
    <td class="bloc" style="width: 46%; padding-left: 22pt">
        <table class="ligne"><tr><td class="l">{{ $ville }}, le</td><td class="v">&nbsp;</td></tr></table>
        <div class="destinataire">
            @foreach ($destinataire as $rang => $texte)<p @if ($rang === 1) style="font-weight: bold" @endif>{{ $texte }}</p>@endforeach
        </div>
    </td>
</tr></table>

<p class="corps"><strong>Objet :</strong> {{ $objet }}</p>
<p class="corps">{{ $appel }}</p>
<p class="corps">{{ $demande }}</p>
@foreach ($these as $libelle => $texte)
    <table class="ligne"><tr><td class="l">{{ $libelle }} :</td><td class="v">{!! $valeur($texte) !!}</td></tr></table>
@endforeach

<p class="titre">{{ $motif }} :</p>
<div class="cadre motif"></div>
<p class="titre">{{ $avancement }} :</p>
<div class="cadre avancement"></div>

<p class="corps"><strong>Durée demandée :</strong> @foreach ($durees as $mois)<span class="case"></span>{{ $mois }} mois @endforeach</p>
<table class="ligne" style="width: 65%"><tr><td class="l">Soutenance prévue en (mois et année) :</td><td class="v">&nbsp;</td></tr></table>
<p class="corps">{{ $politesse }}</p>

<table class="signatures"><tr>
    @foreach ($signatures as $titre => $mention)
        <td><p class="t">{{ $titre }}</p>@if ($mention !== '')<p>{{ $mention }}</p>@endif<p>Date et signature :</p></td>
    @endforeach
</tr></table>
</body>
</html>
