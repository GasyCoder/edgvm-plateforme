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
