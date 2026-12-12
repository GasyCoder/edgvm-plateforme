{{-- Page publique de vérification d'un document (QR code) : @section titre, contenu --}}
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titre'), EDGVM</title>
    <style>
        :root { --vert: #14563f; }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; background: #f5f6fa; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #364a63; }
        main { width: 100%; max-width: 480px; background: #fff; border: 1px solid #dbdfea; border-radius: 6px; padding: 32px 28px; text-align: center; }
        .etat { display: inline-block; padding: 6px 14px; border-radius: 999px; font-weight: 700; margin: 18px 0; }
        .valide { background: #effaf1; color: #378a49; }
        .attention { background: #fdf6d8; color: #7a5b00; }
        .annule { background: #fdeeed; color: #c42b2b; }
        h1 { font-size: 20px; margin: 4px 0 0; color: var(--vert); }
        dl { text-align: left; margin: 0; display: grid; grid-template-columns: auto 1fr; gap: 8px 14px; font-size: 15px; }
        dt { color: #8094ae; }
        dd { margin: 0; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 15px; text-align: left; }
        th { font-weight: 400; color: #8094ae; padding: 6px 8px 6px 0; border-bottom: 1px solid #dbdfea; }
        td { padding: 7px 8px 7px 0; border-bottom: 1px solid #eceff5; }
        td:first-child { white-space: nowrap; }
        p.explication { margin: 0 0 18px; font-size: 15px; }
        p.note { font-size: 13px; color: #8094ae; margin: 22px 0 0; }
    </style>
</head>
<body>
<main>
    <h1>{{ \App\Support\ReglagesApplication::texte('ecole.nom') }}</h1>
    <div>{{ \App\Support\ReglagesApplication::texte('ecole.universite') }}</div>
    @yield('contenu')
</main>
</body>
</html>
