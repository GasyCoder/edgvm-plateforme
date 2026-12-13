<script setup lang="ts">
import { ChevronDown, ShieldCheck } from '@lucide/vue'
import { useLocalStorage } from '@vueuse/core'
import type { LienNavigation } from '~/composables/useNavigation'

/**
 * Menu par sections, partagé par la barre latérale (bureau et mobile).
 * Le lien de la page ouverte est bien marqué : fond teinté, texte et icône en couleur.
 * Une section repliable (Administration) tient dans un seul bouton ; elle s'ouvre seule quand une de ses pages est affichée.
 */
defineProps<{ compact?: boolean }>()
const emit = defineEmits<{ choisi: [] }>()
const route = useRoute()
const { sections, estActif } = useNavigation()
const { compte: anomalies, rafraichir } = useAnomalies()
const { compte: evaluations, rafraichir: rafraichirEvaluations } = useEvaluations()
const { compte: demandes, rafraichir: rafraichirDemandes } = useDemandes()
const { compte: versements, rafraichir: rafraichirVersements } = useVersements()
onMounted(() => {
  rafraichir()
  rafraichirEvaluations()
  rafraichirDemandes()
  rafraichirVersements()
})

/** Pastilles du menu : anomalies à traiter, résultats d'évaluation à envoyer */
const pastilles = computed<Record<string, { nombre: number, libelle: string }>>(() => ({
  anomalies: { nombre: anomalies.value, libelle: 'à traiter' },
  evaluations: { nombre: evaluations.value, libelle: 'à traiter' },
  demandes: { nombre: demandes.value, libelle: 'en attente' },
  versements: { nombre: versements.value, libelle: 'à vérifier' },
}))

/** Sections repliables ouvertes, gardées d'une visite à l'autre */
const ouvertes = useLocalStorage<Record<string, boolean>>('edgvm-menu-sections', {})
const estOuverte = (titre: string) => ouvertes.value[titre] === true
const basculer = (titre: string) => {
  ouvertes.value = { ...ouvertes.value, [titre]: !estOuverte(titre) }
}
watch(() => route.path, () => {
  for (const section of sections.value) {
    if (section.repliable && !estOuverte(section.titre) && section.liens.some(lien => estActif(lien.vers))) {
      ouvertes.value = { ...ouvertes.value, [section.titre]: true }
    }
  }
}, { immediate: true })

const identifiant = (titre: string) => `menu-${titre.normalize('NFD').replace(/[^a-zA-Z]/g, '').toLowerCase()}`
/** Total des pastilles d'une section, montré sur le bouton quand elle est repliée */
const totalPastilles = (liens: LienNavigation[]) => liens.reduce((total, lien) => total + (lien.badge ? pastilles.value[lien.badge]?.nombre ?? 0 : 0), 0)
</script>

<template>
  <nav aria-label="Menu principal" class="px-3 py-4">
    <div v-for="(section, index) in sections" :key="section.titre">
      <div v-if="section.repliable" :class="index === 0 ? '' : 'mt-4'">
        <span v-if="compact && index > 0" class="mx-2 mb-1 block h-px bg-gray-200" aria-hidden="true" />
        <button
          type="button"
          class="group relative flex w-full items-center rounded-md py-2 pe-3 ps-3 text-start font-semibold transition-colors hover:bg-gray-100 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
          :aria-expanded="estOuverte(section.titre)"
          :aria-controls="identifiant(section.titre)"
          :title="compact ? section.titre : undefined"
          @click="basculer(section.titre)"
        >
          <ShieldCheck class="me-3 size-5 flex-none text-slate-400 transition-colors group-hover:text-slate-600" />
          <span class="whitespace-nowrap text-[15px] tracking-tight text-slate-600 transition-all group-hover:text-slate-800" :class="compact ? 'opacity-0' : ''">{{ section.titre }}</span>
          <span
            v-if="!estOuverte(section.titre) && totalPastilles(section.liens) > 0"
            class="ms-auto rounded-full bg-sun-300 px-1.5 text-xs font-bold tabular-nums text-slate-800"
            :class="compact ? 'absolute end-1 top-1' : ''"
            :aria-label="`${totalPastilles(section.liens)} à traiter`"
          >{{ totalPastilles(section.liens) }}</span>
          <ChevronDown
            class="size-4 flex-none text-slate-400 transition-transform"
            :class="[estOuverte(section.titre) ? 'rotate-180' : '', !estOuverte(section.titre) && totalPastilles(section.liens) > 0 ? 'ms-2' : 'ms-auto', compact ? 'opacity-0' : '']"
            aria-hidden="true"
          />
        </button>
      </div>
      <h6
        v-else
        class="relative whitespace-nowrap px-3 pb-1.5 text-[11px] font-bold uppercase tracking-[0.18em] text-slate-400 transition-opacity"
        :class="[index === 0 ? 'pt-1' : 'pt-5', compact ? 'opacity-0' : '']"
      >
        {{ section.titre }}
        <span v-if="compact && index > 0" class="absolute inset-x-2 top-1/2 h-px bg-gray-200" />
      </h6>
      <ul
        v-show="!section.repliable || estOuverte(section.titre)"
        :id="section.repliable ? identifiant(section.titre) : undefined"
        class="grid gap-0.5"
        :class="section.repliable && !compact ? 'mt-0.5 ps-4' : ''"
      >
        <li v-for="lien in section.liens" :key="lien.libelle">
          <NuxtLink
            :to="lien.vers"
            class="group relative flex items-center rounded-md py-2 pe-3 ps-3 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :class="estActif(lien.vers) ? 'bg-brand-50 font-bold' : 'font-semibold hover:bg-gray-100'"
            :aria-current="estActif(lien.vers) ? 'page' : undefined"
            :title="compact ? lien.libelle : undefined"
            @click="emit('choisi')"
          >
            <component
              :is="lien.icone"
              class="me-3 size-5 flex-none transition-colors"
              :class="estActif(lien.vers) ? 'text-brand-600' : 'text-slate-400 group-hover:text-slate-600'"
            />
            <span
              class="whitespace-nowrap text-[15px] tracking-tight transition-all"
              :class="[estActif(lien.vers) ? 'text-brand-800' : 'text-slate-600 group-hover:text-slate-800', compact ? 'opacity-0' : '']"
            >{{ lien.libelle }}</span>
            <span
              v-if="lien.badge && (pastilles[lien.badge]?.nombre ?? 0) > 0"
              class="ms-auto rounded-full bg-sun-300 px-1.5 text-xs font-bold tabular-nums text-slate-800 transition-opacity"
              :class="compact ? 'absolute end-1 top-1 opacity-100' : ''"
              :aria-label="`${pastilles[lien.badge]?.nombre} ${pastilles[lien.badge]?.libelle}`"
            >{{ pastilles[lien.badge]?.nombre }}</span>
          </NuxtLink>
        </li>
      </ul>
    </div>
  </nav>
</template>
