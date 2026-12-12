<script setup lang="ts">
/**
 * Menu à gauche des pages de l'espace doctorant (ordinateur) : il reprend seul les menus du rôle (useNavigation).
 * Il reste en place pendant le défilement. Sur téléphone et tablette, la barre du bas le remplace.
 */
const { liens, estActif } = useNavigation()
</script>

<template>
  <aside class="w-56 flex-none border-e border-gray-200 max-lg:hidden">
    <nav class="sans-barre sticky top-[calc(3.5rem+var(--haut-securise))] max-h-[calc(100dvh-3.5rem-var(--haut-securise))] overflow-y-auto py-6 pe-4" aria-label="Menus">
      <ul class="grid gap-1">
        <li v-for="lien in liens" :key="lien.vers" :class="lien.vers === '/mon-compte' ? 'mt-2 border-t border-gray-200 pt-3' : ''">
          <NuxtLink
            :to="lien.vers"
            :aria-current="estActif(lien.vers) ? 'page' : undefined"
            class="menu-lateral-lien outline-none focus-visible:ring-2 focus-visible:ring-brand-500"
            :class="estActif(lien.vers) ? 'bord-gauche etat-marque est-actif' : ''"
          >
            <AppIcone v-if="lien.image" :nom="lien.image" class="size-7" />
            <component :is="lien.icone" v-else class="size-5" aria-hidden="true" />
            <span class="truncate">{{ lien.libelle }}</span>
          </NuxtLink>
        </li>
      </ul>
    </nav>
  </aside>
</template>
