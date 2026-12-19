import { BanknoteArrowUp, CalendarDays, CalendarRange, House, ClipboardCheck, ClipboardList, ClipboardPen, Mail, FileDown, FileUser, Inbox, TriangleAlert, CircleUserRound, Contact, Presentation, UserRoundPlus, UserRoundCheck, FilePen, FileStack, FolderOpen, LayoutDashboard, Network, Settings2, UserCog, Users, Wallet } from '@lucide/vue'
import type { Component } from 'vue'
import type { NomIcone } from '~/components/app/Icone.vue'
import type { Role } from '~/types'

export interface LienNavigation {
  libelle: string
  court?: string
  vers: string
  icone: Component
  /** Icône réaliste, pour le menu à gauche de l'espace doctorant */
  image?: NomIcone
  roles: Role[]
  section: string
  /** Affiché dans le menu du bas sur mobile */
  enBas?: boolean
  /** Pastille à côté du libellé */
  badge?: 'anomalies' | 'evaluations' | 'demandes' | 'versements'
}

/** Sections du menu repliées dans un seul bouton */
const SECTIONS_REPLIABLES = ['Administration']

const LIENS: LienNavigation[] = [
  { libelle: 'Tableau de bord', court: 'Accueil', vers: '/', icone: LayoutDashboard, roles: ['super_admin', 'membre_ead'], section: 'Pilotage', enBas: true },
  { libelle: 'Accueil', vers: '/', icone: House, image: 'accueil', roles: ['doctorant'], section: 'Mon espace', enBas: true },
  { libelle: 'Mon dossier', court: 'Dossier', vers: '/mon-dossier', icone: FolderOpen, image: 'dossier', roles: ['doctorant'], section: 'Mon espace', enBas: true },
  { libelle: 'Mes paiements', court: 'Paiements', vers: '/paiements', icone: Wallet, image: 'paiements', roles: ['doctorant'], section: 'Mon espace', enBas: true },
  { libelle: 'Doctorants', vers: '/doctorants', icone: Users, roles: ['super_admin', 'membre_ead'], section: 'Gestion', enBas: true },
  { libelle: 'Candidats', vers: '/candidats', icone: UserRoundPlus, roles: ['super_admin'], section: 'Gestion' },
  { libelle: "Équipes d'accueil", court: 'Équipes', vers: '/equipes', icone: Network, roles: ['super_admin', 'membre_ead'], section: 'Gestion' },
  { libelle: "Membres d'équipe", court: 'Membres', vers: '/membres-equipe', icone: Contact, roles: ['super_admin'], section: 'Gestion' },
  { libelle: 'Directeurs de thèse', court: 'Directeurs', vers: '/encadrants', icone: UserRoundCheck, roles: ['super_admin'], section: 'Gestion' },
  { libelle: 'Séances', court: 'Séances', vers: '/seances', icone: Presentation, roles: ['super_admin', 'membre_ead'], section: 'Communication' },
  { libelle: 'E-mails et SMS', court: 'Messages', vers: '/messages', icone: Mail, roles: ['super_admin'], section: 'Communication' },
  { libelle: 'Évaluations', vers: '/evaluations', icone: ClipboardCheck, roles: ['super_admin'], section: 'Communication', badge: 'evaluations' },
  { libelle: 'Fiches de présence', court: 'Présence', vers: '/fiches-presence', icone: ClipboardPen, roles: ['super_admin'], section: 'Communication' },
  { libelle: 'Mes séances', court: 'Séances', vers: '/seances', icone: CalendarDays, image: 'seances', roles: ['doctorant'], section: 'Mon espace', enBas: true },
  { libelle: 'Paiements', vers: '/paiements', icone: Wallet, roles: ['super_admin'], section: 'Finances', enBas: true, badge: 'versements' },
  { libelle: 'Indemnités de séance', court: 'Indemnités', vers: '/indemnites-seance', icone: BanknoteArrowUp, roles: ['super_admin'], section: 'Finances' },
  { libelle: 'Actes délivrés', court: 'Actes', vers: '/actes', icone: FileStack, roles: ['super_admin', 'membre_ead'], section: 'Actes administratifs', enBas: true },
  { libelle: 'Demandes', vers: '/demandes', icone: Inbox, roles: ['super_admin'], section: 'Actes administratifs', badge: 'demandes' },
  { libelle: "Modèles d'actes", court: 'Modèles', vers: '/actes/modeles', icone: FilePen, roles: ['super_admin'], section: 'Actes administratifs' },
  { libelle: "Documents de l'École", court: 'Documents', vers: '/documents', icone: FileDown, roles: ['super_admin'], section: 'Documents' },
  { libelle: "Fiches d'inscription", court: 'Fiches', vers: '/documents/fiches-inscription', icone: FileUser, roles: ['super_admin'], section: 'Documents' },
  { libelle: 'Comité de suivi', court: 'Comité', vers: '/documents/comite-suivi', icone: ClipboardList, roles: ['super_admin'], section: 'Documents' },
  { libelle: 'Mes actes', court: 'Actes', vers: '/actes', icone: FileStack, image: 'actes', roles: ['doctorant'], section: 'Mon espace', enBas: true },
  { libelle: 'Documents', vers: '/documents', icone: FileDown, image: 'documents', roles: ['doctorant', 'membre_ead'], section: 'Mon espace' },
  { libelle: 'Anomalies', vers: '/anomalies', icone: TriangleAlert, roles: ['super_admin'], section: 'Administration', badge: 'anomalies' },
  { libelle: 'Utilisateurs', vers: '/utilisateurs', icone: UserCog, roles: ['super_admin'], section: 'Administration' },
  { libelle: 'Paramètres', vers: '/parametres', icone: Settings2, roles: ['super_admin'], section: 'Administration' },
  { libelle: 'Années universitaires', court: 'Années', vers: '/annees', icone: CalendarRange, roles: ['super_admin'], section: 'Administration' },
  { libelle: 'Mon compte', court: 'Compte', vers: '/mon-compte', icone: CircleUserRound, image: 'compte', roles: ['super_admin', 'membre_ead', 'doctorant'], section: 'Mon espace' },
]

