# EDGVM Plateforme : consignes pour les agents de code

Plateforme de gestion de l'École Doctorale Génie du Vivant et Modélisation (EDGVM, Université de Mahajanga).
Ce fichier est lu par Codex (`AGENTS.md`) et par Claude Code (via `CLAUDE.md`). Il fait foi pour tout le dépôt.

## Ce que fait la plateforme

1. **Doctorants** : dossier de chaque doctorant (identité, équipe d'accueil, thèse, encadrants, inscriptions annuelles).
2. **Actes administratifs** : attestation d'inscription, de réinscription, autres attestations ; PDF numérotés et vérifiables par QR code.
3. **Notifications** : informations aux doctorants et aux membres des équipes d'accueil, rappels de paiement, rappels d'échéance.
4. **Suivi** : reste à payer, niveau (D1, D2, D3), dérogations, avancement de la thèse, comités de suivi.
5. **API publique en lecture** pour le site vitrine (banque de thèses, annuaire des doctorants). Voir le skill `edgvm-api-publique`.

## Rôles

Trois rôles, pas d'autre sans accord de l'utilisateur :

| Rôle (valeur en base) | Qui | Voit et fait |
|---|---|---|
| `super_admin` | Direction et scolarité de l'École | Tout : doctorants, inscriptions, paiements, actes, notifications, réglages. |
| `membre_ead` | Membre d'une équipe d'accueil (enseignant, encadrant) | Les doctorants de son ou ses équipes d'accueil, leur avancement ; reçoit les informations de l'École. Pas les paiements détaillés, seulement « à jour / en retard ». |
| `doctorant` | Doctorant inscrit | Son propre dossier : inscriptions, reste à payer, actes téléchargeables, notifications, avancement. |

Chaque accès passe par une **Policy** Laravel. Un doctorant ne doit jamais pouvoir lire le dossier d'un autre : chaque nouvelle route a un test qui le vérifie.

## Stack

| Partie | Dossier | Technologies |
|---|---|---|
| API | `backend/` | PHP 8.3+, Laravel 13, MySQL, Sanctum (authentification SPA par cookie), Pest 5, Pint |
| Interface | `frontend/` | Nuxt 4 en SPA (`ssr: false`), Vue 3, TypeScript, Tailwind CSS v4, shadcn-vue (module `shadcn-nuxt`) |

- En production, l'interface est construite en fichiers statiques (`scripts/construire.sh`) et copiée dans `backend/public` ; Laravel la sert pour toute adresse qui n'est pas l'API (`InterfaceController`). Interface et API partagent donc le même domaine : la session Sanctum fonctionne sans CORS.
- Démarrage (jamais de page blanche, la liaison avec le serveur est lente) : squelette autonome `frontend/app/spa-loading-template.html`, visible avant l'application et sans attendre la feuille de style ; `/api/application` et `/api/moi` demandés dès la tête de page (`reponseAnticipee`). Un fichier de l'interface introuvable répond 404, relance la page une fois, puis affiche un message (seulement pour nos fichiers `/_nuxt/` : un script tiers bloqué, comme les statistiques que Cloudflare ajoute, relançait la page à chaque ouverture et effaçait l'application gardée sur l'appareil). Le déploiement garde 30 jours les fichiers `_nuxt` des versions précédentes : ne pas les effacer. Tout bloc qui charge des données a son squelette, jamais « Aucun... » pendant le chargement.
- Rapidité : `sw.js` (`frontend/service-worker.js`, rempli par `scripts/preparer-interface.mjs`) garde l'application sur l'appareil (jamais de réponse de l'API ni de document) et l'ouvre sans réseau ; une nouvelle version s'applique au changement de page suivant. Le compte retenu (`compteRetenu`, 12 h, effacé à la déconnexion) affiche l'interface pendant que `/api/moi` vérifie la session. Scripts et styles de démarrage compressés à la construction (`X.br.js`, demandés par leur nom au déploiement ; un nom en `.br` ne serait pas gardé par Cloudflare). Écrans de lecture : `useDonnees` (dernière réponse en mémoire, puis actualisation) ; formulaires préremplis : `useAsyncData`. Lectures préparées avant le clic (`utils/lectures.ts`, mémoire de l'onglet seulement, oubliées après tout enregistrement) : au clic et au démarrage (`auth.global.ts`), au survol d'un lien et au repos (`plugins/anticipation.client.ts`) ; la liste des lectures de chaque écran est dans `utils/ecrans.ts`, à compléter pour une nouvelle page ou un filtre par défaut changé (sinon la page marche, mais plus lentement). Plusieurs lectures en un appel : `GET /api/lot?u[]=` (`LotController`, 12 au plus, chaque adresse garde sa policy). Réponses de l'API compressées par `CompresserReponse`, sur l'en-tête `X-Compression` (le serveur frontal ne transmet pas Accept-Encoding). Réglages lus en une requête (`Reglage::valeur`). Une nouvelle adresse servie par Laravel s'ajoute à `SERVEUR` dans `service-worker.js`. Le déploiement demande ensuite chaque fichier de la nouvelle version par l'adresse publique : le cache Cloudflare de Johannesburg est rempli avant le premier visiteur (un fichier absent met 2 à 3 s à venir de France, 0,2 s s'il y est).
- Erreurs et liaison : `messageErreur` donne la cause en mots simples (hors ligne, délai dépassé, serveur injoignable, session expirée, fichier trop lourd, erreur du serveur), jamais un texte anglais de Laravel ; une lecture (GET) est abandonnée après 30 s, jamais un envoi. `BandeauReseau` (en haut) signale « Pas de connexion Internet » et « Connexion lente » (`useReseau`, réponse attendue depuis plus de 5 s) ; une lecture d'écran en échec (`useDonnees`) propose « Réessayer » ; au retour de la connexion, l'écran se relit (`plugins/reseau.client.ts`). Un même message d'erreur ne s'empile pas.
- En local, Nuxt redirige `/api` et `/sanctum` vers Laravel (`nitro.devProxy` dans `nuxt.config.ts`).
- Ne pas ajouter ni changer de dépendance (Composer ou npm) sans l'accord de l'utilisateur. Les dépendances déjà prévues sont listées dans les skills.
- Pas de SSR : la plateforme est privée (pas de SEO), et l'interface doit pouvoir être servie en fichiers statiques sur un hébergement mutualisé cPanel (o2switch), comme le site vitrine.

## Commandes

```bash
# API
cd backend
composer install && cp .env.example .env && php artisan key:generate
php artisan migrate --seed            # en local : comptes admin@, membre@, doctorant@edgvm.test (mot de passe « password »)
php artisan serve --no-reload         # http://localhost:8000 (plusieurs requêtes à la fois : PHP_CLI_SERVER_WORKERS=4 dans .env)
php artisan queue:work                # envoie les e-mails (notifications en file d'attente)
php artisan plateforme:creer-admin adresse@exemple.mg   # premier compte d'administration en production
php artisan test --compact            # tous les tests
php artisan test --compact --filter=NomDuTest
vendor/bin/pint --dirty               # formatage, avant chaque livraison

# Interface
cd frontend
npm install
npm run dev                           # http://localhost:3000 (API_LOCALE=http://localhost:8001 si l'API n'est pas sur 8000)
npx nuxi typecheck

# Construction pour la production (interface copiée dans backend/public)
scripts/construire.sh
```

## Règles de travail

- **Tester chaque changement.** Côté API : un test Pest (feature) par comportement, avec le cas qui marche, le cas refusé (mauvais rôle, autre doctorant) et le cas invalide. Lancer les tests concernés, puis toute la suite avant de dire que c'est fini.
- **Vérifier avant d'affirmer.** Ne pas écrire « ça marche » sans avoir lancé le test ou ouvert la page. Si un test échoue, le dire avec la sortie.
- **Pas de commit ni de push sans demande explicite.** Branche de travail plutôt que `master`.
- **Créer les fichiers avec `php artisan make:*`** (`--no-interaction`), puis les adapter.
- **Ne jamais committer** de `.env`, de jeton, de mot de passe, de données réelles de doctorants ou de fichiers déposés (`storage/`). Le dépôt GitHub est public.
- **Pas de fichier de documentation** non demandé.

## Conventions

### Langue et nommage

- Le métier se nomme **en français**, comme sur le site vitrine : `Doctorant`, `Inscription`, `Paiement`, `Acte`, `EquipeAccueil`, `estAJour()`, `resteAPayer()`. Les mots-clés techniques Laravel restent en anglais (`store`, `index`, `casts()`).
- Tables et colonnes en `snake_case` français : `doctorants`, `annees_universitaires`, `montant_du`, `date_soutenance`.
- Textes affichés et messages d'erreur en français, courts et directs. **Jamais de tiret cadratin ou demi-cadratin** (— ou –) dans les textes : virgule, deux-points ou parenthèses à la place.

### PHP / Laravel

- Accolades sur toutes les structures de contrôle ; types de retour et types de paramètres partout ; promotion de propriétés dans les constructeurs.
- PHPDoc plutôt que commentaires en ligne ; formes de tableaux (`array{...}`) quand c'est utile.
- Validation dans des **Form Requests** (règles en tableau + messages en français), jamais dans le contrôleur.
- Réponses via des **API Resources**. Listes paginées au format `{ "data": [...], "meta": {...} }`.
- Enums PHP pour les statuts et rôles (cas en `TitleCase`, valeurs en `snake_case`) : `RoleUtilisateur::SuperAdmin = 'super_admin'`.
- Relations Eloquent typées, chargement anticipé (`with()`) pour éviter les requêtes N+1. Pas de `DB::` quand Eloquent suffit.
- `casts()` en méthode. `config()` hors des fichiers de config, jamais `env()`.
- Traitements longs (envoi de notifications en masse, génération de PDF en lot) dans des jobs `ShouldQueue`.

### Modèle de données (référence)

À créer progressivement, une migration par table :

- `users` : compte de connexion, `role`, `telephone` (format E.164, `+261...`).
- `equipes_accueil` : `sigle`, `nom`. Le `sigle` est le même que sur le site vitrine.
- `membres_ead` (pivot `user` × `equipe_accueil`, avec la fonction : responsable, membre).
- `equipes_accueil` : `sigle` (identique au site vitrine), `nom`, `domaine`, `description` ; `programmes_doctoraux` (nom unique par équipe, `ordre`) ; `membres_equipe` (répertoire réutilisable, menu « Membres d'équipe » : personnes sans compte obligatoire, `nom`, `titre` (grade), `fonction` responsable, encadrant ou membre, spécialité, établissement, contacts ; `equipe_accueil_id` facultatif pour une personne extérieure ; e-mail unique ; import CSV avec vérification (personne reconnue par son e-mail, sinon par son nom), export Excel ou CSV ; une seule carte comme Évaluations et Séances : onglets avec compteurs par fonction et « Sans e-mail » (`compteurs.onglets`, comptés dans l'équipe et la recherche choisies ; `?fonction=`, `?email=sans`), puis la recherche et les équipes en boutons avec leur nombre (chaque équipe même vide, extérieurs ; un clic filtre la liste), tableau en colonnes quand la carte est large, en fiches sinon, bord jaune pour une personne sans e-mail, nom cliquable pour modifier ; « Changer d'équipe » pour une ou plusieurs personnes (`App\Actions\ChangerEquipeMembres`, `DialogueChangerEquipe`, aussi sur la fiche équipe : un responsable devient encadrant, les séances prévues et les accès du compte ne changent pas, l'administration en est avertie) ; actions sur plusieurs personnes cochées : équipe, fonction, grade, export, suppression ; suppression refusée si la personne est programmée dans une séance ; supprimer une équipe garde ses personnes). Les comptes qui voient les doctorants de l'équipe restent dans `equipe_accueil_user`.
- `doctorants` : `user_id`, `matricule` unique, identité, `equipe_accueil_id`, `est_boursier`, `visible_annuaire` (visible par défaut dans l'annuaire public ; désactivé à la demande du doctorant, comme l'annonce la politique de confidentialité du site), `statut` (`actif`, `suspendu`, `abandon`, `diplome`).
- `annees_universitaires` : `libelle` (« 2026-2027 »), `debut`, `fin`, `est_courante`.
- `inscriptions` : `doctorant` × `annee_universitaire`, `niveau` (`D1`, `D2`, `D3`), `type` (`premiere`, `reinscription`), `est_derogation` + `motif_derogation` + `decision_derogation`, `statut`.
- `types_frais` (paramètres) : catalogue des frais (droits d'inscription, tee-shirt, cotisation...), montant unique ou `montants_niveaux` (D1, D2, D3, dérogation), `obligatoire` (créé à chaque inscription), `delai_jours`, `visible_doctorants` (interrupteur « Afficher aux doctorants » dans Paramètres > Frais et tarifs, `types-frais.visibilite` : tarif montré dans « Mes paiements », `tarifs` de `doctorants.finances`, au montant du niveau du doctorant ; jamais un frais désactivé ; un frais sans montant fixé n'est donné qu'à l'administration).
- `frais_doctorants` : montant dû par un doctorant (`libelle`, `montant`, `montant_paye` recalculé, `echeance`, ajustement ou annulation avec motif).
- `paiements` : versement avec reçu `REC-{année}-{000001}`, `montant`, `reste_apres`, `date_paiement`, `mode` (`especes`, `virement`, `mobile_money`, `cheque`), `reference`, `saisi_par`, annulation avec motif ; `paiement_frais` répartit un versement entre les frais.
- `declarations_versements` : reçu de banque envoyé par un doctorant (`frais` choisis ou `autre_motif`, `montant`, `date_versement`, `mode`, `reference`, justificatif sur le disque privé, `statut` `en_attente` / `validee` / `refusee` / `annulee`, `motif_refus`, `paiement_id`). Ce n'est pas un paiement tant que la scolarité ne l'a pas validé.
- `theses` : `doctorant_id`, `titre`, `resume`, `mots_cles`, `statut` (`en_cours`, `soutenue`), `date_soutenance`, `pdf` ; `these_encadrants` (directeur, codirecteur) ; `jury_membres`.
- `suivis` : étapes d'avancement (comité de suivi, séminaire, publication, rapport annuel) avec date, avis et pièce jointe.
- `actes` : `type`, `numero` unique (`EDGVM/2026/000123`), `doctorant_id`, `inscription_id`, `code_verification`, `fichier`, `delivre_par`, `delivre_le`, `annule_le`.
- `notifications` (table Laravel) + `diffusions` (e-mail de l'École à un groupe, voir « Messages de l'École »).

Règles métier :

- **Montants en ariary (MGA), entiers** (`unsignedBigInteger`), jamais de flottant. Affichage `1 250 000 Ar`.
- **Reste à payer** = somme des frais non annulés moins leur payé (`App\Support\SituationFinanciere`). Calculé, jamais saisi. Un frais en retard = impayé dont l'échéance est passée.
- **Niveau** : D1 à D3 en durée normale. Au delà, l'inscription est une **dérogation** : elle exige un motif et une décision enregistrée avant de pouvoir délivrer une attestation.
- Les paiements sont **saisis par la scolarité** (`super_admin`) via `App\Actions\EnregistrerPaiement` (répartition automatique par échéance, ou donnée ; jamais plus que le reste). Un paiement ne se supprime pas : `AnnulerPaiement`. Pas de paiement en ligne pour l'instant ; garder le code prêt à recevoir un mode `mobile_money` automatique plus tard.
- **Reçus envoyés par les doctorants** (`DeclarationVersementController`, `/api/declarations-versements`) : « Envoyer un reçu » dans « Mes paiements » (`VersementFormulaire`, exemple annoté `SpecimenRecu` ; seulement ce qui est payé, la photo, le montant, la date et la référence : `numero_recu` et `nom_payeur` se lisent sur le reçu, ils sont facultatifs et ne sont plus demandés ; « Qu'avez-vous payé ? » est toujours une liste à cocher, les frais de l'École qui ont un tarif (« Droits d'inscription » d'abord), « Déjà payé » pour ceux qui sont réglés, puis « Autres » : le champ libre n'apparaît qu'en le cochant, et sert aussi aux frais sans montant fixé), « En cours de vérification » jusqu'à la réponse de la scolarité, sans effet sur le reste à payer. Paiements > « Reçus à vérifier » (`VersementsDeclares`, pastille `useVersements`) : « Vérifier et valider » ouvre `DialogueVerifierVersement` (reçu en grand dans `VisionneuseRecu`, données déclarées, frais réglés précochés) et crée le paiement (`ValiderDeclarationVersement`, qui reprend le justificatif) ; un tarif ou un motif payé mais absent du dossier (`nouveaux_frais`) y est ajouté dans la même transaction, au tarif du doctorant, et l'inscription suivante le reprend sans le demander deux fois ; « Refuser » exige un motif (`DeclarationVersementRefusee`), le doctorant corrige et renvoie (`remplace`). E-mails : à l'envoi d'un reçu, un seul à l'adresse de contact de l'École (`ecole.contact_email`, sinon aux comptes d'administration ; « Répondre » écrit au doctorant) et une confirmation au doctorant (`DeclarationVersementEnvoyee`, e-mail seul) ; à la validation (`PaiementRecu`, `declare`) et au refus, au doctorant. Même numéro ou même référence déjà connus : avertissement (`doublons`). Le doctorant annule un envoi non traité ; un membre d'équipe n'y a pas accès.
- Les frais obligatoires sont créés à l'inscription (`AppliquerFraisInscription`) ; un nouveau tarif ne change pas les montants déjà dus. Un membre d'équipe ne voit que le statut de paiement, jamais les montants.
- Un acte délivré ne se modifie pas : on l'annule (`annule_le`) et on en délivre un nouveau. La vérification publique par QR code indique « valide » ou « annulé ».

### Interface

- shadcn-vue + Tailwind v4, couleurs du logo EDGVM : vert forêt `#14563F` (`brand-800`), vert `#267058` (`brand-600`), vert clair `#55B66F` (`leaf-400`), jaune or `#C2B24A`, jaune vif `#F6D94C` (`sun-300`). Police unique : Open Sans.
- Style sobre et « humain » : pas de décor superflu (filets, motifs, dégradés, effets), pas de textes longs. L'utilisateur a déjà refusé un rendu jugé « trop IA ».
- Mobile d'abord : menu en bas de l'écran sur mobile + menu hamburger toujours présent (administration et membres d'équipe).
- Taille adaptée à l'écran, pour toute la plateforme : tout est en rem et la taille de base suit la fenêtre (`html` dans `main.css`, recopié dans `spa-loading-template.html`, lui aussi en rem) : 16 px sur téléphone et tablette, 14,4 px sur un portable de 12 à 14 pouces (largeur et hauteur de la fenêtre), 16 px en 1920 x 1080, jusqu'à 20 px sur un grand écran. Ne pas écrire de tailles en px dans l'interface (sauf filets de 1 px), sinon elles ne suivent pas.
- Notifications toast en **bas à droite**. Squelettes de chargement cohérents avec la page attendue.
- Espace doctorant : simple comme une application Google (Material), **sans hamburger, et sans menu latéral sur l'accueil** (ses cartes servent de menu). Les autres pages ont un menu à gauche à partir de `lg` (`AppMenuLateral`, rempli par `useNavigation`, champ `image` pour l'icône). Cartes plates et compactes : contour fin, ni ombre ni effet 3D (déjà refusés par l'utilisateur, comme les grandes cartes). Les icônes réalistes des pages (`AppIcone`) et des fichiers (`AppFichier`) sont voulues ; les autres sont au trait. Bords de couleur : `bord-gauche` seulement pour ce qui demande attention (`etat-attention`, jaune) ou pose problème (`etat-alerte`, rouge) ; **pas de bord vert à gauche**, ni sur les cartes ni dans les menus (refusé par l'utilisateur), `bord-bas` pour les menus de l'accueil, filet à droite entre les repères. Le thème est dans `assets/css/espace-app.css`, actif seulement sous la classe `espace-app` posée sur `<html>` pour un doctorant.
  - Briques réutilisables dans `components/app/` : `AppIcone` (icône réaliste de la page, avec le jour d'une séance), `AppPastille`, `AppGroupe` et `AppLigne` (listes groupées, titre avec son icône au trait : champ `icone`), `AppSegments` (onglets soulignés avec une icône au trait, champ `icone` ; `boutons` pour un réglage), `AppCartePass`, `AppFichier`, `AppTitre`, `AppVide`. Les écrans sont dans `components/doctorant/` ; les pages choisissent la vue selon le rôle (administration et membres : `ListeSeances`, `ListeActes`, `FicheDoctorant` ; « Mon compte » est le même pour tous : `FicheCompte`).
  - Accueil (`AccueilDoctorant`, un seul appel `GET /api/mon-espace`) : identité, « À suivre » (retard, séance, demandes, reçus en vérification), une carte par menu, puis « Ma thèse » sous les menus (sujet et étapes D1, D2, D3, soutenance ; affichée seulement quand la hauteur de l'écran le permet, `.accueil-these`). **Il tient dans l'écran sans défilement**, du téléphone au très grand écran : grille `.accueil` et requêtes sur la hauteur dans `espace-app.css`, à revérifier après toute modification. Les tailles sont en rem et la taille de base suit la largeur de l'écran. Navigation : barre en bas et bouton de retour (`AppRetour`) à côté du titre sur mobile et tablette ; menu à gauche sur ordinateur, où seul le retour d'une fiche vers sa liste reste. Toutes les pages ont la même largeur que la barre du haut (`max-w-[100rem]`) : remplir la largeur avec des colonnes, réglées sur la place restante à côté du menu (`@2xl/page:`, `@4xl/page:`, `@6xl/page:`, conteneur `page` posé par la mise en page) et non sur l'écran (`lg:`, `xl:`). Dossier complet sur `/mon-dossier` (`DoctorantDossier` : résumé sur toute la largeur avec contact, niveau, année et statut, puis volets dans `?volet=`, eux aussi en pleine largeur ; sujet de thèse jamais dans une colonne étroite, les titres sont longs, équipe et encadrants dessous ; contact complet dans « Identité »). Les dialogues s'ouvrent en feuille depuis le bas sous 640 px.
  - « Mes actes » (`DoctorantActes`) : actes délivrés et demandes de documents, en deux colonnes à partir de `@4xl/page`, en onglets en dessous (`/actes?onglet=demandes`, adresse aussi utilisée par les notifications). Suivi des demandes dans `DoctorantDemandes`, formulaire dans `DoctorantDemandeFormulaire`. Tableaux en une seule carte : `bandeau-app` pour les groupes, bordures entre les lignes et les colonnes.
  - « Mes paiements » (`DoctorantPaiements`) : résumé sur toute la largeur (reste en grand, total, payé, en vérification), puis onglets (`DoctorantFrais` et `DoctorantTarifs`, versements, graphiques) et l'aide « Comment payer ? » à côté, séparée par un filet. Tableaux avec filets entre lignes et colonnes : classes `tableau-app`, `tableau-ligne`, `tableau-cellule` (largeurs dans `--colonnes`), en fiches quand la place manque ; titres `titre-section`. Un tarif identique à tous les niveaux n'est écrit qu'une fois.
  - « Mes séances » (`DoctorantSeances`) : son prochain passage en grand (`DoctorantSeanceCarte`, aussi en tête de la fiche `DoctorantSeance`), puis ses autres passages et les soutenances annoncées en tableaux, état dans `DoctorantSeanceEtat` (annulée, délai, résultat). Pour un doctorant seulement, `GET /api/seances` donne les `passages` qu'il peut voir (`Seance::passagesVisiblesPour`). Blocs partagés entre ces pages : `AppReperes` (repères séparés par des filets au bas d'une carte) et `AppAide` (étapes numérotées à côté du contenu).
  - Administration : « Actes délivrés » (`ListeActes`, onglets par état, tableau groupé par mois) et « Demandes » (`pages/demandes.vue`, colonnes doctorant, document, suivi, actions ; recherche `?recherche=`) reprennent ces briques (`carte-app`, `bandeau-app`, `bord-gauche`, `AppSegments`), avec l'icône réaliste dans `EnTetePage` (`icone`). Étapes d'une demande : `EtapesDemande`, partagé avec l'espace doctorant. Délivrer un acte depuis une demande se confirme.
  - Toute page d'administration a son icône réaliste (`EnTetePage` `icone`, dessins dans `AppIcone`) ; une nouvelle page reprend une icône existante ou en ajoute une. Membres d'équipe : e-mail manquant ajouté dans la liste (`AjoutEmailMembre`). Fiche d'un doctorant (`FicheDoctorant`) : résumé en tête (identité, actions, repères équipe, inscription, direction, reste à payer), puis volets dans `?volet=` (`these`, `paiements`, `evaluations`, `actes`, `pieces`, `identite`), tous montés (`v-show`) ; les anciens liens `?section=paiements` et `?pieces=1` ouvrent le volet. Doctorants (`pages/doctorants/index.vue`) : cartes de compteurs en tête (tous les dossiers, D1, D2, D3, dérogation, `/api/doctorants/compteurs` ; un clic filtre le niveau, voulu par l'utilisateur à la place d'onglets), puis une seule carte avec les filtres, sélection avec « Cartes de doctorat » et « Fiches d'évaluation » en boutons directs (pas dans un menu), tableau en colonnes (contact à partir de `@6xl/liste`), en fiches sinon ; pour l'administration, bord rouge si le paiement est en retard, jaune si la décision de dérogation manque. Équipes d'accueil (`pages/equipes`) : une seule carte (onglet « Sans responsable » pour l'administration, recherche dans l'adresse, tableau en colonnes, en fiches sinon) ; fiche d'une équipe : doctorants par niveau en repères dans une carte, bord jaune pour une équipe sans responsable ou une personne sans e-mail (administration seulement).
  - Guide de bienvenue en bulles (`GuideBienvenue`, cibles repérées par `data-guide`), lancé seul une fois (`users.guide_vu_le`, `POST /api/moi/guide`), « Revoir le guide » sur l'accueil et dans « Mon compte » (`/?guide=1`).

### Notifications

Canaux : plateforme (base de données), e-mail, SMS, WhatsApp. Voir le skill `edgvm-notifications`.
Cloche (`ClocheNotifications`) : « Nouvelles » d'abord (une coche marque comme lue sans ouvrir, « Tout marquer comme lu »), puis « Déjà lues » en gris, quatre puis le reste sur demande ; « Tout est lu » quand il n'y a rien de neuf ; une même annonce reçue plusieurs fois n'a qu'une ligne.
Les numéros sont en E.164. SMS et WhatsApp passent par des canaux maison derrière une interface, avec un pilote `log` en local et dans les tests (aucun envoi réel hors production).

E-mails : toute notification part de `App\Support\Courriel::message()` (objet suivi de « EDGVM », titre, réponse vers le contact de l'École) et du gabarit `resources/views/vendor/mail` (logos, coordonnées, version texte). Les coordonnées viennent de Paramètres > Application (`ecole.contact_email`, `ecole.contact_telephone`, `ecole.adresse`, `ecole.site`) : jamais en dur. Un e-mail donne les faits précis (date, heure, lieu, montant, échéance) et une seule action.

## Messages de l'École (menu « E-mails et SMS »)

- Canal d'un message (`CanalDiffusion` : `email`, `sms`, `les_deux`) : objet et texte pour l'e-mail, `texte_sms` pour le SMS. Suivi à part par personne (`diffusion_destinataires.statut` et `statut_sms`, null : pas d'envoi par ce canal). `App\Jobs\EnvoyerSmsDiffusion` n'essaie qu'une fois (chaque SMS est payant) ; « Relancer les échecs » couvre les deux canaux. Solde vérifié avant l'envoi : insuffisant, rien ne part.
- SMS par mAPI (https://mapi.mg) : `SMS_PILOTE=mapi` et `MAPI_CLE` dans le `.env` du serveur seulement (jamais dans l'interface, le code ni le journal) ; sans clé, les SMS sont indisponibles en production et simulés en local (`App\Support\Sms`). Interface `EnvoiSms`, pilotes `SmsMapi` et `SmsJournal`, refus expliqué par `SmsImpossible`. Mobiles malgaches seulement (`Telephone::mobile`).
- Texte d'un SMS : `App\Support\TexteSms` (recopié dans `frontend/app/utils/sms.ts` pour le compteur : garder les deux identiques) signe « EDGVM : » et remplace les caractères qui doublent le prix (ê, ç, ’). Jamais de montant ni de lien.
- SMS automatiques (Paramètres > SMS, `Sms::AUTOMATIQUES`, réglages `sms.auto.*`, tous éteints au départ) : une notification en propose un avec `cleSms()` et `toSms()` ; le canal `CanalSms` ne bloque ni ne réessaie.

- `super_admin` écrit un e-mail (`DiffusionController`, pages `/messages`, `/messages/ecrire`, `/messages/{id}`) : « En lien avec » (`SujetDiffusion` ; pour une séance, date, heure et lieu ajoutés), objet, texte (`EditeurTexte courriel`, liens http, https et mailto gardés par `NettoyeurHtml::nettoyer(..., liens: true)`), 5 pièces jointes au plus et 10 Mo en tout (`diffusion_pieces`, disque privé, `/telechargements/diffusions/pieces/{id}`).
- Personnes choisies une à une (`CibleDiffusion::Personnes`, colonne `diffusions.personnes` : « doctorant:12 » (candidats compris), « membre:5 », « adresse:nom@exemple.mg », « numero:+261341234567 ») : recherche `GET /api/diffusions/personnes`, composant `ChoixPersonnes`, 200 au plus, coordonnées relues à l'envoi. « Envoyer un e-mail » sur la fiche d'un doctorant ou d'un candidat ouvre `/messages/ecrire?doctorant={uuid}`, déjà adressé à lui ; même chose depuis « Membres d'équipe » (menu d'une ligne ou membres cochés : `?membres=1,2,3`). Fiche d'une équipe : « Envoyer un e-mail » à toute l'équipe, à ses doctorants ou à ses membres (`?equipe={id}&cible=`). Fiche d'une séance : « E-mail » à tous les participants, aux doctorants programmés ou aux intervenants, ou aux passages cochés (`?seance={id}&qui=&passages=`), e-mail lié à la séance. 200 personnes choisies au plus.
- Destinataires (`CibleDiffusion` : doctorants, membres, les deux), filtres équipe et niveau : `App\Support\DestinatairesDiffusion` (doctorants actifs au compte actif ; répertoire `membres_equipe` avec e-mail, plus les comptes `membre_ead` absents du répertoire ; une adresse reçoit un seul e-mail). Le nombre de personnes et celles sans adresse s'affichent avant l'envoi.
- Brouillon modifiable (POST multipart, `pieces_gardees`), essai à sa seule adresse, envoi confirmé et une seule fois (verrou, 409 ensuite) : `diffusion_destinataires` garde nom et adresse du jour, cloche aussitôt pour les comptes, puis `App\Jobs\EnvoyerDiffusion` envoie un e-mail toutes les 3 secondes (relancé, il n'écrit jamais deux fois) et note envoyé ou échec ; « Relancer les échecs ». Un e-mail envoyé ne se modifie plus ; « Réutiliser » (`diffusions.dupliquer`) le reprend dans un nouveau brouillon avec ses pièces. Liste `/messages` : cases à cocher, suppression d'un ou plusieurs e-mails, brouillons ou envoyés (`diffusions.supprimer`, pièces et suivi effacés).
- Un destinataire avec un compte lit le message et ses pièces sur `/messages/{id}` (`DiffusionPolicy`) ; jamais un brouillon, jamais le message d'un autre.
- Menu : la section « Administration » est repliée dans un seul bouton (`SECTIONS_REPLIABLES` dans `useNavigation`, état gardé dans le navigateur, ouverte seule sur une de ses pages).

## Créer mon accès (activation par code)

- Page publique `/creer-mon-acces` (lien depuis la connexion). Un doctorant ou membre d'équipe déjà enregistré, actif et jamais connecté saisit son e-mail ou son numéro : code à 4 chiffres par e-mail ou par WhatsApp (`CodeActivation`, envoyé sans file d'attente), puis mot de passe, puis connexion (`ActivationCompteController`).
- `codes_verification` : code haché, 10 minutes, 5 essais, 5 envois, 60 s entre deux envois ; après vérification, jeton à usage unique de 15 minutes pour choisir le mot de passe. Routes `api/activation/*` limitées en débit.
- Refusés : compte inconnu, désactivé, administration, candidat (compte inactif), numéro partagé par plusieurs comptes. Déjà connecté une fois : réponse 409 `deja_active` (« Mot de passe oublié »).
- WhatsApp : canal `App\Notifications\Canaux\CanalWhatsApp`, interface `EnvoiWhatsApp`, pilotes `WhatsAppJournal` (`log`, défaut) et `WhatsAppMeta` (API Cloud, modèle validé `WHATSAPP_MODELE_CODE`).

## Candidats

- Un candidat est un dossier `doctorants` au statut `candidat` : numéro provisoire `CAND-AAAA-NNNN`, compte inactif (pas d'accès), ni inscription ni frais, absent des listes de doctorants et des paiements. Menu « Candidats » (`CandidatController` : liste par état, compteurs). Fiche : `FicheCandidat` (résumé avec les quatre étapes : candidature, présentation, décision, admission ; projet de thèse ; identité et contact), et `CarteCandidature` (présentations, prochaine action de la scolarité en tête), aussi sur la fiche d'un doctorant admis pour l'historique.
- Il présente son projet lors d'une séance de type `presentation_projet` (seuls les candidats y sont programmés ; la règle de paiement ne s'applique pas). Décision du jury par passage (`passages.decision` : `admis`, `ajourne`, `non_admis`), recopiée dans `doctorants.decision_candidature`. Un non admis ne peut plus être programmé ; un ajourné, oui.
- `App\Actions\AdmettreCandidat` (fiche du candidat, ou « Admettre » dans Évaluations > Candidats) : statut actif et vrai matricule, inscription D1 de l'année en cours avec ses droits, attestation d'admission (modèle `admission-doctorat`) et fiche d'évaluation pour candidature (modèle `fiche-evaluation-candidature`, examinateurs : le jury du passage, à défaut ses modérateurs ; « Décision des examinateurs » tirée de l'évaluation du projet et des remarques du jury) délivrées, signées par le directeur (signature et cachet des réglages des actes), compte activé et lien d'accès, `AdmissionPrononcee` (e-mail avec ces deux actes en pièces jointes ; les documents de l'École cochés « admission » sont seulement cités, à télécharger dans le menu « Documents »).
- La page d'une séance ne traite que la séance (programme, horaires, modérateurs et jury, convocations, fiches d'évaluation des séminaires) : pour une présentation de projet, fiche de candidature, évaluation, admission, information et renvoi se font sur la fiche du candidat et dans Évaluations (plus de routes `seances.admettre` ni `seances.informer`).
- « Informer » envoie `DecisionCandidature` (e-mail seul) aux ajournés et non admis pas encore informés.
- Page Évaluations : trois cartes en tête (« Doctorants », « Candidats », « Soutenances », chacune avec son nombre « à traiter »), puis une seule carte par volet : onglets avec compteurs (`OngletsCompteurs`), sélection ou filtres, tableau en colonnes quand la carte est large (conteneur `liste`), en fiches sinon ; bord jaune pour un résultat modifié depuis l'envoi ou une soutenance sans jury, rouge pour une suite en retard. « Doctorants » (PV : à notifier, notifiés, suites) / « Candidats » (`evaluations.candidatures`, `suivi` = `a_evaluer`, `a_traiter`, `envoyees`). « Renvoyer » (`evaluations.candidatures.renvoyer`, `Passage::renvoi()`) renvoie à tout moment la décision à un ajourné ou non admis déjà informé, ou l'e-mail d'admission (`RenvoyerAdmission` : actes valides, fiche d'évaluation délivrée si elle manque, acte périmé (`Acte::estPerime()` : modèle, examinateurs, signature ou cachet changés) annulé et remplacé, documents de l'École, reste des droits ; nouveau lien d'accès seulement s'il ne s'est jamais connecté et que le précédent a expiré, sinon l'e-mail renvoie au lien déjà reçu).
- Résultat d'une évaluation de doctorant (« Notifier » dans Évaluations > Doctorants) : `App\Actions\DelivrerActesEvaluation` délivre la fiche d'évaluation rédigée (modèle `fiche-evaluation-doctorant`, tirée du PV, jamais les remarques réservées à l'École) et, si « Admis : oui » avec l'inscription de l'année suivante, la lettre d'admission (modèle `admission-niveau-superieur`), signées par le directeur. `ResultatEvaluation` et `ResultatEvaluationDirecteur` les joignent (la grille du PV seulement si le modèle de fiche est désactivé). Les actes gardent `proces_verbal_id` dans `donnees` : un nouvel envoi reprend les mêmes actes, ou les annule et les remplace si le PV, le modèle ou la signature ont changé.
- Documents communs de l'École (`documents_ecole`, Paramètres > Documents) : page `/documents` (menu « Documents ») pour les doctorants et les membres d'équipe, seulement les documents visibles. Jamais joints aux e-mails : les e-mails les citent et renvoient à cette page. Les documents individuels (actes) restent dans « Mes actes ».
- Tests : `phpunit.xml` force la base en mémoire (`<env>` et `<server>`) ; ne jamais lancer les tests avec une vraie base.

## Réglages de l'application

- `App\Support\ReglagesApplication` (table `reglages`, Paramètres > Application) : nom et sous-titre de la plateforme, École (nom, université, ministère, arrêté d'habilitation, description), directeur (`actes.signataire_nom`, `actes.signataire_grade`, `actes.signataire_titre`, partagés avec les actes), logos (`actes.logo_droite` EDGVM, `actes.logo_gauche` Université, servis publiquement par `/marque/{cle}`), indexation, maintenance, apparence.
- Tout document généré (actes, reçus, carte de doctorat) lit ces réglages : ne jamais écrire en dur le nom de l'École, de l'Université ou du directeur.
- Carte de doctorat (`App\Support\CarteDoctorat`, vue `cartes/carte.blade.php`, 17 x 10 cm, administration seulement ; par défaut planche A4 de deux cartes en taille réelle avec repères de découpe, `?format=carte` pour une carte par page) : blocs placés en centimètres, identité dans la présentation la plus grande qui tient à côté de la photo (`PRESENTATIONS`) ; revérifier le rendu avec un nom et une adresse longs après toute modification. QR code sous le N° d'inscription vers `/verifier/carte/{code}` (`doctorants.code_carte`, créé à la première carte, jamais l'UUID qui est public) : « Carte valide » (inscription de l'année en cours validée), « Inscription non confirmée », « Doctorat terminé » ou « Carte non valide », avec le nom et le numéro ; jamais le niveau, la naissance, l'adresse ni la raison d'un refus.
- `GET /api/application` (sans connexion) donne ce que l'interface lit au démarrage (`useApplication`, plugin `application.client.ts`).
- Maintenance : middleware `ModeMaintenance` sur l'API connectée ; seul `super_admin` passe, les autres reçoivent 503 `{ message, maintenance: true }`.
- `robots.txt` est servi par Laravel (fermé par défaut) ; ne pas remettre de fichier statique dans `public/`.
- Mode sombre : variables CSS inversées sous `.dark` dans `main.css` ; la couleur principale (`brand`) est posée par `useApplication` selon la palette choisie.

## Séances de communication

- `seances` (séminaire doctoral, état d'avancement, autre) : date, heure de début, durée d'un passage, pause, lieu, `exige_paiement_solde`, statut `brouillon` / `publiee` / `annulee`.
- Liste des séances (`ListeSeances`) : onglets avec compteurs (`OngletsCompteurs`) « À venir », « Sans passage » et « À convoquer » (administration seulement, `GET /api/seances?etat=sans_passage|a_convoquer`, compteurs dans `compteurs`), « Passées » ; types en boutons d'un clic ; tableau groupé par mois, programme PDF sur chaque ligne qui a des passages, « Modifier » (`DialogueSeance`) et « Supprimer » pour l'administration. `DialogueFinSeance` (liste et fiche) supprime une séance jamais convoquée ; une fois les convocations parties, elle s'annule et reste visible. Séance à venir sans passage : bord jaune.
- `passages` : un doctorant par créneau (`debut`, `fin`, heures locales sans fuseau), unique par séance ; `intervenants_passage` : personnes des équipes (`membres_equipe`) avec le rôle `moderateur` (seul rôle proposé hors soutenance, `RoleIntervenant::pour()` ; ses modérateurs évaluent le passage ; le rôle `jury` des anciennes affectations reste lu, `RoleIntervenant::lisibles()`). Dialogue `DialogueIntervenants` : disponibles d'abord, puis déjà modérateurs, puis occupés. Pour une soutenance : composition du jury à gauche (choisir un rôle, retirer un membre sans fermer), personnes à droite ; filtre « Extérieurs » (`equipe=exterieurs` dans `seances.disponibilites`), proposé seul pour un rapporteur externe.
- Modérateur ou jury absent de la liste : saisie libre (grade, nom complet, e-mail, équipe) dans `SeanceController::affecter` (`nouveau`) ; la personne est ajoutée à `membres_equipe` (fonction `membre`), ou reprise si son e-mail existe déjà. Rien n'est créé si l'affectation est refusée.
- `App\Support\Disponibilites` : une personne ou un doctorant ne peut pas être à deux passages qui se chevauchent (toutes séances non annulées). Toute affectation, modification d'horaire ou replanification passe par ce contrôle ; en cas de conflit, rien n'est enregistré.
- Paiement : si `exige_paiement_solde`, un doctorant dont le reste à payer est supérieur à 0 ne peut pas être programmé (`Seance::raisonInadmissible`).
- Convocations (`SeanceController::convoquer`) : `ConvocationPassage` au doctorant (cloche et e-mail), `ConvocationIntervenant` à chaque modérateur ou jury (e-mail ; cloche aussi si un compte a la même adresse).
- Fiche de programme (`App\Support\ProgrammeSeance`, vue `seances/programme.blade.php`, route `/telechargements/seances/{id}/programme.{pdf|xlsx}`, `SeancePolicy::programme`) : PDF A4 paysage et Excel tirés des passages placés. Administration : programme complet ; membre d'équipe : extrait limité à `Seance::passagesVisiblesPour()` ; jamais un doctorant. « Programme provisoire » tant que la séance est en brouillon. Colonne « Modération » seulement (le jury n'y figure pas), « Jury » pour une soutenance ; « À désigner » quand personne n'est affecté. Modérateurs (ou jury) un par ligne, avec un tiret dès qu'il y en a plusieurs et le grade abrégé (« Pr Tit. »), dans le PDF et l'Excel ; QR code en haut à droite et près de la signature (demandés par l'utilisateur). Le PDF prend la présentation la plus aérée qui tient sur une page (`PRESENTATIONS` : `aere`, `serre`, `dense`, une quinzaine de passages avec de longs titres) ; au-delà, dix passages par feuille (`PAR_FEUILLE`), même avec quatre modérateurs par passage.
  QR code (`App\Support\CodeQr`, commun aux documents) vers la page publique `/verifier/programme/{code}?v={empreinte}` : `seances.code_verification` est créé à la première fiche ; l'empreinte couvre date, lieu, passages, sujets saisis, modérateurs et jury. La page dit « à jour », « modifié », « provisoire » ou « annulée », avec horaires, initiales et équipe : jamais les noms. Pages de vérification : gabarit `verification/gabarit.blade.php`.
- Modes d'envoi : `intelligent` (par défaut : jamais convoqués, ou modifiés depuis l'envoi d'après `passages.convocation_empreinte`), `tous`, `passages` (un ou plusieurs). Un modérateur ou jury reçoit toujours la liste complète de ses passages dans la séance.

## Soutenances de thèse

- Une soutenance est une séance de type `soutenance` (planning, chevauchements, convocations des séances). Jury : rôles `president`, `rapporteur_interne`, `rapporteur_externe`, `rapporteur` (sans précision), `examinateur`, `directeur`, `co_directeur`, `co_encadrant` (`RoleIntervenant::pour()` ; modérateur et jury restent réservés aux autres séances).
- Parcours avant la soutenance, sur la fiche du doctorant (`DossierTheseController`, `PUT /api/doctorants/{id}/these`, ordre vérifié par `DossierTheseRequest`) : dépôt du livre (`livre_depose_le`), commission de lecture (`lecture_le`, `lecture_corrections` `aucune` / `mineures` / `majeures`, `lecture_observation`), validation des corrections (`corrections_validees_le`), dépôt du livre final (`livre_final_depose_le`). La commission de lecture n'est pas une séance.
- Le doctorant dépose son livre à la scolarité ; la scolarité pointe le dépôt, choisit les membres de la commission de lecture (`commission_lecture`, pivot doctorant × `membres_equipe`, saisie libre possible) et les informe (`CommissionLectureController::informer`, `TransmissionLivreCommission` par e-mail, cloche si un compte a la même adresse ; `informe_le` ; par défaut seuls les non informés). La commission rend son avis (corrections), que la scolarité enregistre.
- Programmation refusée sans livre final déposé ou si la thèse est déjà soutenue.
- « Annoncer » (`SoutenanceController::annoncer`, `seances.annoncee_le`) : `AnnonceSoutenance` (cloche et e-mail, un toutes les 3 secondes, avec l'avis de soutenance signé en PDF s'il est complet) à tous les doctorants actifs au compte actif ; la soutenance annoncée devient visible par tous les doctorants et membres d'équipe (sans matricule), avec l'avis signé à ouvrir sur la page de la séance (`soutenances.avis-public`, `avis_url`).
- Avis de soutenance (`App\Support\AvisSoutenance`, vue `seances/avis-soutenance.blade.php`, `/telechargements/avis-soutenance.pdf?passages[]=&signature=1`, administration seulement) : PDF A4, une page par doctorant, 50 au plus ; fenêtre `DialogueAvisSoutenance` (page Séances, fiche séance, fiche du doctorant). Titre, lieu et président du jury exigés (`manques()`) ; `passages.specialite` facultative ; directeur, co-directeur et co-encadrant du dossier ajoutés s'ils ne sont pas affectés. « Provisoire » et jamais signé tant que la soutenance n'est ni convoquée ni annoncée. Mise en page à l'identique du modèle officiel de l'École (Times, titre en majuscules bleues dans un cadre, cachet large), demandée par l'utilisateur : ne pas la redessiner, seul le QR code s'y ajoute. Chaque avis prend la présentation la plus aérée qui tient sur une page (`PRESENTATIONS`) : revérifier le rendu après toute modification. QR code vers `/verifier/soutenance/{code}/{passage}?v={empreinte}` : « à jour », « modifié », « provisoire » ou « annulée », avec le nom, le titre, la date et le lieu actuels (une soutenance est publique).
- Résultat (mention, remarques du jury dans `decision_observation`, PV signé `pv_soutenance_*`, disque privé, administration seulement) : saisi dans Évaluations > Soutenances (`evaluations.soutenances`, `SoutenancesEvaluations`, `DialogueResultatSoutenance`), à partir du jour de la soutenance ; jamais sur la fiche de la séance. Un passage évalué ne se retire plus.
- Actes (`GabaritActe::exigenceThese`) : un modèle qui cite `date_commission_lecture`, `corrections_demandees` ou `date_validation_corrections` exige la commission passée et les corrections validées (attestation de correction, délivrable avant la soutenance) ; un modèle qui cite `date_soutenance`, `mention_soutenance`, `jury_soutenance`... exige une thèse soutenue (attestation de soutenance).
- Rappel `theses:rappels-livre` (chaque jour, 08:15) : `RappelDepotLivre` aux doctorants en dérogation sans livre, au plus une fois par semaine (`RappelerDepotLivre`, aussi depuis la fiche).

## Sécurité

- Cloudflare Turnstile (`App\Support\Turnstile`, middleware `VerifierTurnstile:formulaire`, composant `ProtectionTurnstile`) : connexion, « Créer mon accès », mot de passe oublié et réinitialisation. Inactif tant que `TURNSTILE_CLE_SITE` et `TURNSTILE_CLE_SECRETE` sont vides ; la clé publique arrive à l'interface par `GET /api/application`, la clé secrète reste sur le serveur. Jamais sur les pages de consultation.
- Politique de contenu (`PolitiqueContenu`, `EnTetesSecurite`) : pas de script en ligne ni d'attribut `onclick` (les scripts de `app.html` sont reconnus par leur empreinte, calculée à chaque réponse) ; un service extérieur s'ajoute à cette classe. Les appareils gardent la page avec ses en-têtes : autoriser un service avant de l'utiliser. `CSP_MODE=observer` signale sans bloquer.
- Débit : limites nommées dans `AppServiceProvider::limiterDebits()`, larges par adresse IP (un campus partage la même), strictes par compte. Un nouveau formulaire public a sa limite.
- `JournalSecurite::noter()` (canal `securite`, 90 jours) pour les connexions, refus et changements sensibles : jamais de mot de passe, de code ni de jeton, e-mail masqué.
- Désactiver un compte, changer son rôle ou son mot de passe ferme ses sessions (`SessionsCompte`).

## Changement d'adresse et Cloudflare

- Un ancien domaine déclaré dans `ANCIENNES_ADRESSES` renvoie ses pages vers `APP_URL` (`AncienneAdresse`, 302 jamais gardée). Restent servis sur l'ancien : l'application Android (agent « EDGVM-App », adresse fixée dans l'APK), l'API et les téléchargements. L'interface gardée sur l'appareil ne passe pas par le serveur : elle suit `nouvelle_adresse` de `GET /api/application`.
- L'ancien domaine doit rester dans `SANCTUM_STATEFUL_DOMAINS`, `CORS_ORIGINES_AUTORISEES` et `TURNSTILE_HOTES` tant que des APK l'utilisent.
- Derrière Cloudflare, `IpVisiteurCloudflare` rétablit l'adresse du visiteur. Un document personnel n'est jamais `public` dans Cache-Control (Cloudflare le garderait).

## Skills disponibles

Dans `.agents/skills/` (Codex) et `.claude/skills/` (Claude Code, lien vers le même dossier) :

| Skill | Quand l'utiliser |
|---|---|
| `edgvm-api-laravel` | Ajouter ou modifier un module de l'API (migration, modèle, policy, routes, tests). |
| `edgvm-interface-nuxt` | Créer ou modifier une page, un composant ou un composable Nuxt. |
| `edgvm-notifications` | Envoyer une information, un rappel, ajouter un canal (e-mail, SMS, WhatsApp). |
| `edgvm-actes-administratifs` | Générer une attestation ou un autre acte PDF, numérotation, vérification QR. |
| `edgvm-api-publique` | Toucher aux routes lues par le site vitrine (thèses, annuaire des doctorants). |
