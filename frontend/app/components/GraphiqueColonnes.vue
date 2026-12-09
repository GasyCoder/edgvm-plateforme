<script setup lang="ts">
import { useElementSize } from '@vueuse/core'

/**
 * Colonnes dans le temps (mois, années), empilées s'il y a plusieurs séries.
 * SVG dessiné à la main : fines colonnes au bout arrondi, 2 px d'espace entre deux parties,
 * infobulle au survol et au clavier, légende dès deux séries, chiffres en tableau.
 */
export interface SerieColonnes { cle: string, libelle: string, couleur: string }
export interface PointColonnes { cle: string, libelle: string, detail?: string, valeurs: Record<string, number> }

const props = withDefaults(defineProps<{
  series: SerieColonnes[]
  points: PointColonnes[]
  /** Valeur lisible (montant, nombre) */
  formater?: (valeur: number) => string
  /** Graduations de l'axe, plus courtes */
  formaterAxe?: (valeur: number) => string
  hauteur?: number
  description: string
}>(), {
  formater: (v: number) => v.toLocaleString('fr-FR'),
  formaterAxe: (v: number) => v.toLocaleString('fr-FR'),
  hauteur: 210,
})

const MARGE = { haut: 14, droite: 6, bas: 26, gauche: 40 }
const zone = ref<HTMLElement | null>(null)
const { width: largeur } = useElementSize(zone)

const total = (p: PointColonnes) => props.series.reduce((s, serie) => s + (p.valeurs[serie.cle] ?? 0), 0)
const vide = computed(() => props.points.every(p => total(p) === 0))

function graduations(max: number): number[] {
  if (max <= 0) return [0, 1]
  const brut = max / 4
  const puissance = 10 ** Math.floor(Math.log10(brut))
  const pas = Math.max(1, [1, 2, 2.5, 5, 10].map(m => m * puissance).find(p => p >= brut)!)
  return Array.from({ length: Math.ceil(max / pas) + 1 }, (_, i) => i * pas)
}

const dessin = computed(() => {
  const ticks = graduations(Math.max(...props.points.map(total), 0))
  const plafond = ticks[ticks.length - 1]!
  const hauteurUtile = props.hauteur - MARGE.haut - MARGE.bas
  const largeurUtile = Math.max(0, largeur.value - MARGE.gauche - MARGE.droite)
  const bande = props.points.length ? largeurUtile / props.points.length : 0
  const epaisseur = Math.max(4, Math.min(28, bande * 0.56))
  const y = (v: number) => MARGE.haut + hauteurUtile - (v / plafond) * hauteurUtile
  /* Un libellé d'axe sur deux (ou trois) quand la place manque */
  const saut = Math.max(1, Math.ceil(46 / Math.max(bande, 1)))
  return {
    ticks: ticks.map(t => ({ valeur: t, y: y(t) })),
    colonnes: props.points.map((p, i) => {
      const centre = MARGE.gauche + bande * i + bande / 2
      let base = y(0)
      const utiles = props.series.filter(s => (p.valeurs[s.cle] ?? 0) > 0)
      const morceaux = utiles.map((serie, rang) => {
        const h = ((p.valeurs[serie.cle] ?? 0) / plafond) * hauteurUtile
        const m = { cle: serie.cle, couleur: serie.couleur, x: centre - epaisseur / 2, l: epaisseur, y: base - h, h: Math.max(0.5, rang === 0 ? h : h - 2), dernier: rang === utiles.length - 1 }
        base -= h
        return m
      })
      return { point: p, centre, bande, morceaux, libelleVisible: i % saut === 0 }
    }),
  }
})

/** Rectangle au bout arrondi (4 px), carré sur la ligne de base */
function chemin(x: number, y: number, l: number, h: number, arrondi: boolean): string {
  const r = arrondi ? Math.min(4, l / 2, h) : 0
  return `M${x},${y + h}V${y + r}Q${x},${y} ${x + r},${y}H${x + l - r}Q${x + l},${y} ${x + l},${y + r}V${y + h}Z`
}

/* Infobulle (texte par interpolation Vue, jamais de HTML injecté) */
const infobulle = ref<{ x: number, y: number, point: PointColonnes } | null>(null)
function montrer(evenement: PointerEvent | FocusEvent, point: PointColonnes, centre: number) {
  const boite = zone.value!.getBoundingClientRect()
  const y = 'clientY' in evenement ? evenement.clientY - boite.top : MARGE.haut + 10
  infobulle.value = { x: centre, y, point }
}
const cacher = () => { infobulle.value = null }
</script>

