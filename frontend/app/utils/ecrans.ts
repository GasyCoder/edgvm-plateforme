import type { Role, Utilisateur } from '~/types'

/**
 * Lectures que fait chaque écran à son ouverture (sans filtre), l'essentiel en premier : elles partent dès le clic,
 * ou dès le survol du lien. Une adresse oubliée ou changée ne casse rien : l'écran la demande lui-même, comme avant.
 */
const ECRANS: Record<Role, Record<string, string[]>> = {
  super_admin: {
    '/': ['/api/tableau-de-bord'],
    '/doctorants': ['/api/doctorants?page=1&par_page=20', '/api/doctorants/compteurs', '/api/types-frais?actifs=1', '/api/modeles-actes/disponibles'],
    '/candidats': ['/api/candidats?page=1', '/api/candidats/compteurs'],
    '/equipes': ['/api/equipes'],
    '/membres-equipe': ['/api/membres-equipe?page=1'],
    '/encadrants': ['/api/encadrements'],
    '/indemnites-seance': ['/api/indemnites-seance'],
    '/seances': ['/api/seances?periode=a_venir'],
    '/messages': ['/api/diffusions?onglet=envoyes&page=1'],
    '/evaluations': ['/api/evaluations?onglet=a_notifier&page=1', '/api/evaluations/compte'],
    '/paiements': ['/api/paiements/situation?page=1&par_page=20', '/api/paiements/statistiques', '/api/types-frais?actifs=1'],
    '/actes': ['/api/actes?page=1', '/api/modeles-actes/disponibles'],
    '/demandes': ['/api/demandes-documents?onglet=en_attente&page=1', '/api/demandes-documents/compte'],
    '/actes/modeles': ['/api/modeles-actes', '/api/reglages-actes'],
    '/documents': ['/api/documents-ecole'],
    '/documents/fiches-inscription': ['/api/fiches-inscription?page=1'],
    '/documents/comite-suivi': ['/api/formulaires-comite?page=1'],
    '/anomalies': ['/api/anomalies?statut=a_traiter&page=1', '/api/anomalies/compte'],
    '/utilisateurs': ['/api/comptes?page=1'],
    '/parametres': ['/api/types-frais', '/api/reglages-application'],
    '/annees': ['/api/annees'],
  },
  membre_ead: {
    '/': ['/api/tableau-de-bord'],
    '/doctorants': ['/api/doctorants?page=1&par_page=20', '/api/doctorants/compteurs'],
    '/equipes': ['/api/equipes'],
    '/seances': ['/api/seances?periode=a_venir'],
    '/actes': ['/api/actes?page=1'],
    '/documents': ['/api/documents-ecole'],
  },
  doctorant: {
    '/': ['/api/mon-espace'],
    '/seances': ['/api/seances?periode=a_venir'],
    '/actes': ['/api/actes?page=1', '/api/demandes-documents'],
    '/documents': ['/api/documents-ecole', '/api/documents-niveau'],
  },
}

/** Barre du haut et menu : lus au démarrage */
const COMMUNES: Record<Role, string[]> = {
  super_admin: ['/api/notifications', '/api/anomalies/compte', '/api/evaluations/compte', '/api/demandes-documents/compte', '/api/declarations-versements/compte', '/api/equipes', '/api/annees'],
  membre_ead: ['/api/notifications', '/api/equipes', '/api/annees'],
  doctorant: ['/api/notifications', '/api/annees'],
}

/** Écrans préparés pendant que l'application est au repos : la liste et ses compteurs (un ou deux appels en tout) */
const AU_REPOS: Record<Role, string[]> = {
  super_admin: ['/', '/doctorants', '/candidats', '/equipes', '/membres-equipe', '/encadrants', '/seances', '/messages', '/evaluations', '/paiements', '/actes', '/demandes', '/anomalies', '/utilisateurs', '/parametres'],
  membre_ead: ['/', '/doctorants', '/equipes', '/seances', '/actes', '/documents'],
  doctorant: ['/', '/mon-dossier', '/paiements', '/seances', '/actes', '/documents'],
}

function lecturesFiche(chemin: string, { role }: Utilisateur): string[] {
  const [, rubrique, id, reste] = chemin.split('/')
  if (!id || reste) return []
  if (rubrique === 'doctorants' && /^[0-9a-f-]{36}$/.test(id)) {
    return [
      `/api/doctorants/${id}`,
      `/api/doctorants/${id}/pieces`,
      `/api/doctorants/${id}/proces-verbaux`,
      `/api/actes?doctorant=${id}&par_page=50`,
      ...(role === 'super_admin' ? [`/api/doctorants/${id}/finances`, `/api/anomalies?doctorant=${id}&par_page=50`, '/api/modeles-actes/disponibles', '/api/types-frais?actifs=1'] : []),
    ]
  }
  return ['equipes', 'seances'].includes(rubrique!) && /^\d+$/.test(id) ? [`/api/${rubrique}/${id}`] : []
}

/** Lectures d'une adresse de l'interface. Avec un filtre dans l'adresse, l'écran demande autre chose : rien n'est préparé. */
export function lecturesEcran(adresse: string, utilisateur: Utilisateur): string[] {
  const [chemin = '/', filtres] = adresse.split('#')[0]!.split('?')
  if (filtres) return []
  const { role, doctorant_id: dossier } = utilisateur
  if (role === 'doctorant' && dossier) {
    if (chemin === '/mon-dossier') return [`/api/doctorants/${dossier}`, `/api/doctorants/${dossier}/proces-verbaux`]
    if (chemin === '/paiements') return [`/api/doctorants/${dossier}/finances`]
  }
  return ECRANS[role][chemin] ?? (role === 'doctorant' ? [] : lecturesFiche(chemin, utilisateur))
}

export const lecturesCommunes = (utilisateur: Utilisateur): string[] => COMMUNES[utilisateur.role]

export const lecturesAuRepos = (utilisateur: Utilisateur, ouverte: string): string[] =>
  AU_REPOS[utilisateur.role].filter(chemin => chemin !== ouverte).flatMap(chemin => lecturesEcran(chemin, utilisateur).slice(0, 2))
