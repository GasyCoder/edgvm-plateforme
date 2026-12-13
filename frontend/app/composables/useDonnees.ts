import type { AsyncDataRequestStatus } from '#app'
import type { MultiWatchSources, Ref } from 'vue'

/** Réponses déjà reçues pendant cette visite (mémoire de l'onglet seulement, rien n'est écrit sur l'appareil). */
const memoire = new Map<string, { valeur: unknown, recue: number }>()
const DUREE = 10 * 60 * 1000

/** Après un enregistrement ou à la déconnexion : les écrans redemandent leurs données au lieu de montrer les anciennes. */
export function viderMemoire() {
  memoire.clear()
  oublierLectures()
}

interface Options<D> {
  default?: () => D
  watch?: MultiWatchSources
  immediate?: boolean
  /** Filtres qui ne sont pas dans l'adresse (onglet, page...) : chaque combinaison a sa réponse en mémoire */
  selon?: () => unknown
}

/**
 * Données d'un écran : comme `useAsyncData` (toujours « lazy »), mais un écran déjà vu se rouvre aussitôt avec sa dernière
 * réponse, puis s'actualise sans squelette ni voile. Pas pour un formulaire prérempli (« Modifier... ») : garder `useAsyncData`.
 */
export function useDonnees<T, D = undefined>(cle: string | (() => string), lire: () => Promise<T>, options: Options<D> = {}) {
  const route = useRoute()
  const { default: defaut, selon, ...reste } = options
  const signature = () => JSON.stringify([toValue(cle), route.fullPath, selon?.()])
  const enMemoire = () => {
    const reponse = memoire.get(signature())
    return reponse && Date.now() - reponse.recue < DUREE ? reponse.valeur as T : undefined
  }

  /* Première actualisation d'un écran rouvert : silencieuse */
  const silencieuse = ref(enMemoire() !== undefined)

  async function lireEtRetenir() {
    const place = signature()
    try {
      const { reponse, ancienne } = avecAnciennes(lire)
      const valeur = await reponse
      /* Préparée il y a un moment : montrée tout de suite, puis actualisée sans squelette ni voile */
      if (ancienne) setTimeout(() => { silencieuse.value = true; refresh() })
      memoire.set(place, { valeur, recue: Date.now() })
      return valeur
    }
    catch (erreur) {
      /* Réseau coupé : l'écran garde ce qu'il montre. Refus ou adresse introuvable : on oublie. */
      if ((erreur as { statusCode?: number }).statusCode) memoire.delete(place)
      throw erreur
    }
    finally {
      silencieuse.value = false
    }
  }

  const { data, status, error, refresh } = useAsyncData(cle, lireEtRetenir, { ...reste, lazy: true, default: () => (enMemoire() ?? defaut?.()) as never })

  return {
    data: data as Ref<T | D>,
    status: computed<AsyncDataRequestStatus>(() => silencieuse.value && (status.value === 'pending' || status.value === 'idle') ? 'success' : status.value),
    error,
    refresh,
  }
}
