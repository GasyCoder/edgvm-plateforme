export type Role = 'super_admin' | 'membre_ead' | 'doctorant'
export type Niveau = 'D1' | 'D2' | 'D3'

export interface Equipe {
  id: number
  sigle: string
  nom: string
  domaine: string | null
  description: string | null
  fonction?: string
  doctorants_count?: number
  programmes_count?: number
  personnes_count?: number
  responsable?: MembreEquipe | null
  programmes?: ProgrammeDoctoral[]
  personnes?: MembreEquipe[]
  /** Comptes de la plateforme rattachés à l'équipe (accès à ses doctorants) */
  comptes?: Compte[]
  effectifs?: { D1: number, D2: number, D3: number, derogation: number }
}

export interface ProgrammeDoctoral {
  id: number
  nom: string
  description: string | null
  ordre: number
}

export type FonctionMembre = 'responsable' | 'encadrant' | 'membre'

export interface MembreEquipe {
  id: number
  equipe_accueil_id: number | null
  /** Présent dans la liste des membres d'équipe ; null pour une personne extérieure */
  equipe?: { id: number, sigle: string } | null
  /** Passages de séance où la personne intervient (liste des membres d'équipe) */
  passages_count?: number
  nom: string
  titre: string | null
  nom_avec_titre: string
  fonction: FonctionMembre
  fonction_libelle: string
  specialite: string | null
  etablissement: string | null
  adresse: string | null
  email: string | null
  telephone: string | null
}

/** Personnalité extérieure du comité de suivi ; les coordonnées ne sont données qu'à l'administration */
export interface PersonnaliteComite {
  nom_avec_titre: string
  etablissement: string | null
  id?: number
  nom?: string
  titre?: string | null
  equipe?: string | null
  adresse?: string | null
  email?: string | null
  telephone?: string | null
}

export interface Utilisateur {
  id: number
  name: string
  email: string
  telephone: string | null
  role: Role
  role_libelle: string
  photo_url: string | null
  deux_facteurs: boolean
  /** Guide de bienvenue de l'espace doctorant déjà vu ou passé */
  guide_vu: boolean
  doctorant_id: string | null
  equipes: Equipe[]
}

/** Résumé de l'accueil du doctorant (« /api/mon-espace ») : une ligne par tuile. */
export interface MonEspace {
  doctorant: { id: string, nom_complet: string, matricule: string, statut: string, statut_libelle: string, equipe: string | null, sujet_these: string | null, niveau: string | null, annee: string | null, /** Évalué, résultat pas encore envoyé */ resultat_en_cours?: boolean }
  paiements: { du: number, paye: number, reste: number, en_retard: number, statut: 'rien_a_payer' | 'solde' | 'en_retard' | 'partiel' | 'a_venir', statut_libelle: string }
  seances: { a_venir: number, prochaine: { id: number, intitule: string, date: string, heure: string, lieu: string | null, mon_passage: boolean } | null }
  actes: { valides: number, dernier: { titre: string, delivre_le: string } | null }
  /** Dernière évaluation dont l'École n'a pas encore publié le résultat */
  evaluation_en_attente: { intitule: string | null, date: string } | null
  demandes_en_cours: number
  versements_en_cours: number
  documents: number
  notifications_non_lues: number
}

export interface Compte {
  id: number
  name: string
  email: string
  telephone: string | null
  photo_url?: string | null
  deux_facteurs?: boolean
  role: Role
  role_libelle: string
  actif: boolean
  fonction?: string
  derniere_connexion_le: string | null
  equipes?: Equipe[]
  doctorant_id?: string | null
}

export interface AnneeUniversitaire {
  id: number
  libelle: string
  debut: string
  fin: string
  est_courante: boolean
  inscriptions_count?: number
}

/** Code de redoublement de la liste du Ministère */
export type CodeRedoublement = 'nouveau' | 'redoublant' | 'triplant'