<template>
  <div class="grid gap-3">
    <ul v-if="series.length > 1" class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600" aria-label="Légende">
      <li v-for="s in series" :key="s.cle" class="inline-flex items-center gap-1.5"><span class="size-2.5 rounded-sm" :style="{ background: s.couleur }" />{{ s.libelle }}</li>
    </ul>

    <div ref="zone" class="relative w-full">
      <p v-if="vide" class="flex items-center justify-center rounded-md bg-gray-50 text-sm text-slate-400" :style="{ height: `${hauteur}px` }">Aucune donnée pour le moment.</p>
      <svg v-else-if="largeur" :width="largeur" :height="hauteur" role="img" :aria-label="description">
        <g aria-hidden="true">
          <g v-for="t in dessin.ticks" :key="t.valeur">
            <line :x1="MARGE.gauche" :x2="largeur - MARGE.droite" :y1="t.y" :y2="t.y" :stroke="t.valeur === 0 ? '#94a3b8' : '#eef0f3'" stroke-width="1" />
            <text :x="MARGE.gauche - 6" :y="t.y + 3.5" text-anchor="end" class="fill-slate-400 text-[10px] tabular-nums">{{ formaterAxe(t.valeur) }}</text>
          </g>
          <text v-for="c in dessin.colonnes.filter(c => c.libelleVisible)" :key="`l-${c.point.cle}`" :x="c.centre" :y="hauteur - 8" text-anchor="middle" class="fill-slate-500 text-[10px]">{{ c.point.libelle }}</text>
        </g>
        <g v-for="c in dessin.colonnes" :key="c.point.cle">
          <path v-for="m in c.morceaux" :key="m.cle" :d="chemin(m.x, m.y, m.l, m.h, m.dernier)" :fill="m.couleur" :opacity="infobulle && infobulle.point.cle !== c.point.cle ? 0.45 : 1" />
          <!-- Zone de survol plus large que la colonne -->
          <rect
            :x="c.centre - c.bande / 2" :y="MARGE.haut" :width="c.bande" :height="hauteur - MARGE.haut - MARGE.bas"
            fill="transparent" tabindex="0" class="cursor-default outline-none focus-visible:stroke-brand-500"
            :aria-label="`${c.point.detail ?? c.point.libelle} : ${formater(total(c.point))}`"
            @pointerenter="e => montrer(e, c.point, c.centre)" @pointermove="e => montrer(e, c.point, c.centre)" @pointerleave="cacher" @focus="e => montrer(e, c.point, c.centre)" @blur="cacher"
          />
        </g>
      </svg>

      <div
        v-if="infobulle"
        class="pointer-events-none absolute z-20 w-max max-w-64 -translate-x-1/2 -translate-y-full rounded-md border bg-white px-3 py-2 text-xs shadow-lg"
        :style="{ left: `${Math.min(Math.max(infobulle.x, 80), largeur - 80)}px`, top: `${Math.max(infobulle.y - 10, 40)}px` }"
        role="status"
      >
        <p class="mb-1 font-semibold text-slate-700">{{ infobulle.point.detail ?? infobulle.point.libelle }}</p>
        <p v-for="s in series" :key="s.cle" class="flex items-center gap-2">
          <span v-if="series.length > 1" class="size-2 flex-none rounded-sm" :style="{ background: s.couleur }" />
          <span class="whitespace-nowrap font-semibold tabular-nums text-slate-800">{{ formater(infobulle.point.valeurs[s.cle] ?? 0) }}</span>
          <span v-if="series.length > 1" class="text-slate-400">{{ s.libelle }}</span>
        </p>
        <p v-if="series.length > 1" class="mt-1 border-t pt-1 font-semibold tabular-nums text-slate-700">Total {{ formater(total(infobulle.point)) }}</p>
      </div>
    </div>

    <details class="text-xs text-slate-500">
      <summary class="cursor-pointer select-none hover:text-brand-700">Voir les chiffres</summary>
      <div class="mt-2 overflow-x-auto">
        <table class="w-full text-start tabular-nums">
          <thead><tr class="text-slate-400"><th class="py-1 pe-3 text-start font-normal" /><th v-for="s in series" :key="s.cle" class="py-1 pe-3 text-end font-normal">{{ s.libelle }}</th><th v-if="series.length > 1" class="py-1 text-end font-normal">Total</th></tr></thead>
          <tbody>
            <tr v-for="p in points" :key="p.cle" class="border-t border-gray-100">
              <td class="py-1 pe-3 text-slate-600">{{ p.detail ?? p.libelle }}</td>
              <td v-for="s in series" :key="s.cle" class="py-1 pe-3 text-end text-slate-700">{{ formater(p.valeurs[s.cle] ?? 0) }}</td>
              <td v-if="series.length > 1" class="py-1 text-end font-semibold text-slate-700">{{ formater(total(p)) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </details>
  </div>
</template>
