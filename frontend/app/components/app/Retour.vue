<script setup lang="ts">
import { ArrowLeft } from '@lucide/vue'

/**
 * Bouton de retour de l'espace doctorant, posé à côté du titre de la page : vers l'accueil, ou vers la liste
 * depuis une fiche. Sur ordinateur, le menu à gauche mène déjà à l'accueil : seul le retour vers une liste reste. Sous 640 px, `court` ne montre que la flèche (le titre est juste à côté).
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
    class="inline-flex h-10 flex-none items-center rounded-full border border-gray-300 bg-white text-sm font-medium text-brand-800 outline-none transition-colors hover:bg-brand-50 focus-visible:ring-2 focus-visible:ring-brand-500"
    :class="[court ? 'w-10 justify-center sm:w-auto sm:gap-2 sm:pe-5 sm:ps-4' : 'gap-2 pe-5 ps-4', retour.vers === '/' ? 'lg:hidden' : '']"
  >
    <ArrowLeft class="size-[1.15rem] flex-none" aria-hidden="true" />
    <span :class="court ? 'max-sm:hidden' : ''">{{ retour.libelle }}</span>
  </NuxtLink>
</template>
