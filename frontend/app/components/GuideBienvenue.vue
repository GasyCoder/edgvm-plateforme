<script setup lang="ts">
import { X } from '@lucide/vue'
import { Button } from '@/components/ui/button'

/**
 * Guide de bienvenue du doctorant : une bulle par point important, la zone concernée mise en lumière.
 * Lancé seul à la première visite ; « Passer » ou « Terminer » l'enregistre comme vu (sur tous les appareils).
 * Les cibles sont repérées par l'attribut data-guide ; la première visible est retenue (menu du bas sur mobile, logo sur grand écran).
 */
interface Etape { cibles: string[], titre: string, texte: string }

const ETAPES: Etape[] = [
  { cibles: [], titre: 'Bienvenue sur votre espace', texte: 'Tout votre parcours doctoral au même endroit. Voici l\'essentiel en quelques étapes.' },
  { cibles: ['tuile-dossier'], titre: 'Mon dossier', texte: 'Votre thèse, vos inscriptions, vos pièces jointes et votre identité.' },
  { cibles: ['tuile-paiements'], titre: 'Mes paiements', texte: 'Ce qui reste à payer, vos versements et vos reçus. Après un versement, envoyez votre reçu ici : la scolarité le vérifie.' },
  { cibles: ['tuile-seances'], titre: 'Mes séances', texte: 'Vos passages (date, heure, lieu, jury) et les soutenances annoncées.' },
  { cibles: ['tuile-actes'], titre: 'Mes actes', texte: 'Vos attestations et fiches signées, à télécharger. Vous pouvez aussi demander un document.' },
  { cibles: ['tuile-documents'], titre: 'Documents', texte: 'Les documents de l\'École : charte de thèse, fiche d\'inscription...' },
  { cibles: ['notifications'], titre: 'Notifications', texte: 'Les informations de l\'École arrivent ici, et aussi par e-mail.' },
  { cibles: ['menu-bas', 'logo'], titre: 'Retour à l\'accueil', texte: 'Depuis n\'importe quelle page, touchez « Accueil » pour retrouver vos cartes.' },
]

const api = useApi()
const { utilisateur } = useAuth()

const actif = ref(false)
const index = ref(0)
const zone = ref<{ top: number, left: number, width: number, height: number } | null>(null)
const bulle = ref<HTMLElement | null>(null)
const hauteurBulle = ref(190)
const largeurEcran = ref(0)
const hauteurEcran = ref(0)

const etape = computed(() => ETAPES[index.value]!)
const derniere = computed(() => index.value === ETAPES.length - 1)

function cible(): HTMLElement | null {
  for (const nom of etape.value.cibles) {
    const element = document.querySelector<HTMLElement>(`[data-guide="${nom}"]`)
    const r = element?.getBoundingClientRect()
    if (element && r && r.width > 0 && r.height > 0 && r.right > 0 && r.left < window.innerWidth) return element
  }
  return null
}

function mesurer() {
  largeurEcran.value = window.innerWidth
  hauteurEcran.value = window.innerHeight
  if (bulle.value) hauteurBulle.value = bulle.value.offsetHeight
  const r = cible()?.getBoundingClientRect()
  zone.value = r ? { top: r.top - 6, left: r.left - 6, width: r.width + 12, height: r.height + 12 } : null
}

async function placer() {
  await nextTick()
  const element = cible()
  if (element) {
    const r = element.getBoundingClientRect()
    if (r.top < 80 || r.bottom > window.innerHeight - 220) element.scrollIntoView({ block: 'center', behavior: 'smooth' })
  }
  mesurer()
  /* Après le défilement doux */
  setTimeout(mesurer, 350)
  bulle.value?.focus()
}

function demarrer() {
  index.value = 0
  actif.value = true
  placer()
}

function aller(pas: number) {
  const suivant = index.value + pas
  if (suivant < 0) return
  if (suivant >= ETAPES.length) return terminer()
  index.value = suivant
  placer()
}

async function terminer() {
  actif.value = false
  if (utilisateur.value && !utilisateur.value.guide_vu) {
    utilisateur.value.guide_vu = true
    await api('/api/moi/guide', { method: 'POST' }).catch(() => {})
  }
}