export interface Inscription {
  id: number
  annee?: AnneeUniversitaire
  niveau: Niveau
  niveau_aff: string
  type: 'premiere' | 'reinscription'
  type_libelle: string
  code_redoublement: CodeRedoublement | null
  code_redoublement_libelle: string | null
  est_derogation: boolean
  derogation_en_attente: boolean
  motif_derogation?: string | null
  /** Période demandée lors de la bascule en dérogation (3, 6, 9 ou 12 mois) */
  duree_derogation_mois?: number | null
  demande_derogation?: PieceJointe | null
  decision_derogation: string | null
  date_decision_derogation: string | null
  statut: 'en_attente' | 'validee' | 'annulee'
  statut_libelle: string
  frais?: number
  date_inscription: string | null
}

export interface Doctorant {
  id: string
  matricule: string
  /** Référence du dossier de candidature (« D001/26 »), administration seulement */
  reference_dossier?: string | null
  nom: string
  prenoms: string | null
  nom_complet: string
  genre: 'M' | 'F' | null
  email?: string
  telephone?: string | null
  date_naissance?: string | null
  lieu_naissance?: string | null
  nationalite?: string | null
  pays?: string | null
  /** Paie les droits des étrangers (pays, à défaut nationalité) */
  est_etranger?: boolean
  numero_piece?: string | null
  /** Colonnes du canevas du Ministère (scolarité et doctorant lui-même) */
  nom_mere?: string | null
  piece_delivree_le?: string | null
  piece_delivree_a?: string | null
  bac_annee?: number | null
  bac_serie?: string | null
  /** Dernier diplôme obtenu et université qui l'a délivré */
  diplome?: string | null
  universite_diplome?: string | null
  taux_bourse?: number | null
  bourse_demandee_le?: string | null
  bourse_reference?: string | null
  adresse?: string | null
  observation?: string | null
  equipe?: Equipe
  sujet_these: string | null
  directeur_these?: string | null
  co_directeur?: string | null
  co_encadrant?: string | null
  /** Personnalités extérieures du comité de suivi (fiche d'un doctorant), dans l'ordre */
  comite_suivi?: PersonnaliteComite[]
  /** Son formulaire du comité : proposition en D1 seulement, ensuite rapport ; null sans inscription (administration) */
  formulaire_comite?: { titre: string, proposition: boolean } | null
  statut: 'candidat' | 'actif' | 'suspendu' | 'abandon' | 'diplome'
  statut_libelle: string
  est_candidat?: boolean
  candidature?: Candidature
  /** Parcours de la thèse : livre, commission de lecture, corrections, livre final, soutenance (fiche d'un doctorant) */
  these?: {
    livre_depose_le: string | null
    lecture_le: string | null
    lecture_corrections: CorrectionsThese | null
    lecture_corrections_libelle: string | null
    lecture_observation: string | null
    corrections_validees_le: string | null
    corrections_terminees: boolean
    livre_final_depose_le: string | null
    /** Commission de lecture (administration seulement) */
    commission: Array<{ id: number, nom_avec_titre: string, equipe: string | null, email: string | null, informe_le: string | null }> | null
    soutenance: {
      seance_id: number
      passage_id: number
      date: string
      lieu: string | null
      jury: string
      mention: MentionSoutenance | null
      mention_libelle: string | null
    } | null
  }
  est_boursier: boolean
  /** Signalé par la scolarité (administration seulement) */
  est_retardataire?: boolean
  visible_annuaire: boolean
  inscription_courante?: Inscription | null
  /** Doctorant actif pas encore réinscrit, ou résultat pas encore envoyé : sa dernière inscription annoncée, pour son niveau */
  derniere_inscription?: Inscription | null
  /** Admis au niveau supérieur, résultat pas encore envoyé : il reste à son niveau d'avant jusqu'à l'envoi */
  resultat_en_cours?: boolean
  /** Évalué cette année (liste de l'École) : sinon « pas encore évalué » */
  evalue_cette_annee?: boolean
  inscriptions?: Inscription[]
  prochaine_inscription?: { niveau: Niveau, est_derogation: boolean, type: string }
  paiement?: SituationPaiement
  compte?: { id: number, actif: boolean, derniere_connexion_le: string | null }
  photo_url: string | null
  url_carte?: string
  /** Fiche d'inscription remplie ; null sans inscription ouverte */
  url_fiche_inscription?: string | null
  peut: { modifier: boolean }
  /** Liste (scolarité) : PV d'évaluation le plus récent */
  dernier_pv_id?: number | null
}

