<script setup lang="ts">
import { ExternalLink, FileText, RotateCw, ZoomIn, ZoomOut } from '@lucide/vue'
import { useElementSize } from '@vueuse/core'

/**
 * Reçu envoyé par un doctorant, à lire sans quitter la page : photo à agrandir, tourner et déplacer, ou PDF.
 */
defineProps<{ fichier: { nom: string, est_image: boolean, url: string } }>()

const ZOOMS = [1, 1.5, 2, 3, 4]
const cadre = ref<HTMLElement | null>(null)
const { width: largeur, height: hauteur } = useElementSize(cadre)
const niveau = ref(0)
const angle = ref(0)
const decalage = reactive({ x: 0, y: 0 })
const taille = reactive({ l: 0, h: 0 })
const illisible = ref(false)
const zoom = computed(() => ZOOMS[niveau.value]!)

function changerZoom(pas: number) {
  niveau.value = Math.min(ZOOMS.length - 1, Math.max(0, niveau.value + pas))
  if (!niveau.value) Object.assign(decalage, { x: 0, y: 0 })
}
function tourner() {
  angle.value += 90
  Object.assign(decalage, { x: 0, y: 0 })
}
function charge(e: Event) {
  const image = e.target as HTMLImageElement
  Object.assign(taille, { l: image.naturalWidth, h: image.naturalHeight })
}

/* Une photo tournée d'un quart de tour est remise à la taille du cadre */
const ajustement = computed(() => {
  if (angle.value % 180 === 0 || !taille.l || !largeur.value) return 1
  return Math.min(largeur.value / taille.h, hauteur.value / taille.l) / Math.min(largeur.value / taille.l, hauteur.value / taille.h)
})
const style = computed(() => ({ transform: `translate(${decalage.x}px, ${decalage.y}px) rotate(${angle.value}deg) scale(${zoom.value * ajustement.value})` }))

/* Photo agrandie : elle se déplace à la souris ou au doigt, sans sortir du cadre */
const deplace = ref(false)
function deplacer(e: PointerEvent) {
  if (!deplace.value) return
  const limite = (cote: number) => cote * (zoom.value - 1) / 2
  decalage.x = Math.max(-limite(largeur.value), Math.min(limite(largeur.value), decalage.x + e.movementX))
  decalage.y = Math.max(-limite(hauteur.value), Math.min(limite(hauteur.value), decalage.y + e.movementY))
}
function saisir(e: PointerEvent) {
  if (!niveau.value) return
  deplace.value = true
  ;(e.currentTarget as HTMLElement).setPointerCapture(e.pointerId)
}
const bouton = 'flex size-9 items-center justify-center rounded-md text-slate-600 outline-none hover:bg-gray-100 hover:text-slate-900 focus-visible:ring-2 focus-visible:ring-brand-500 disabled:opacity-40 disabled:hover:bg-transparent'
</script>

<template>
  <section class="flex min-h-0 flex-col bg-gray-50" aria-label="Reçu envoyé">
    <div class="flex h-12 flex-none items-center gap-1 border-b border-gray-200 bg-white px-3">
      <p class="min-w-0 flex-1 truncate text-[0.8rem] text-slate-500" :title="fichier.nom">{{ fichier.nom }}</p>
      <template v-if="fichier.est_image && !illisible">
        <button type="button" :class="bouton" aria-label="Réduire" title="Réduire" :disabled="!niveau" @click="changerZoom(-1)"><ZoomOut class="size-4.5" /></button>
        <button type="button" :class="bouton" aria-label="Agrandir" title="Agrandir" :disabled="niveau === ZOOMS.length - 1" @click="changerZoom(1)"><ZoomIn class="size-4.5" /></button>
        <button type="button" :class="bouton" aria-label="Tourner" title="Tourner" @click="tourner"><RotateCw class="size-4.5" /></button>
      </template>
      <a :href="fichier.url" target="_blank" rel="noopener" :class="bouton" aria-label="Ouvrir dans un onglet" title="Ouvrir dans un onglet"><ExternalLink class="size-4.5" /></a>
    </div>

    <div
      v-if="fichier.est_image && !illisible" ref="cadre" class="relative min-h-0 flex-1 select-none overflow-hidden"
      :class="niveau ? (deplace ? 'cursor-grabbing touch-none' : 'cursor-grab touch-none') : 'cursor-zoom-in'"
      @pointerdown="saisir" @pointermove="deplacer" @pointerup="deplace = false" @pointercancel="deplace = false" @click="!niveau && changerZoom(2)"
    >
      <img :src="fichier.url" alt="Reçu envoyé par le doctorant" draggable="false" class="absolute inset-0 size-full object-contain" :class="deplace ? '' : 'transition-transform duration-150'" :style="style" @load="charge" @error="illisible = true">
    </div>
    <template v-else>
      <iframe v-if="!illisible" :src="`${fichier.url}#navpanes=0`" title="Reçu envoyé par le doctorant" class="min-h-0 w-full flex-1 max-md:hidden" />
      <!-- Un téléphone n'affiche pas un PDF dans la page -->
      <a :href="fichier.url" target="_blank" rel="noopener" class="flex flex-1 flex-col items-center justify-center gap-2 p-4 text-sm font-medium text-brand-800 underline-offset-2 hover:underline" :class="illisible ? '' : 'md:hidden'"><FileText class="size-8" aria-hidden="true" /> Ouvrir le reçu</a>
    </template>
  </section>
</template>