/**
 * Menus selon le rôle de la personne connectée, regroupés par section.
 */
export function useNavigation() {
  const { utilisateur } = useAuth()
  const route = useRoute()

  const liens = computed(() => LIENS.filter(lien => utilisateur.value && lien.roles.includes(utilisateur.value.role)))
  const sections = computed(() => {
    const groupes = new Map<string, LienNavigation[]>()
    for (const lien of liens.value) {
      groupes.set(lien.section, [...(groupes.get(lien.section) ?? []), lien])
    }
    return [...groupes.entries()].map(([titre, elements]) => ({ titre, liens: elements, repliable: SECTIONS_REPLIABLES.includes(titre) }))
  })
  const liensDuBas = computed(() => {
    const enBas = liens.value.filter(lien => lien.enBas)
    /* Le doctorant n'a pas de menu latéral : une place de plus en bas */
    const places = utilisateur.value?.role === 'doctorant' ? 5 : 4
    return enBas.length >= 3 ? enBas.slice(0, places) : [...enBas, ...liens.value.filter(l => !l.enBas)].slice(0, places)
  })

  /* Le lien le plus précis gagne : « /actes/modeles » n'allume pas aussi « /actes ». */
  const estActif = (vers: string) => {
    if (vers === '/') return route.path === '/'
    const correspondants = liens.value.map(l => l.vers).filter(v => v !== '/' && (route.path === v || route.path.startsWith(`${v}/`)))
    return correspondants.length > 0 && vers === correspondants.sort((a, b) => b.length - a.length)[0]
  }

  return { liens, sections, liensDuBas, estActif }
}