export interface Pagine<T> {
  data: T[]
  meta: { current_page: number, last_page: number, per_page: number, total: number, from: number | null, to: number | null }
}

export interface Ressource<T> {
  data: T
}

export type CategoriePiece = 'diplome' | 'piece_identite' | 'attestation' | 'publication' | 'demande_derogation' | 'autre'

export interface PieceJointe {
  id: number
  categorie: CategoriePiece
  categorie_libelle: string
  titre: string
  nom_original: string
  type_mime: string
  taille: number
  affichable: boolean
  ajoute_par?: string | null
  ajoute_le: string | null
  peut_supprimer: boolean
}

export interface ChampModele {
  cle: string
  libelle: string
  type: 'texte' | 'texte_long' | 'date' | 'heure' | 'choix' | 'membre'
  options?: string[]
  obligatoire?: boolean
}

export interface ModeleActe {
  id: number
  code: string
  nom: string
  titre: string
  corps: string
  champs: ChampModele[]
  exige_inscription: boolean
  inclure_signature: boolean
  actif: boolean
  actes_count?: number
  modifie_le: string | null
}

export interface VariableActe {
  cle: string
  libelle: string
  exemple: string
}

export interface Acte {
  id: number
  numero: string
  titre: string
  modele?: { id: number, nom: string }
  doctorant?: { id: string, nom_complet: string, matricule: string }
  annee?: string | null
  delivre_le: string
  delivre_par?: string | null
  annule_le: string | null
  motif_annulation: string | null
  url_pdf: string
  peut_annuler: boolean
}

export interface ReglagesActes {
  signataire_nom: string
  signataire_fonction: string
  signataire_titre: string
  ville: string
  afficher_nom_signataire: boolean
  images: Record<'logo_gauche' | 'logo_droite' | 'signature', { personnalisee: boolean, existe: boolean }>
}

export type StatutPaiement = 'solde' | 'partiel' | 'a_venir' | 'en_retard' | 'rien_a_payer' | 'annule'

export interface SituationPaiement {
  du?: number
  paye?: number
  reste?: number
  en_retard?: number
  statut: StatutPaiement
  statut_libelle: string
}

export interface TypeFrais {
  id: number
  code: string
  libelle: string
  description: string | null
  par_niveau: boolean
  montant: number
  montants_niveaux: Record<'D1' | 'D2' | 'D3' | 'derogation', number> | null
  /** Tous niveaux ; null : même tarif que les nationaux */
  montant_etrangers: number | null
  obligatoire: boolean
  echeance: 'fin_annee' | 'delai'
  delai_jours: number
  tranches: number
  actif: boolean
  /** Montré dans « Mes paiements » des doctorants (jamais sans montant) */
  visible_doctorants: boolean
  a_un_montant: boolean
  frais_count?: number
  frais_non_soldes_count?: number
}

/** Tarif de l'École vu par un doctorant */
export interface TarifFrais {
  id: number
  libelle: string
  description: string | null
  /** null : dépend du niveau, et le doctorant n'est pas inscrit cette année ; 0 : pas de montant fixé */
  montant: number | null
  niveau: 'D1' | 'D2' | 'D3' | 'derogation' | null
  /** Seulement si les niveaux n'ont pas tous le même tarif */
  montants_niveaux: Record<'D1' | 'D2' | 'D3' | 'derogation', number> | null
  /** Montant des doctorants étrangers, le sien */
  etranger: boolean
  obligatoire: boolean
  echeance: 'fin_annee' | 'delai'
  delai_jours: number
  tranches: number
  /** Déjà dans ses frais cette année, réglé ou non */
  deja_applique: boolean
}

export interface FraisDoctorant {
  id: number
  /** Type de frais de l'École, absent pour un frais ajouté à la main */
  type_frais_id?: number | null
  libelle: string
  description?: string | null
  annee?: string | null
  montant: number
  paye: number
  reste: number
  echeance: string | null
  situation: StatutPaiement
  situation_libelle: string
  motif_ajustement: string | null
  annule_le: string | null
  motif_annulation: string | null
}

