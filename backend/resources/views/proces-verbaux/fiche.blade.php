<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<style>
    @page { margin: 1.1cm 1.6cm 1.1cm 1.6cm; }
    body { margin: 0; }
    .page { page-break-after: always; }
    .page.derniere { page-break-after: auto; }
@include('proces-verbaux._styles')
</style>
</head>
<body>
@foreach ($fiches as $fiche)
    <div @class(['page fiche-evaluation', 'serree' => $fiche['serree'], 'derniere' => $loop->last])>
        @include('proces-verbaux._page', ['fiche' => $fiche, 'logo_gauche' => $logo_gauche, 'logo_droite' => $logo_droite, 'qr' => $qr, 'adresse' => $plateforme, 'numero' => null])
    </div>
@endforeach
</body>
</html>
