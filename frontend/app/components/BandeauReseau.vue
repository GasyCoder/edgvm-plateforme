<script setup lang="ts">
import { Loader2, WifiOff } from '@lucide/vue'

/** Petit bandeau en haut de l'écran : plus de connexion Internet, ou serveur qui tarde à répondre (useReseau). */
const { horsLigne, lent } = useReseau()
</script>

<template>
  <Transition enter-from-class="-translate-y-3 opacity-0" leave-to-class="-translate-y-3 opacity-0" enter-active-class="transition duration-200" leave-active-class="transition duration-200">
    <div
      v-if="horsLigne || lent"
      role="status"
      aria-live="polite"
      class="fixed left-1/2 top-[calc(0.5rem+env(safe-area-inset-top))] z-[70] flex max-w-[calc(100vw-1.5rem)] -translate-x-1/2 items-center gap-2 rounded-full px-4 py-2 text-[0.8rem] font-medium shadow-sm"
      :class="horsLigne ? 'bg-slate-800 text-white' : 'border border-sun-300 bg-sun-50 text-sun-900'"
    >
      <WifiOff v-if="horsLigne" class="size-4 flex-none" aria-hidden="true" />
      <Loader2 v-else class="size-4 flex-none animate-spin" aria-hidden="true" />
      <span>{{ horsLigne ? 'Pas de connexion Internet. Ce qui est déjà affiché reste consultable.' : 'Connexion lente : le chargement continue...' }}</span>
    </div>
  </Transition>
</template>