export interface Paiement {
  id: number
  numero_recu: string
  date_paiement: string
  enregistre_le: string | null
  montant: number
  mode: 'especes' | 'virement' | 'mobile_money' | 'cheque'
  mode_libelle: string
  reference: string | null
  observation: string | null
  doctorant?: { id: string, nom_complet: string, matricule: string }
  imputations?: Array<{ libelle: string | null, montant: number }>
  saisi_par?: string | null
  annule_le: string | null
  motif_annulation: string | null
  url_recu: string
  reste_apres?: number | null
  justificatif: { nom: string, type: string, taille: number, est_image: boolean, url: string } | null
  peut_annuler: boolean
}

export type StatutDeclaration = 'en_attente' | 'validee' | 'refusee' | 'annulee'

/** Versement déclaré par un doctorant avec son reçu, à vérifier par la scolarité */
export interface DeclarationVersement {
  id: number
  objet: string
  frais: Array<{ id: number, libelle: string }>
  autre_motif: string | null
  montant: number
  date_versement: string
  mode: Paiement['mode']
  mode_libelle: string
  numero_recu: string | null
  reference: string
  reference_paiement: string
  /** N'est plus demandé : se lit sur le reçu, comme numero_recu */
  nom_payeur: string | null
  message: string | null
  statut: StatutDeclaration
  statut_libelle: string
  motif_refus: string | null
  envoyee_le: string
  traitee_le: string | null
  justificatif: { nom: string, type: string, taille: number, est_image: boolean, url: string }
  paiement?: { numero_recu: string, url_recu: string, annule: boolean } | null
  doctorant?: { id: string, nom_complet: string, matricule: string }
  traitee_par?: string | null
}

export interface Finances {
  situation: Required<SituationPaiement>
  frais: FraisDoctorant[]
  paiements: Paiement[]
  /** En cours de vérification, ou refusés et encore à corriger */
  declarations: DeclarationVersement[]
  /** Tarifs que l'École montre aux doctorants ; tous les tarifs actifs pour l'administration */
  tarifs: TarifFrais[]
  /** Compte bancaire de l'École où verser les frais, s'il est renseigné dans les Paramètres */
  compte_versement: { banque: string, titulaire: string, numero: string } | null
}

export interface NotificationPlateforme {
  id: string
  titre: string
  message: string
  lien: string | null
  categorie: 'paiement' | 'frais' | 'rappel' | 'retards' | string
  lue: boolean
  cree_le: string
}

export type DecisionCandidature = 'admis' | 'ajourne' | 'non_admis'

export interface Candidature {
  depose_le: string | null
  decision: DecisionCandidature | null
  decision_libelle: string | null
  admis_le: string | null
  presentations?: { passage_id: number, seance_id: number, seance: string, date: string, decision: DecisionCandidature | null, decision_libelle: string | null, avis_projet: AvisProjet | null, remarques_projet: string | null, modalite_audition: ModaliteAudition, observation: string | null, informe_le: string | null, renvoi?: 'decision' | 'admission' | null }[]
}

export type TypeSeance = 'seminaire' | 'etat_avancement' | 'presentation_projet' | 'soutenance' | 'autre'
export type RoleIntervenant = 'moderateur' | 'jury' | 'president' | 'rapporteur_interne' | 'rapporteur_externe' | 'rapporteur' | 'examinateur' | 'directeur' | 'co_directeur' | 'co_encadrant'
export type MentionSoutenance = 'honorable' | 'tres_honorable' | 'tres_honorable_felicitations'
export type CorrectionsThese = 'aucune' | 'mineures' | 'majeures'

export interface IntervenantPassage {
  id: number
  nom_avec_titre: string
  role: RoleIntervenant
  role_libelle: string
  equipe: string | null
  email: string | null
}

