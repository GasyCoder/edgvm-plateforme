<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue'

/**
 * Bouton de retour de l'espace doctorant, posé à côté du titre de la page : vers l'accueil, ou vers la liste
 * depuis une fiche. Sous 640 px, `court` ne montre que la flèche (le titre est juste à côté).
 */
defineProps<{ court?: boolean }>()

const route = useRoute()
const { liens } = useNavigation()
const retour = computed(() => {
  const parent = liens.value.find(l => l.vers !== '/' && route.path.startsWith(`${l.vers}/`))
  return parent ? { vers: parent.vers, libelle: parent.libelle } : { vers: '/', libelle: 'Accueil' }
})
</script>

<template>
  <NuxtLink
    :to="retour.vers"
    :aria-label="`Retour : ${retour.libelle}`"
    class="bouton-retour inline-flex h-11 flex-none items-center rounded-full text-[0.95rem] font-semibold text-brand-800 outline-none transition hover:bg-brand-50 focus-visible:ring-2 focus-visible:ring-brand-500 active:scale-95"
    :class="court ? 'w-11 justify-center sm:w-auto sm:gap-1 sm:pe-5 sm:ps-3' : 'gap-1 pe-5 ps-3'"
  >
    <ChevronLeft class="size-5.5 flex-none" :class="court ? 'max-sm:-ms-0.5' : ''" :stroke-width="2.5" aria-hidden="true" />
    <span :class="court ? 'max-sm:hidden' : ''">{{ retour.libelle }}</span>
  </NuxtLink>
</template>
