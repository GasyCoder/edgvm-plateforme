/**
 * État de la liaison, montré par BandeauReseau : hors ligne, ou réponse du serveur qui tarde.
 * Chaque appel à l'API est suivi par useApi (debutAppel, finAppel) ; le reste vient du navigateur (événements online, offline).
 */
const horsLigne = ref(false)
const lent = ref(false)
/** Au-delà, la connexion est jugée lente (la plupart des réponses arrivent en moins d'une seconde) */
const LENT = 5000
const enAttente = new Map<object, number>()
let minuterie: ReturnType<typeof setInterval> | undefined

function verifier() {
  const maintenant = Date.now()
  lent.value = [...enAttente.values()].some(debut => maintenant - debut > LENT)
  if (!enAttente.size && minuterie) {
    clearInterval(minuterie)
    minuterie = undefined
  }
}

export function debutAppel(appel: object) {
  enAttente.set(appel, Date.now())
  minuterie ??= setInterval(verifier, 1000)
}

export function finAppel(appel: object) {
  if (enAttente.delete(appel)) verifier()
}

/** Branché une fois au démarrage (plugin reseau.client.ts) ; « retour » est appelé quand la connexion revient. */
export function suivreLiaison(retour: () => void) {
  horsLigne.value = !navigator.onLine
  addEventListener('offline', () => { horsLigne.value = true })
  addEventListener('online', () => {
    const etaitHorsLigne = horsLigne.value
    horsLigne.value = false
    if (etaitHorsLigne) retour()
  })
}

export function useReseau() {
  return { horsLigne: readonly(horsLigne), lent: readonly(lent) }
}