export interface PassageSeance {
  id: number
  debut: string
  fin: string
  heure_debut: string
  heure_fin: string
  duree: number
  sujet: string | null
  /** Spécialité de la thèse, pour l'avis de soutenance */
  specialite: string | null
  /** Avis de soutenance signé, une fois la soutenance annoncée */
  avis_url: string | null
  ordre: number
  /** Doctorant déjà inscrit dans une présentation de projet de thèse : il présente son avancement */
  cas_special: boolean
  /** Passage évalué par un PV (jamais la présentation d'un candidat) */
  fiche_evaluation: boolean
  /** Fiche d'évaluation à imprimer depuis le programme : doctorant évalué, ou candidat d'une présentation de projet */
  fiche_imprimable: boolean
  convoque_le: string | null
  /** jamais envoyée, à jour, ou modifiée depuis l'envoi (horaire, lieu, sujet, modérateurs, jury) */
  convocation: 'jamais' | 'a_jour' | 'modifiee'
  decision: DecisionCandidature | null
  decision_libelle: string | null
  avis_projet: AvisProjet | null
  remarques_projet: string | null
  decision_observation: string | null
  decision_notifiee_le: string | null
  /** Soutenance : résultat du jury */
  mention: MentionSoutenance | null
  mention_libelle: string | null
  doctorant: { id: string, nom_complet: string, /** Administration seulement ; null si le compte est désactivé */ email: string | null, matricule: string | null, livre_final_depose_le: string | null, photo_url: string | null, niveau: string | null, est_derogation: boolean, equipe: string | null, statut: Doctorant['statut'], admis_le: string | null }
  intervenants: IntervenantPassage[]
  /** Séminaire, état d'avancement : résumé du PV d'évaluation saisi ; « en_attente » seul pour un doctorant pas encore notifié */
  proces_verbal?: { en_attente: boolean, id?: number, avis_comite?: AvisEvaluation, avis_comite_libelle?: string, a_fiche_signee?: boolean }
}

export interface Seance {
  id: number
  type: TypeSeance
  type_libelle: string
  titre: string
  description: string | null
  lieu: string | null
  date: string
  heure_debut: string
  heure_fin?: string | null
  duree_passage: number
  /** Minutes de questions et réponses, comprises dans la durée d'un passage */
  duree_questions: number | null
  pause: number
  /** Séance du même jour après laquelle celle-ci commence, `ecart_suite` minutes après sa fin */
  suit_seance_id: number | null
  ecart_suite: number
  /** Pauses nommées de la journée : « 12:00 » => « Déjeuner » */
  pauses: Record<string, string>
  precedente?: { id: number, titre: string, heure_fin: string } | null
  suivante?: { id: number, titre: string, heure_debut: string } | null
  annee_universitaire_id: number | null
  exige_paiement_solde: boolean
  pour_candidats: boolean
  est_soutenance: boolean
  /** Séminaire, état d'avancement, autre : fiches d'évaluation et PV */
  fiches_evaluation: boolean
  fiches_candidature: boolean
  /** PV saisissables : à partir du jour de la séance */
  saisie_pv_ouverte: boolean
  /** Rôles possibles pour les intervenants (modérateur et jury, ou jury de soutenance) */
  roles: { valeur: RoleIntervenant, libelle: string }[]
  annoncee_le: string | null
  statut: 'brouillon' | 'publiee' | 'annulee'
  statut_libelle: string
  convocations_envoyees_le: string | null
  passages_count?: number
  passages?: PassageSeance[]
  peut: { modifier: boolean, telecharger_programme: boolean }
}

/** « ajourne » : seulement dans le PV d'un doctorant */
export type AvisEvaluation = 'valide' | 'non_valide' | 'ajourne' | 'valide_sous_reserve'
export type VersionFicheEvaluation = 'projet_these' | 'these'

export interface RappelProcesVerbal {
  type: 'nouvelle_presentation' | 'ajournement' | 'corrections' | 'derogation'
  message: string
  echeance: string | null
  en_retard: boolean
}

