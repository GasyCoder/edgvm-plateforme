import type { FetchError } from 'ofetch'

function lireCookie(nom: string): string | null {
  const ligne = document.cookie.split('; ').find(morceau => morceau.startsWith(`${nom}=`))
  return ligne ? decodeURIComponent(ligne.slice(nom.length + 1)) : null
}

/**
 * Appels à l'API Laravel (même adresse que l'interface) avec la session Sanctum et le jeton CSRF.
 */
export function useApi() {
  return $fetch.create({
    credentials: 'include',
    headers: { Accept: 'application/json' },
    onRequest({ options }) {
      const jeton = lireCookie('XSRF-TOKEN')
      if (jeton) {
        options.headers.set('X-XSRF-TOKEN', jeton)
      }
    },
    onResponse({ options, response }) {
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

/** Premier message d'erreur de chaque champ renvoyé par Laravel (422). */
export function erreursDeValidation(erreur: unknown): Record<string, string> {
  const donnees = (erreur as FetchError)?.data as { errors?: Record<string, string[]> } | undefined
  return Object.fromEntries(Object.entries(donnees?.errors ?? {}).map(([champ, messages]) => [champ, messages[0] ?? '']))
}

/** Message lisible pour une erreur d'API (toast). */
export function messageErreur(erreur: unknown, parDefaut = 'Une erreur est survenue. Réessayez.'): string {
  const reponse = erreur as FetchError
  if (reponse?.statusCode === 403) return 'Accès refusé.'
  if (reponse?.statusCode === 419) return 'Votre session a expiré. Rechargez la page.'
  if (reponse?.statusCode === 429) return (reponse.data as { message?: string } | undefined)?.message || 'Trop de tentatives. Patientez une minute.'
  return (reponse?.data as { message?: string } | undefined)?.message || parDefaut
}

/** Adresse de la plateforme à rouvrir après la connexion : jamais un autre site (« //site », « /\site »). */
export function adresseInterne(adresse: unknown): string {
  return typeof adresse === 'string' && /^\/(?![/\\])/.test(adresse) && !/[\u0000-\u001f]/.test(adresse) ? adresse : '/'
}
