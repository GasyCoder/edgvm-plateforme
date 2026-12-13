{{-- Carte de doctorat : une carte par page. Blocs placés en centimètres (dompdf : ni flex ni grid), une carte ne déborde jamais. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 0.3cm; }
    body { margin: 0; font-family: Helvetica, Arial, sans-serif; color: #1c2b25; font-size: 7.5pt; }
    table { border-collapse: collapse; }
    .carte { position: relative; width: 16.36cm; height: 9.3cm; border: 0.8pt solid #14563f; overflow: hidden; }
    .saut { page-break-after: always; }
    .bloc { position: absolute; overflow: hidden; }

    .entete { top: 0.18cm; left: 2.9cm; width: 10.56cm; height: 1.75cm; text-align: center; line-height: 1.3; }
    .ministere { font-size: 5.8pt; font-weight: bold; }
    .universite { font-size: 8.4pt; font-weight: bold; margin-top: 0.06cm; color: #1d5fa8; }
    .ecole { font-size: 8.4pt; font-weight: bold; color: #14563f; }
    .arrete { font-size: 6pt; color: #4d5c55; margin-top: 0.04cm; }
    .titre { top: 1.98cm; left: 0; width: 16.36cm; height: 0.62cm; background: #14563f; color: #fff; text-align: center; font-size: 11pt; line-height: 0.6cm; font-weight: bold; letter-spacing: 0.07cm; }

    .photo { top: 2.85cm; left: 0.3cm; width: 2.4cm; height: 3.2cm; border: 0.5pt solid #9aa8a1; text-align: center; color: #7b8a83; font-size: 7pt; }
    .photo img { width: 2.4cm; height: 3.2cm; }
    .photo div { margin-top: 1.4cm; }
    .identite { top: 2.82cm; left: 2.98cm; width: 5.3cm; height: 3.3cm; }
    .libelle { color: #5c6b64; }
    .valeur { font-weight: bold; }
    .aere .libelle { font-size: 6.2pt; line-height: 7pt; }
    .aere .valeur { font-size: 9.2pt; line-height: 10.6pt; margin-bottom: 3.4pt; }
    .serre .libelle { font-size: 5.6pt; line-height: 6.2pt; }
    .serre .valeur { font-size: 7.6pt; line-height: 8.6pt; margin-bottom: 1.8pt; }
    .dense .libelle { font-size: 5pt; line-height: 5.4pt; }
    .dense .valeur { font-size: 6.2pt; line-height: 7pt; margin-bottom: 1.2pt; }

    .numero { top: 6.2cm; left: 0.3cm; width: 7.98cm; height: 0.5cm; font-size: 9.2pt; line-height: 0.5cm; }
    .numero b { font-size: 11pt; color: #14563f; }
    .qr { top: 6.78cm; left: 0.3cm; width: 2.4cm; height: 2.4cm; }
    .qr img { width: 2.4cm; height: 2.4cm; }
    .signature { top: 6.83cm; left: 2.98cm; width: 5.28cm; height: 1.85cm; border: 0.5pt solid #9aa8a1; }
    .signature div { padding: 0.07cm 0.12cm; font-size: 6.2pt; color: #5c6b64; }
    .verifier { top: 8.8cm; left: 2.98cm; width: 5.3cm; font-size: 6pt; color: #5c6b64; }

    .separation { top: 2.6cm; left: 8.5cm; width: 0; height: 6.7cm; border-left: 0.5pt solid #9aa8a1; }
    .annees { top: 2.85cm; left: 8.78cm; width: 7.3cm; }
    .annees table { width: 7.28cm; table-layout: fixed; }
    .annees th, .annees td { border: 0.5pt solid #9aa8a1; text-align: center; vertical-align: middle; padding: 0; }
    .annees th { height: 0.55cm; background: #e9f2ee; color: #14563f; font-size: 7pt; }
    .annees td { height: 0.9cm; font-size: 9.2pt; }
    .directeur { top: 6.3cm; left: 8.78cm; width: 7.3cm; text-align: center; font-size: 8pt; }
    .nom-directeur { top: 8.7cm; left: 8.6cm; width: 7.66cm; text-align: center; font-size: 8.2pt; font-weight: bold; }
</style>
</head>
<body>
@foreach ($cartes as $carte)
    <div class="carte {{ $loop->last ? '' : 'saut' }}">
        @if ($logo_gauche)<div class="bloc" style="top: 0.28cm; left: 0.3cm; width: 2.5cm"><img src="{{ $logo_gauche }}" style="height: 1.4cm" alt=""></div>@endif
        <div class="bloc entete">
            <div class="ministere">{{ $ministere }}</div>
            <div class="universite">{{ $universite }}</div>
            <div class="ecole">{{ $ecole }}</div>
            <div class="arrete">{{ $arrete }}</div>
        </div>
        @if ($logo_droite)<div class="bloc" style="top: 0.14cm; left: 13.56cm; width: 2.5cm; text-align: right"><img src="{{ $logo_droite }}" style="height: 1.7cm" alt=""></div>@endif
        <div class="bloc titre">CARTE DE DOCTORAT</div>

        <div class="bloc photo">@if ($carte['photo'])<img src="{{ $carte['photo'] }}" alt="">@else<div>Photo</div>@endif</div>
        <div class="bloc identite {{ $carte['presentation'] }}">
            @foreach ($carte['identite'] as $libelle => $valeur)
                <div class="libelle">{{ $libelle }}</div>
                <div class="valeur">@if ($valeur !== ''){{ $valeur }}@else&nbsp;@endif</div>
            @endforeach
        </div>
        <div class="bloc numero">N° d'inscription : <b>{{ $carte['doctorant']->matricule }}</b></div>
        <div class="bloc qr"><img src="{{ $carte['qr'] }}" alt=""></div>
        <div class="bloc signature"><div>Signature du titulaire</div></div>
        <div class="bloc verifier">Scannez le code pour vérifier cette carte.</div>

        <div class="bloc separation"></div>
        <div class="bloc annees">
            <table>
                <tr>
                    <th style="width: 37%">Année universitaire</th>
                    <th style="width: 28%">Année de thèse</th>
                    <th style="width: 35%">Signature</th>
                </tr>
                @foreach ($carte['annees'] as $ligne)
                    <tr>
                        <td>{{ $ligne['annee'] }}</td>
                        <td>{{ $ligne['rang'] }}</td>
                        <td></td>
                    </tr>
                @endforeach
            </table>
        </div>
        <div class="bloc directeur">Le Directeur</div>
        <div class="bloc nom-directeur">{{ $directeur }}</div>
    </div>
@endforeach
</body>
</html>