/** PV d'évaluation d'un passage (recopie de la fiche signée par le comité de suivi) */
export interface ProcesVerbal {
  id: number
  /** Résultat pas encore notifié au doctorant : ni avis, ni remarques, ni admission dans la réponse */
  en_attente: boolean
  passage_id: number
  seance?: { id: number, intitule: string, type_libelle: string, date: string }
  version: VersionFicheEvaluation
  version_libelle: string
  libelles: { tableau_rapport: string, critere_rapport: string, tableau_document: string, regle_validation: string }
  niveau: string | null
  est_derogation: boolean
  avis_rapport: AvisEvaluation | null
  avis_rapport_libelle: string | null
  remarques_rapport: string | null
  credits_accordes: number | null
  articles_publies: number | null
  avis_document: AvisEvaluation | null
  avis_document_libelle: string | null
  /** Absent pour le doctorant */
  remarques_ecole?: string | null
  formations_suivies: number | null
  avis_comite: AvisEvaluation
  avis_comite_libelle: string
  remarques_generales: string | null
  observation_comite: string | null
  derogation_a_deposer: boolean
  /** Case « ADMIS » de la fiche : null tant que le comité ne s'est pas prononcé */
  admis: boolean | null
  /** Ajourné(e) : vaut « non admis » pour l'inscription */
  ajourne: boolean
  /** Décision écrite à la main, imprimée à la place de la case cochée */
  decision_texte: string | null
  /** « Admis en D2 pour l'année universitaire 2027-2028 », « Ajournée »... ou le texte libre */
  decision_conseil: string | null
  /** Faux avec une dérogation ou une demande de dérogation : la fiche n'imprime pas la décision */
  decision_imprimee: boolean
  /** Choisie, sinon celle du passage ; null pour un comité hors séance */
  modalite_audition: ModaliteAudition | null
  evalue_le: string
  fiche_signee: { nom: string, taille: number, url: string } | null
  rappels: RappelProcesVerbal[]
  saisi_par?: string | null
  /** Envoi du résultat au doctorant (administration) */
  notifie_le?: string | null
  modifie_le: string | null
}

export type TypeAnomalie =
  | 'valeur_tableur' | 'mise_en_forme' | 'type_inscription' | 'prenom_manquant' | 'these_incomplete'
  | 'doublon_probable' | 'derogation_probable' | 'ecart_import' | 'carte_en_double_import' | 'introuvable_import'

export type StatutAnomalie = 'a_traiter' | 'ignoree' | 'reparee'

export interface DossierAnomalie {
  uuid: string
  nom: string
  prenoms: string | null
  matricule: string | null
}

/** Problème détecté dans un dossier ; « details » dépend du type (champ, valeurs, fichier, candidats...). */
export interface Anomalie {
  id: number
  type: TypeAnomalie
  type_libelle: string
  automatique: boolean
  statut: StatutAnomalie
  origine: 'controle' | 'import'
  details: Record<string, any>
  motif: string | null
  action: string | null
  avant: Record<string, any> | null
  doctorant: DossierAnomalie | null
  doctorant_lie: DossierAnomalie | null
  traitee_par: string | null
  traitee_le: string | null
  detectee_le: string | null
}

export interface ComparaisonFusion {
  a: { uuid: string, libelle: string, matricule: string | null }
  b: { uuid: string, libelle: string, matricule: string | null }
  champs: { champ: string, libelle: string, a: string | null, b: string | null }[]
  gardable: string[]
  refus: string | null
  connexion: Record<string, boolean>
}

/** Séance qui a des évaluations, à choisir pour la liste des doctorants évalués (id 0 : hors séance) */
export interface SeanceEvaluee {
  id: number
  titre: string
  dates: string[]
  /** Doctorants évalués par niveau */
  niveaux: Record<string, number>
  programmes: number | null
  retardataires: boolean
  avancement: boolean
}

/** Une évaluation (PV) dans la page de suivi « Évaluations » */
export interface Evaluation {
  id: number
  doctorant: { id: string, nom_complet: string, matricule: string | null, equipe: string | null }
  niveau: string | null
  est_derogation: boolean
  evalue_le: string
  seance: string | null
  avis_comite: AvisEvaluation
  avis_comite_libelle: string
  admis: boolean | null
  ajourne: boolean
  decision_texte: string | null
  decision_conseil: string | null
  credits_accordes: number | null
  rappels: RappelProcesVerbal[]
  inscription_suivante: { annee: string, niveau: string, statut_libelle: string } | null
  directeur: string | null
  notifie_le: string | null
  directeur_en_copie: boolean
  a_renvoyer: boolean
}

export interface DestinataireEvaluation {
  id: number
  doctorant: string
  email: string | null
  compte_actif: boolean
  directeur: string | null
  directeur_email: string | null
}

/** Document de l'École (charte de thèse, formulaires...) déposé dans le menu Documents */
export interface DocumentEcole {
  id: number
  titre: string
  description: string | null
  /** Pièces d'inscription de ces niveaux (« D1 » : nouveaux doctorants) ; vide : pour tous */
  niveaux: string[]
  nom_original: string
  type_mime: string
  taille: number
  affichable: boolean
  joindre_admission: boolean
  visible_doctorants: boolean
  /** Rangé dans les archives par l'École ; null : en cours */
  archive_le: string | null
  ordre: number
  url: string
  ajoute_le: string | null
}

