/** Cloudflare Turnstile : script officiel, chargé seulement sur les formulaires protégés. */
const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
const DELAI_SCRIPT = 30_000

export type FormulaireProtege = 'connexion' | 'activation' | 'mot-de-passe'

export interface OptionsTurnstile {
  'sitekey': string
  'action': FormulaireProtege
  'theme': 'light' | 'dark'
  'language': string
  'size': 'flexible' | 'compact'
  'appearance': 'always'
  'response-field': boolean
  'refresh-expired': 'auto'
  'callback': (jeton: string) => void
  'expired-callback': () => void
  'error-callback': (code: string) => boolean
  'before-interactive-callback': () => void
  'after-interactive-callback': () => void
  'unsupported-callback': () => void
}

export interface ApiTurnstile {
  render: (element: HTMLElement, options: OptionsTurnstile) => string | undefined
  reset: (id: string) => void
  remove: (id: string) => void
}

declare global {
  interface Window { turnstile?: ApiTurnstile }
}

let chargement: Promise<ApiTurnstile> | null = null

/** Charge le script une seule fois ; après un échec (réseau coupé), un nouvel appel recommence. */
export function chargerTurnstile(): Promise<ApiTurnstile> {
  if (window.turnstile) return Promise.resolve(window.turnstile)

  chargement ??= new Promise<ApiTurnstile>((resoudre, rejeter) => {
    const script = document.createElement('script')
    const abandonner = () => {
      clearTimeout(delai)
      script.remove()
      chargement = null
      rejeter(new Error('Script Turnstile indisponible'))
    }
    const delai = setTimeout(abandonner, DELAI_SCRIPT)
    script.src = SCRIPT
    script.async = true
    script.onerror = abandonner
    script.onload = () => {
      if (!window.turnstile) return abandonner()
      clearTimeout(delai)
      resoudre(window.turnstile)
    }
    document.head.append(script)
  })

  return chargement
}

/** Même forme qu'une erreur de validation de l'API : les formulaires l'affichent sans cas particulier. */
export function erreurTurnstile(message: string): Error {
  return Object.assign(new Error(message), { statusCode: 422, data: { message, errors: { turnstile: [message] } } })
}
