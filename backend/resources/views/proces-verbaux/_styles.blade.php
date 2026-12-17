{{-- Styles de la fiche d'évaluation, limités à .fiche-evaluation : la page peut s'insérer parmi des actes --}}
    .fiche-evaluation { font-family: 'Times-Roman', 'Times New Roman', serif; font-size: 11pt; color: #111; }
    .fiche-evaluation table { border-collapse: collapse; }
    .fiche-evaluation .entete { width: 100%; border-bottom: 2.4pt solid #1b1b1b; }
    .fiche-evaluation .entete td { vertical-align: middle; padding-bottom: 5pt; }
    .fiche-evaluation .entete .gauche { width: 21%; text-align: center; }
    .fiche-evaluation .entete .centre { text-align: center; font-family: 'Helvetica', sans-serif; }
    .fiche-evaluation .entete .droite { width: 17%; text-align: center; }
    .fiche-evaluation .legende { font-family: 'Helvetica', sans-serif; font-size: 7pt; font-weight: bold; margin-top: 3pt; }
    .fiche-evaluation .pays, .fiche-evaluation .universite { font-weight: bold; font-size: 11pt; }
    .fiche-evaluation .devise { font-style: italic; font-size: 7.5pt; margin-top: 1pt; }
    .fiche-evaluation .etoiles { font-size: 6pt; letter-spacing: 0.5pt; line-height: 1; margin: 1pt 0; }
    .fiche-evaluation .ecole { font-weight: bold; font-size: 8.6pt; }
    .fiche-evaluation h1 { text-align: center; font-size: 17pt; font-weight: bold; text-decoration: underline; margin: 10pt 0 8pt; }
    .fiche-evaluation .titre { width: 100%; }
    .fiche-evaluation .titre td { vertical-align: middle; padding: 0; }
    .fiche-evaluation .titre .cote { width: 3.2cm; text-align: right; line-height: 1.1; }
    .fiche-evaluation .numero { font-size: 15pt; font-weight: bold; white-space: nowrap; }
    .fiche-evaluation .horaire { font-size: 9pt; white-space: nowrap; }
    .fiche-evaluation .infos { margin: 0 0 12pt 1.2cm; }
    .fiche-evaluation .infos p { margin: 0 0 7pt; }
    .fiche-evaluation .infos .these { min-height: 0.9cm; }
    .fiche-evaluation .infos strong { font-weight: bold; }
    .fiche-evaluation .grille { width: 100%; margin-bottom: 8pt; }
    .fiche-evaluation .grille th, .fiche-evaluation .grille td { border: 0.8pt solid #111; padding: 3pt 4pt; vertical-align: top; text-align: left; font-weight: normal; }
    .fiche-evaluation .grille th { font-size: 10.5pt; }
    .fiche-evaluation .grille .critere { width: 30%; }
    .fiche-evaluation .grille .valide { width: 8%; white-space: nowrap; }
    .fiche-evaluation .grille .non-valide { width: 11%; white-space: nowrap; }
    .fiche-evaluation .grille .reserve { width: 17%; white-space: nowrap; }
    .fiche-evaluation .grille .ajourne { width: 11%; white-space: nowrap; }
    .fiche-evaluation .grille .remarques { width: 34%; }
    .fiche-evaluation .grille .comite-valide { width: 9%; white-space: nowrap; }
    .fiche-evaluation .grille .remarques-generales { width: 35%; }
    .fiche-evaluation .grille .libre { width: 28%; }
    /* Doctorant : une case « Ajourné(e) » de plus, prise sur les colonnes de texte */
    .fiche-evaluation .grille.quatre .critere { width: 24%; }
    .fiche-evaluation .grille.quatre .remarques { width: 29%; }
    .fiche-evaluation .grille.quatre .remarques-generales { width: 30%; }
    .fiche-evaluation .grille.quatre .libre { width: 22%; }
    .fiche-evaluation .grille .une-ligne { white-space: nowrap; }
    .fiche-evaluation .grille td.coche { text-align: center; vertical-align: middle; }
    .fiche-evaluation .saisie { font-family: 'Helvetica', sans-serif; font-size: 9.5pt; color: #14376b; }
    .fiche-evaluation .coche .saisie { font-size: 15pt; font-weight: bold; }
    .fiche-evaluation .saisie p { margin: 0 0 3pt; }
    .fiche-evaluation .grille .ligne td { height: 1.15cm; }
    .fiche-evaluation .grille .ligne-comite td { height: 1.5cm; }
    .fiche-evaluation .admis { font-weight: bold; font-size: 11.5pt; margin: 0 0 6pt 12pt; }
    .fiche-evaluation .admis .case { display: inline-block; width: 11pt; height: 11pt; border: 0.9pt solid #111; text-align: center; line-height: 11pt; vertical-align: middle; margin: 0 3pt 0 8pt; }
    .fiche-evaluation .admis .case .saisie { font-size: 10pt; font-weight: bold; }
    .fiche-evaluation .admis .espace { display: inline-block; width: 14pt; }
    .fiche-evaluation .comite-titre { font-weight: bold; font-size: 12pt; margin: 2pt 0 5pt 12pt; }
    .fiche-evaluation .regles { margin: 0 0 6pt 22pt; padding: 0; font-size: 9.5pt; line-height: 1.35; }
    .fiche-evaluation .date { text-align: right; font-family: 'Helvetica', sans-serif; font-size: 10pt; margin: 2pt 0 8pt; }
    .fiche-evaluation .signatures { font-family: 'Helvetica', sans-serif; font-size: 10pt; margin-left: 0.6cm; }
    .fiche-evaluation .signatures p { margin: 0 0 4pt; }
    .fiche-evaluation .signatures .directeur { margin-bottom: 1.2cm; }
    .fiche-evaluation .membres { width: 100%; table-layout: fixed; margin-top: 4pt; }
    /* Fiche chargée (long titre, co-directeur, plusieurs modérateurs) : resserrée pour tenir sur une page */
    .fiche-evaluation.serree h1 { margin: 5pt 0 4pt; }
    .fiche-evaluation.serree .infos { margin-bottom: 7pt; font-size: 10pt; }
    .fiche-evaluation.serree .infos p { margin-bottom: 4pt; }
    .fiche-evaluation.serree .grille { margin-bottom: 5pt; }
    .fiche-evaluation.serree .grille .ligne-comite td { height: 1.25cm; }
    .fiche-evaluation.serree .regles { font-size: 9pt; line-height: 1.2; margin-bottom: 3pt; }
    .fiche-evaluation.serree .date { margin-bottom: 4pt; }
    .fiche-evaluation.serree .signatures .directeur { margin-bottom: 1cm; }
    .fiche-evaluation .fiche-pied { width: 100%; }
    .fiche-evaluation .fiche-pied td { vertical-align: top; padding: 0; }
    /* Après .fiche-pied td, qui l'annulerait : la place de signer sous chaque nom ; sous la dernière rangée, le bas de la page */
    .fiche-evaluation .fiche-pied .membres td { padding: 0 6pt 24pt 0; }
    .fiche-evaluation .fiche-pied .membres .dernier td { padding-bottom: 0; }
    .fiche-evaluation .fiche-pied-qr { width: 4cm; text-align: center; }
    .fiche-evaluation .qr-adresse { white-space: nowrap; }
    .fiche-evaluation .qr { width: 2.1cm; height: 2.1cm; }
    .fiche-evaluation .qr-legende { font-family: 'Helvetica', sans-serif; font-size: 6.5pt; color: #444; margin-top: 2pt; line-height: 1.25; }
