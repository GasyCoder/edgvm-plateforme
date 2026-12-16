<script setup lang="ts">
import { RotateCw } from '@lucide/vue'

/**
 * Protection anti-robot d'un formulaire public (Cloudflare Turnstile). Toujours visible : Cloudflare valide seul, ou demande de cocher la case.
 * Le formulaire appelle `jeton()` à l'envoi, puis `renouveler()` après un refus : un jeton ne sert qu'une fois.
 * Sans clé dans les réglages du serveur, le composant ne fait rien.
 */
const props = defineProps<{ formulaire: FormulaireProtege, erreur?: string }>()

const DELAI_JETON = 25_000
/** Cloudflare refuse un jeton de plus de 5 minutes. Sur un téléphone mis en veille, il n'est pas toujours remplacé à temps. */
const AGE_MAX = 240_000
const { application, estSombre } = useApplication()
const cle = computed(() => application.value.turnstile || null)

const cadre = ref<HTMLElement | null>(null)
const interactif = ref(false)
const panne = ref('')
let api: ApiTurnstile | null = null
let widget: string | undefined
let courant = ''
let recuLe = 0
let demontee = false
let attente: { resoudre: (jeton: string) => void, rejeter: (erreur: Error) => void, delai?: ReturnType<typeof setTimeout> } | null = null

function recevoir(jeton: string) {
  courant = jeton
  recuLe = Date.now()
  panne.value = ''
  clearTimeout(attente?.delai)
  attente?.resoudre(jeton)
  attente = null
}

function echouer(message: string) {
  courant = ''
  panne.value = message
  clearTimeout(attente?.delai)
  attente?.rejeter(erreurTurnstile(message))
  attente = null
}

/** Le délai ne court pas pendant que la personne répond à la vérification. */
function minuter() {
  if (!attente) return
  clearTimeout(attente.delai)
  attente.delai = interactif.value ? undefined : setTimeout(() => echouer('La vérification anti-robot prend trop de temps. Vérifiez votre connexion, puis réessayez.'), DELAI_JETON)
}

async function afficher() {
  retirer()
  panne.value = ''
  if (!cle.value || !cadre.value) return
  try {
    api = await chargerTurnstile()
  }
  catch {
    return echouer('La vérification anti-robot n\'a pas pu se charger. Vérifiez votre connexion, puis réessayez.')
  }
  if (demontee || !cadre.value || !cle.value || widget) return
  widget = api.render(cadre.value, {
    'sitekey': cle.value,
    'action': props.formulaire,
    'theme': estSombre.value ? 'dark' : 'light',
    'language': 'fr',
    /* Le cadre large demande 300 px : version compacte sur un petit téléphone */
    'size': cadre.value.clientWidth < 300 ? 'compact' : 'flexible',
    'appearance': 'always',
    'response-field': false,
    'refresh-expired': 'auto',
    'callback': recevoir,
    'expired-callback': () => { courant = '' },
    'error-callback': () => {
      echouer('La vérification anti-robot a échoué. Réessayez.')
      return true
    },
    'before-interactive-callback': () => { interactif.value = true; minuter() },
    'after-interactive-callback': () => { interactif.value = false; minuter() },
    'unsupported-callback': () => echouer('Ce navigateur est trop ancien pour la vérification anti-robot. Mettez-le à jour, ou utilisez-en un autre.'),
  })
}

function retirer() {
  if (widget) api?.remove(widget)
  widget = undefined
  courant = ''
  interactif.value = false
}

/** Jeton à joindre à l'envoi (undefined si la protection est inactive). Attend la fin de la vérification si besoin. */
async function jeton(): Promise<string | undefined> {
  if (!cle.value) return undefined
  if (courant && Date.now() - recuLe < AGE_MAX) return courant
  const perime = !!courant

  const attendu = new Promise<string>((resoudre, rejeter) => { attente = { resoudre, rejeter } })
  minuter()
  if (panne.value || !widget) afficher()
  else if (perime) renouveler()
  return attendu
}

/** Après un envoi : le jeton est consommé, il en faut un autre. */
function renouveler() {
  courant = ''
  if (widget) api?.reset(widget)
}

onMounted(() => watch([cle, estSombre], afficher, { immediate: true }))
onBeforeUnmount(() => {
  demontee = true
  clearTimeout(attente?.delai)
  attente = null
  retirer()
})

defineExpose({ jeton, renouveler })
</script>

<template>
  <div v-if="cle" class="grid gap-2">
    <div ref="cadre" :class="{ 'min-h-[65px]': !panne }" />
    <p v-if="panne || erreur" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-destructive" role="alert">
      {{ panne || erreur }}
      <button v-if="panne" type="button" class="inline-flex items-center gap-1.5 font-medium text-brand-700 hover:underline" @click="afficher">
        <RotateCw class="size-4" /> Réessayer
      </button>
    </p>
  </div>
</template>
