import type { AnneeUniversitaire, Equipe, Ressource } from '~/types'

const DUREE = 10 * 60 * 1000
const lues: Record<string, { recue: number, version: number }> = {}

/**
 * Équipes d'accueil et années universitaires (listes des formulaires et des filtres) : gardées 10 minutes d'un écran à l'autre,
 * relues après un enregistrement.
 * Un doctorant n'a pas accès à la liste des équipes : elle n'est pas demandée pour lui.
 */
export function useReferentiels() {
  const api = useApi()
  const { estDoctorant } = useAuth()
  /** Déjà lue, et rien n'a été enregistré depuis : pas de nouvel appel à l'ouverture d'un écran */
  const commun = {
    lazy: true,
    dedupe: 'defer' as const,
    getCachedData: (cle: string, application: ReturnType<typeof useNuxtApp>, { cause }: { cause: string }) =>
      cause === 'initial' && lues[cle] && lues[cle].version === versionMemoire() && Date.now() - lues[cle].recue < DUREE ? application.payload.data[cle] : undefined,
  }
  async function lire<T>(cle: string, adresse: string): Promise<T[]> {
    const version = versionMemoire()
    const { data } = await api<Ressource<T[]>>(adresse)
    lues[cle] = { recue: Date.now(), version }
    return data
  }
  const equipes = useAsyncData('ref-equipes', () => lire<Equipe>('ref-equipes', '/api/equipes'), { ...commun, default: () => [] as Equipe[], immediate: !estDoctorant.value })
  const annees = useAsyncData('ref-annees', () => lire<AnneeUniversitaire>('ref-annees', '/api/annees'), { ...commun, default: () => [] as AnneeUniversitaire[] })
  const anneeCourante = computed(() => annees.data.value.find(annee => annee.est_courante) ?? null)

  return { equipes: equipes.data, annees: annees.data, anneeCourante, rafraichirEquipes: equipes.refresh, rafraichirAnnees: annees.refresh }
}
