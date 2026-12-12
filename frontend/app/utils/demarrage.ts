import type { Utilisateur } from '~/types'

/** Réponse d'un appel lancé par la page avant l'application (script en tête, voir nuxt.config.ts). */
interface AppelAnticipe { statut: number, corps: unknown }

declare global {
  interface Window { __demarrage?: Partial<Record<'application' | 'moi', Promise<AppelAnticipe | null>>> }
}

/**
 * Réponse anticipée de « /api/application » ou « /api/moi », demandée pendant le chargement des scripts : ne sert qu'une fois.
 * null si l'appel n'a pas été lancé ou a échoué : l'appel normal prend le relais.
 */
export async function reponseAnticipee(nom: 'application' | 'moi'): Promise<AppelAnticipe | null> {
  const appel = window.__demarrage?.[nom]
  if (!appel) return null
  delete window.__demarrage![nom]
  return await appel
}

/*
 * Compte ouvert sur cet appareil : l'interface s'affiche sans attendre « /api/moi », qui confirme ensuite.
 * Ce n'est qu'un affichage : chaque donnée reste contrôlée par l'API. Effacé à la déconnexion, oublié après 12 heures.
 */
const COMPTE = 'edgvm-compte'
const DUREE_COMPTE = 12 * 60 * 60 * 1000

export function retenirCompte(utilisateur: Utilisateur): void {
  try {
    localStorage.setItem(COMPTE, JSON.stringify({ utilisateur, le: Date.now() }))
  }
  catch { /* stockage indisponible : démarrage normal */ }
}

export function compteRetenu(): Utilisateur | null {
  try {
    const { utilisateur, le } = JSON.parse(localStorage.getItem(COMPTE) ?? 'null') as { utilisateur: Utilisateur, le: number }
    if (utilisateur?.id && utilisateur.role && Date.now() - le < DUREE_COMPTE) return utilisateur
  }
  catch { /* rien de retenu */ }
  oublierCompte()
  return null
}

export function oublierCompte(): void {
  try {
    localStorage.removeItem(COMPTE)
  }
  catch { /* stockage indisponible */ }
}
