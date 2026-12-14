import type { FetchError } from 'ofetch'

function lireCookie(nom: string): string | null {
  const ligne = document.cookie.split('; ').find(morceau => morceau.startsWith(`${nom}=`))
  return ligne ? decodeURIComponent(ligne.slice(nom.length + 1)) : null
}

/**
 * Appels à l'API Laravel (même adresse que l'interface) avec la session Sanctum et le jeton CSRF.
 * Une lecture passe par `lecturePartagee` : préparée d'avance ou déjà partie, elle ne refait pas le voyage.
 */
export function useApi() {
  const appel = creerAppel()
  const api = ((adresse, options) => {
    const lecture = typeof adresse === 'string' && (options?.method ?? 'GET').toUpperCase() === 'GET' && !options?.responseType && !options?.signal
    return lecture ? lecturePartagee(adresse, options?.query, () => appel(adresse, options)) : appel(adresse, options)
  }) as typeof appel
  return Object.assign(api, { raw: appel.raw, create: appel.create })
}

/** Délai d'une lecture (GET) avant abandon */
const DELAI_LECTURE = 30_000

function creerAppel() {
  return $fetch.create({
    credentials: 'include',
    /* Réponses compressées par Laravel : le serveur frontal ne lui transmet pas Accept-Encoding (CompresserReponse) */
    headers: { 'Accept': 'application/json', 'X-Compression': 'gzip' },
    onRequest({ options }) {
      const jeton = lireCookie('XSRF-TOKEN')
      if (jeton) {
        options.headers.set('X-XSRF-TOKEN', jeton)
      }
      /*
       * Une lecture sans réponse au bout de 30 s est abandonnée (puis refaite une fois par ofetch) : sur une liaison figée, l'écran
       * propose de réessayer au lieu d'attendre sans fin. Jamais pour un envoi : il a peut-être été enregistré, le refaire le doublerait.
       */
      if ((options.method ?? 'GET').toUpperCase() === 'GET' && !options.responseType && options.timeout === undefined) options.timeout = DELAI_LECTURE
      debutAppel(options)
    },
    onRequestError({ options }) {
      finAppel(options)
    },
    onResponse({ options, response }) {
      finAppel(options)
      /* Quelque chose vient d'être enregistré : les écrans gardés en mémoire ne sont plus à jour. */
      if (response.ok && (options.method ?? 'GET').toUpperCase() !== 'GET') viderMemoire()
    },
    async onResponseError({ request, response }) {
      if (response.status === 401 && !String(request).includes('/api/moi')) {
        oublierCompte()
        /* Plusieurs appels peuvent échouer ensemble : un seul renvoie à la connexion, avec l'adresse à rouvrir. */
        if (!useState('utilisateur').value) return
        useState('utilisateur').value = null
        const adresse = window.location.pathname + window.location.search
        await navigateTo({ path: '/connexion', query: { session: 'expiree', ...(adresse !== '/' ? { retour: adresse } : {}) } })
      }
      /* Maintenance activée pendant la session : l'écran de maintenance remplace la page. */
      if (response.status === 503 && (response._data as { maintenance?: boolean } | undefined)?.maintenance) {
        const { application } = useApplication()
        application.value = { ...application.value, maintenance: { active: true, message: (response._data as { message?: string }).message ?? '' } }
      }
    },
  })
}

/** Demande le cookie CSRF avant une connexion ou si la session a expiré. */
export async function preparerSession(): Promise<void> {
  await $fetch('/sanctum/csrf-cookie', { credentials: 'include' })
}

/** Envoi d'un formulaire public : le jeton posé par les premiers appels sert tout de suite, il n'est redemandé que s'il manque ou a expiré. */
export async function avecJeton<T>(envoyer: () => Promise<T>): Promise<T> {
  if (!lireCookie('XSRF-TOKEN')) await preparerSession()
  try {
    return await envoyer()
  }
  catch (erreur) {
    if ((erreur as FetchError)?.statusCode !== 419) throw erreur
    await preparerSession()
    return await envoyer()
  }
}

/** Premier message d'erreur de chaque champ renvoyé par Laravel (422). */
export function erreursDeValidation(erreur: unknown): Record<string, string> {
  const donnees = (erreur as FetchError)?.data as { errors?: Record<string, string[]> } | undefined
  return Object.fromEntries(Object.entries(donnees?.errors ?? {}).map(([champ, messages]) => [champ, messages[0] ?? '']))
}

/* Textes par défaut de Laravel, en anglais : jamais montrés tels quels */
const MESSAGES_ANGLAIS = /^(server error|unauthenticated|this action is unauthorized|not found|no query results|too many (attempts|requests)|csrf token mismatch|service unavailable|forbidden|unauthorized|page expired|method not allowed|the .+ (field|must|is) )/i

/**
 * Message lisible pour une erreur d'API (toast, bloc d'erreur) : la cause en mots simples et ce qu'il faut faire.
 * Le message du serveur est repris quand il est écrit pour l'utilisateur (refus expliqué, validation, conflit).
 */
export function messageErreur(erreur: unknown, parDefaut = 'Une erreur est survenue. Réessayez.'): string {
  const reponse = erreur as FetchError | undefined
  const texte = (reponse?.data as { message?: unknown } | undefined)?.message
  const message = typeof texte === 'string' && texte.trim() && !MESSAGES_ANGLAIS.test(texte.trim()) ? texte : ''

  if (!reponse?.statusCode) {
    /* Pas de réponse du tout : la liaison, pas la plateforme */
    if (reponse?.name !== 'FetchError') return parDefaut
    if (typeof navigator !== 'undefined' && !navigator.onLine) return 'Pas de connexion Internet. Vérifiez le Wi-Fi ou les données mobiles, puis réessayez.'
    const cause = (reponse.cause as { name?: string } | undefined)?.name
    if (cause === 'TimeoutError') return 'La connexion est trop lente : le serveur n\'a pas répondu à temps. Réessayez dans un instant.'
    if (cause === 'AbortError') return 'Demande interrompue. Réessayez.'
    return 'La plateforme est injoignable : la connexion est coupée ou instable. Réessayez dans un instant.'
  }

  switch (reponse.statusCode) {
    case 401: return 'Votre session a expiré. Reconnectez-vous.'
    case 403: return message || 'Vous n\'avez pas accès à cette action.'
    case 404: return message || 'Introuvable : l\'élément a peut-être été supprimé ou déplacé.'
    case 413: return 'Fichier trop lourd. Réduisez sa taille (photo plus petite, PDF compressé), puis réessayez.'
    case 419: return 'La page est restée ouverte trop longtemps. Rechargez-la, puis recommencez.'
    case 429: return message || 'Trop de demandes en peu de temps. Patientez une minute, puis réessayez.'
    case 500: return 'Erreur sur le serveur. Réessayez dans quelques minutes ; si elle revient, prévenez la scolarité.'
    case 503: return message || 'La plateforme est momentanément indisponible. Réessayez dans quelques minutes.'
    case 502:
    case 504:
    case 520:
    case 521:
    case 522:
    case 523:
    case 524: return 'Le serveur ne répond pas pour le moment. Réessayez dans quelques minutes.'
    default: return message || parDefaut
  }
}

/** Adresse de la plateforme à rouvrir après la connexion : jamais un autre site (« //site », « /\site »). */
export function adresseInterne(adresse: unknown): string {
  return typeof adresse === 'string' && /^\/(?![/\\])/.test(adresse) && !/[\u0000-\u001f]/.test(adresse) ? adresse : '/'
}