/** Menu « Documents » d'un doctorant : ce qui dépend de son niveau */
export interface DocumentsNiveau {
  niveau: string | null
  /** Sa fiche d'inscription ; null si l'École ne la propose pas, sans `url` tant que son inscription n'est pas ouverte */
  fiche: {
    annee: string | null
    niveau_libelle: string | null
    /** Première année : à remplir par le doctorant */
    vierge: boolean
    /** Ce que l'École ne connaît pas, à écrire à la main */
    manques: string[]
    pieces: string[]
    date_limite: string | null
    url: string | null
  } | null
  /** Sa demande de dérogation ; null s'il n'est pas en dérogation */
  derogation: { annee: string | null, url: string } | null
  /** Son formulaire du comité de suivi ; null si l'École ne le propose pas */
  comite: { titre: string, moment: string, pages: number, url: string } | null
  liste: { titre: string, nombre: number, url: string } | null
  programmes: Array<{
    id: number
    titre: string
    type_libelle: string
    date: string
    /** Dernier passage fini : dans les archives */
    passee: boolean
    /** Année universitaire */
    annee: string | null
    heure_debut: string
    heure_fin: string
    lieu: string | null
    passages: number
    mon_heure: string | null
    url: string
  }>
}

/** Doctorant et sa fiche d'inscription, ou son formulaire du comité de suivi (menu Documents de l'administration) */
export interface LigneFicheInscription {
  id: string
  nom_complet: string
  matricule: string
  equipe: string | null
  niveau: string | null
  /** Formulaire du comité : « Proposition », « RDV 1 »... */
  formulaire?: string | null
  comite_suivi?: PersonnaliteComite[]
  manques: string[]
  url: string
}

export interface ReglagesFicheInscription {
  visible: boolean
  pieces_premiere: string[]
  pieces_reinscription: string[]
  /** En plus de la réinscription */
  pieces_derogation: string[]
}

export type StatutDemande = 'en_attente' | 'prete' | 'delivree' | 'remise' | 'refusee' | 'annulee'

/** Demande d'un document par un doctorant (PDF ou original papier avec cachet) */
export interface DemandeDocument {
  id: number
  document: string
  modele_acte_id: number | null
  format: 'pdf' | 'papier'
  format_libelle: string
  exemplaires: number
  message: string | null
  statut: StatutDemande
  statut_libelle: string
  motif_refus: string | null
  acte: { id: number, pdf_url: string } | null
  /** Présent pour la scolarité */
  doctorant?: { id: string, nom_complet: string, matricule: string | null }
  demandee_le: string | null
  prete_le: string | null
  remise_le: string | null
  traitee_le: string | null
}

/** Document demandable : modèle d'acte actif, avec l'acte déjà délivré s'il existe */
export interface DocumentDemandable {
  id: number
  code: string
  nom: string
  acte: { id: number, numero: string, pdf_url: string } | null
}

/** Passage d'un candidat devant le jury d'une présentation de projet (suivi des décisions). */
export interface Candidature {
  id: number
  debut: string
  seance: { id: number, titre: string, date: string }
  doctorant: { id: string, nom_complet: string, matricule: string | null, reference_dossier: string | null, equipe: string | null, sujet_these: string | null }
  jury: string[]
  decision: 'admis' | 'ajourne' | 'non_admis' | null
  decision_libelle: string | null
  avis_projet: AvisProjet | null
  remarques_projet: string | null
  modalite_audition: ModaliteAudition
  observation: string | null
  decision_notifiee_le: string | null
  etat: 'decision_a_saisir' | 'a_admettre' | 'a_informer' | 'informe' | 'admis'
  etat_libelle: string
  /** E-mail déjà envoyé, que la scolarité peut renvoyer : décision (ajourné, non admis) ou admission */
  renvoi: 'decision' | 'admission' | null
  admis_le: string | null
}

/** Présentation d'un candidat dont le jury rend (ou a rendu) la décision */
export interface PassageADecider {
  id: number
  nom: string
  date: string
  decision: string | null
  avis_projet: string | null
  remarques_projet: string | null
  modalite_audition: ModaliteAudition
  observation: string | null
}

