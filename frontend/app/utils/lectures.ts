/**
 * Lectures de l'API partagées et préparées d'avance (mémoire de l'onglet seulement, rien n'est écrit sur l'appareil).
 * - La même lecture demandée par plusieurs blocs ne part qu'une fois.
 * - Les données d'un écran peuvent être demandées avant son ouverture (`anticiper`) : `useApi` les prend ici au lieu d'attendre le réseau.
 * Tout est oublié après un enregistrement et à la déconnexion (`viderMemoire`).
 */
interface Reponse { valeur: unknown, recue: number, servie?: number }

/** Lue il y a moins de 30 s : servie telle quelle. Plus ancienne : montrée, puis actualisée aussitôt (`useDonnees`). */
const FRAICHE = 30_000
const GARDEE = 10 * 60_000
/** Après sa première utilisation, encore servie 3 s : deux blocs du même écran ne refont pas le même appel */
const REPRISE = 3000
/** Limite du serveur pour un lot (LotRequest) */
const PAR_LOT = 12

const recues = new Map<string, Reponse>()
const enCours = new Map<string, Promise<Reponse | null>>()
let generation = 0
/* Posés le temps d'un appel de `avecAnciennes`, sans jamais attendre entre les deux */
let anciennesAcceptees = false
let ancienneServie = false

/** Change à chaque enregistrement : ce qui a été lu avant est peut-être dépassé */
export const versionMemoire = () => generation

export function oublierLectures() {
  generation++
  recues.clear()
  enCours.clear()
}

/** Même adresse, mêmes filtres, dans n'importe quel ordre */
function cleLecture(adresse: string, filtres?: Record<string, unknown>): string {
  const [chemin, texte] = adresse.split('?')
  const parametres = new URLSearchParams(texte)
  for (const [nom, valeur] of Object.entries(filtres ?? {})) {
    if (valeur === undefined) continue
    for (const element of Array.isArray(valeur) ? valeur : [valeur]) parametres.append(nom, String(element))
  }
  parametres.sort()
  return `${chemin}?${parametres}`
}

/** Réponse déjà là, sinon lecture déjà partie, sinon appel. Une réponse préparée ne sert qu'à l'ouverture : l'actualisation relit le serveur. */
export function lecturePartagee<T>(adresse: string, filtres: Record<string, unknown> | undefined, appeler: () => Promise<T>): Promise<T> {
  const cle = cleLecture(adresse, filtres)
  const prete = recues.get(cle)
  if (prete) {
    const maintenant = Date.now()
    const age = maintenant - prete.recue
    if (prete.servie ? maintenant - prete.servie < REPRISE : age < FRAICHE) {
      prete.servie ??= maintenant
      return Promise.resolve(structuredClone(prete.valeur) as T)
    }
    if (prete.servie || age >= GARDEE) recues.delete(cle)
    else if (anciennesAcceptees) {
      ancienneServie = true
      recues.delete(cle)
      return Promise.resolve(prete.valeur as T)
    }
  }

  const partie = enCours.get(cle)
  if (partie) {
    return partie.then((reponse) => {
      if (!reponse) return appeler()
      /* Chacun a sa copie */
      reponse.servie ??= Date.now()
      return structuredClone(reponse.valeur) as T
    })
  }

  const appel = appeler()
  const suivie = appel.then(valeur => ({ valeur, recue: Date.now() }), () => null)
  enCours.set(cle, suivie)
  suivie.then(() => { if (enCours.get(cle) === suivie) enCours.delete(cle) })
  return appel
}

/** Lecture qui accepte une réponse préparée il y a plus de 30 s ; `ancienne` demande alors une actualisation. */
export function avecAnciennes<T>(lire: () => Promise<T>): { reponse: Promise<T>, ancienne: boolean } {
  anciennesAcceptees = true
  ancienneServie = false
  try {
    return { reponse: lire(), ancienne: ancienneServie }
  }
  finally {
    anciennesAcceptees = false
  }
}

/**
 * Une lecture préparée qui ne répond pas est abandonnée : l'écran qui l'attendait refait alors son propre appel, au lieu d'attendre
 * sans fin une liaison figée. Celles que l'utilisateur attend comptent pour le bandeau « Connexion lente » ; celles du repos, non.
 */
async function demander(adresse: string, discret: boolean): Promise<{ statut: number, corps: unknown } | null> {
  const suivi = {}
  if (!discret) debutAppel(suivi)
  try {
    const reponse = await fetch(adresse, {
      credentials: 'include',
      headers: { 'Accept': 'application/json', 'X-Compression': 'gzip' },
      ...(discret ? { priority: 'low' } : {}),
      ...(typeof AbortSignal.timeout === 'function' ? { signal: AbortSignal.timeout(discret ? 60_000 : 20_000) } : {}),
    })
    return { statut: reponse.status, corps: reponse.ok ? await reponse.json() : null }
  }
  catch {
    return null
  }
  finally {
    finAppel(suivi)
  }
}

/**
 * Demande ces lectures sans les attendre : la première seule (l'essentiel de l'écran), les autres ensemble en un appel (`/api/lot`).
 * Un refus ou une coupure ne se voit pas : l'écran refait simplement son appel, avec sa gestion d'erreur habituelle.
 */
export function anticiper(adresses: string[], { discret = false } = {}): void {
  const utiles = [...new Set(adresses)].filter((adresse) => {
    const cle = cleLecture(adresse)
    const prete = recues.get(cle)
    return !enCours.has(cle) && (!prete || !!prete.servie || Date.now() - prete.recue >= FRAICHE)
  })
  const lots = discret ? [] : utiles.splice(0, 1).map(adresse => [adresse])
  while (utiles.length) lots.push(utiles.splice(0, PAR_LOT))

  for (const lot of lots) {
    const depart = generation
    const reponses = lot.length === 1
      ? demander(lot[0]!, discret).then(reponse => [reponse])
      : demander(`/api/lot?${lot.map(adresse => `u[]=${encodeURIComponent(adresse)}`).join('&')}`, discret)
          .then(reponse => (reponse?.corps as { data: Array<{ statut: number, corps: unknown }> } | null)?.data ?? [])

    lot.forEach((adresse, rang) => {
      const cle = cleLecture(adresse)
      const lecture = reponses.then((liste) => {
        const reponse = liste[rang]
        /* Un enregistrement a eu lieu entre-temps : cette réponse est peut-être déjà fausse */
        if (reponse?.statut !== 200 || depart !== generation) return null
        const gardee = { valeur: reponse.corps, recue: Date.now() }
        recues.set(cle, gardee)
        return gardee
      })
      enCours.set(cle, lecture)
      lecture.then(() => { if (enCours.get(cle) === lecture) enCours.delete(cle) })
    })
  }
}