/* Bulle sous la zone s'il y a la place, sinon au-dessus ; centrée sans zone. Toujours dans l'écran. */
const styleBulle = computed(() => {
  const marge = 16
  const largeur = Math.min(360, largeurEcran.value - 2 * marge)
  const z = zone.value
  if (!z) return { width: `${largeur}px`, left: `${(largeurEcran.value - largeur) / 2}px`, top: `${Math.max(marge, (hauteurEcran.value - hauteurBulle.value) / 2)}px` }
  const left = Math.min(Math.max(marge, z.left + z.width / 2 - largeur / 2), largeurEcran.value - largeur - marge)
  const h = hauteurBulle.value
  if (hauteurEcran.value - (z.top + z.height) > h + 2 * marge) return { width: `${largeur}px`, left: `${left}px`, top: `${z.top + z.height + 12}px` }
  if (z.top - h - 12 >= marge) return { width: `${largeur}px`, left: `${left}px`, top: `${z.top - h - 12}px` }
  /* Cible haute : à côté, sinon en bas de l'écran */
  const haut = Math.min(Math.max(marge, z.top), hauteurEcran.value - h - marge)
  if (largeurEcran.value - (z.left + z.width) > largeur + 2 * marge) return { width: `${largeur}px`, left: `${z.left + z.width + 16}px`, top: `${haut}px` }
  return { width: `${largeur}px`, left: `${left}px`, top: `${hauteurEcran.value - h - marge}px` }
})

function touche(evenement: KeyboardEvent) {
  if (!actif.value) return
  if (evenement.key === 'Escape') terminer()
  else if (evenement.key === 'ArrowRight') aller(1)
  else if (evenement.key === 'ArrowLeft') aller(-1)
}

onMounted(() => {
  window.addEventListener('resize', mesurer)
  window.addEventListener('scroll', mesurer, { passive: true })
  window.addEventListener('keydown', touche)
})
onBeforeUnmount(() => {
  window.removeEventListener('resize', mesurer)
  window.removeEventListener('scroll', mesurer)
  window.removeEventListener('keydown', touche)
})

defineExpose({ demarrer })
</script>

<template>
  <Teleport to="body">
    <Transition enter-from-class="opacity-0" leave-to-class="opacity-0" enter-active-class="transition-opacity duration-200" leave-active-class="transition-opacity duration-150">
      <div v-if="actif" class="fixed inset-0 z-[70]">
        <!-- Voile, avec la zone concernée découpée -->
        <div
          v-if="zone"
          class="pointer-events-none fixed rounded-2xl ring-2 ring-brand-300 transition-all duration-300"
          :style="{ top: `${zone.top}px`, left: `${zone.left}px`, width: `${zone.width}px`, height: `${zone.height}px`, boxShadow: '0 0 0 9999px rgb(15 23 42 / 0.6)' }"
        />
        <div v-else class="fixed inset-0 bg-slate-900/60" />

        <div
          ref="bulle"
          role="dialog"
          aria-modal="true"
          aria-labelledby="titre-guide"
          aria-describedby="texte-guide"
          tabindex="-1"
          class="fixed rounded-2xl bg-card p-5 text-card-foreground shadow-lg outline-none transition-[top,left] duration-300"
          :style="styleBulle"
        >
          <button type="button" class="absolute right-3 top-3 rounded-full p-1.5 text-slate-400 hover:bg-gray-100 hover:text-slate-600" aria-label="Fermer le guide" @click="terminer">
            <X class="size-4" />
          </button>
          <p class="text-xs font-semibold text-brand-600">{{ index + 1 }} sur {{ ETAPES.length }}</p>
          <h2 id="titre-guide" class="mt-1 pr-6 text-lg font-semibold text-slate-800">{{ etape.titre }}</h2>
          <p id="texte-guide" class="mt-1.5 text-sm leading-relaxed text-slate-500">{{ etape.texte }}</p>

          <div class="mt-4 flex items-center gap-1.5" aria-hidden="true">
            <span v-for="(_, i) in ETAPES" :key="i" class="h-1.5 rounded-full transition-all" :class="i === index ? 'w-5 bg-brand-600' : 'w-1.5 bg-gray-200'" />
          </div>

          <div class="mt-4 flex items-center gap-2">
            <Button v-if="!derniere" variant="ghost" class="px-2 text-slate-500" @click="terminer">Passer</Button>
            <div class="ms-auto flex gap-2">
              <Button v-if="index > 0" variant="outline" @click="aller(-1)">Précédent</Button>
              <Button @click="aller(1)">{{ derniere ? 'Terminer' : 'Suivant' }}</Button>
            </div>
          </div>
        </div>
      </div>
    </Transition>
  </Teleport>
</template>
