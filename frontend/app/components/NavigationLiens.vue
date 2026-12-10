<script setup lang="ts">
/**
 * Menu par sections, partagé par la barre latérale (bureau et mobile).
 * Le lien de la page ouverte est bien marqué : fond teinté, barre à gauche, texte et icône en couleur.
 */
defineProps<{ compact?: boolean }>()
const emit = defineEmits<{ choisi: [] }>()
const { sections, estActif } = useNavigation()
const { compte: anomalies, rafraichir } = useAnomalies()
const { compte: evaluations, rafraichir: rafraichirEvaluations } = useEvaluations()
const { compte: demandes, rafraichir: rafraichirDemandes } = useDemandes()
onMounted(() => {
  rafraichir()
  rafraichirEvaluations()
  rafraichirDemandes()
})

/** Pastilles du menu : anomalies à traiter, résultats d'évaluation à envoyer */
const pastilles = computed<Record<string, { nombre: number, libelle: string }>>(() => ({
  anomalies: { nombre: anomalies.value, libelle: 'à traiter' },
  evaluations: { nombre: evaluations.value, libelle: 'à notifier' },
  demandes: { nombre: demandes.value, libelle: 'en attente' },
}))
</script>

<template>
  <nav aria-label="Menu principal" class="px-3 py-4">
    <div v-for="(section, index) in sections" :key="section.titre">
      <h6
        class="relative whitespace-nowrap px-3 pb-1.5 text-[11px] font-bold uppercase tracking-[0.18em] text-slate-400 transition-opacity"
        :class="[index === 0 ? 'pt-1' : 'pt-5', compact ? 'opacity-0' : '']"
      >
        {{ section.titre }}
        <span v-if="compact && index > 0" class="absolute inset-x-2 top-1/2 h-px bg-gray-200" />
      </h6>
      <ul class="grid gap-0.5">
        <li v-for="lien in section.liens" :key="lien.libelle">
          <NuxtLink
            :to="lien.vers"
            class="group relative flex items-center rounded-md py-2 pe-3 ps-3 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :class="estActif(lien.vers) ? 'bg-brand-50 font-bold' : 'font-semibold hover:bg-gray-100'"
            :aria-current="estActif(lien.vers) ? 'page' : undefined"
            :title="compact ? lien.libelle : undefined"
            @click="emit('choisi')"
          >
            <span v-if="estActif(lien.vers)" class="absolute inset-y-1.5 start-0 w-1 rounded-full bg-brand-600" aria-hidden="true" />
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