/** « L'audition s'est déroulée en PRESENTIEL » ou « en VISIOCONFÉRENCE » */
export type ModaliteAudition = 'presentiel' | 'visioconference'

/** Évaluation du projet de thèse d'un candidat (pertinence, originalité, faisabilité) */
export type AvisProjet = 'valide' | 'non_valide' | 'valide_sous_reserve'

export type SujetDiffusion = 'information' | 'inscription' | 'paiement' | 'seance' | 'evaluation' | 'these' | 'acte' | 'document'
export type CibleDiffusion = 'doctorants' | 'membres' | 'tous' | 'personnes'

/** Destinataire choisi un à un (« doctorant:12 », « membre:5 », « adresse:nom@exemple.mg », « numero:+261341234567 ») */
export interface PersonneChoisie {
  cle: string
  type: 'doctorant' | 'candidat' | 'membre' | 'adresse' | 'numero'
  nom: string
  email: string
  /** Mobile malgache, ou vide : pas de SMS possible */
  telephone: string
  detail: string | null
}
export type CanalDiffusion = 'email' | 'sms' | 'les_deux'
export type StatutEnvoi = 'en_attente' | 'envoye' | 'echec'

export interface PieceDiffusion {
  id: number
  nom: string
  type_mime: string
  taille: number
  affichable: boolean
  url: string
}

/** E-mail de l'École : le message pour qui l'a reçu, réglages et suivi pour l'administration */
export interface Diffusion {
  id: number
  canal: CanalDiffusion
  canal_libelle?: string
  texte_sms: string | null
  objet: string | null
  contenu: string | null
  sujet: SujetDiffusion
  sujet_libelle: string
  details?: { libelle: string, valeur: string }[]
  envoyee_le: string | null
  pieces?: PieceDiffusion[]
  extrait?: string
  statut?: 'brouillon' | 'envoyee'
  seance_id?: number | null
  cible?: CibleDiffusion
  cible_libelle?: string
  equipe_accueil_id?: number | null
  equipe?: string | null
  niveau?: string | null
  personnes?: PersonneChoisie[]
  auteur?: string | null
  modifiee_le?: string | null
  /** Personnes (total) et envois : une personne peut recevoir l'e-mail et le SMS */
  suivi?: { total: number, envois: number, envoyes: number, echecs: number, email: SuiviCanal | null, sms: SuiviCanal | null }
  destinataires?: { id: number, type: PersonneChoisie['type'], nom: string, email: string | null, telephone: string | null, statut: StatutEnvoi | null, erreur: string | null, envoye_le: string | null, statut_sms: StatutEnvoi | null, erreur_sms: string | null, sms_envoye_le: string | null }[]
}

export interface SuiviCanal { total: number, envoyes: number, echecs: number }

/** Compte SMS de l'École (Paramètres > SMS) ; la clé n'arrive jamais à l'interface */
export interface EtatSms {
  disponible: boolean
  simulation: boolean
  solde: number | null
  automatiques: Record<string, { libelle: string, aide: string, actif: boolean }>
}

export interface CompteDestinataires {
  doctorants: number
  membres: number
  total: number
  emails: number
  sms: number
  sans_adresse: { doctorants: number, membres: number }
  sans_numero: { doctorants: number, membres: number }
}

/** Une soutenance dans la fenêtre « Avis de soutenance » : ce qui manque empêche de générer l'avis */
export interface LigneAvisSoutenance {
  id: number
  seance_id: number
  doctorant: string
  equipe: string | null
  titre: string
  date: string
  heure: string
  lieu: string | null
  specialite: string | null
  provisoire: boolean
  manques: string[]
}

/** Une soutenance tenue, dans les évaluations : mention, remarques et PV signé du jury */
export interface SoutenanceEvaluation {
  id: number
  seance_id: number
  doctorant: { id: string, nom_complet: string, matricule: string | null, equipe: string | null }
  titre: string
  date: string
  heure: string
  lieu: string | null
  jury: string
  mention: MentionSoutenance | null
  mention_libelle: string | null
  observation: string | null
  pv: { nom: string, url: string } | null
}
