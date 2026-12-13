<script setup lang="ts">
import { CircleHelp } from '@lucide/vue'

/** Aide d'une page en étapes numérotées : à côté du contenu, séparée par un filet ; en dernier sur téléphone. */
defineProps<{ titre: string, etapes: ReadonlyArray<readonly [titre: string, texte: string]> }>()
const id = useId()
</script>

<template>
  <aside class="border-gray-300 max-@5xl/page:border-t max-@5xl/page:pt-6 @5xl/page:border-s @5xl/page:ps-7" :aria-labelledby="id">
    <div class="@5xl/page:sticky @5xl/page:top-24">
      <h2 :id="id" class="titre-section"><CircleHelp aria-hidden="true" />{{ titre }}</h2>
      <div class="carte-app overflow-hidden">
        <ol class="divide-y divide-gray-200">
          <li v-for="([nom, texte], rang) in etapes" :key="nom" class="flex gap-3 px-4 py-3.5">
            <span class="flex size-7 flex-none items-center justify-center rounded-full bg-brand-100 text-[0.85rem] font-semibold text-brand-800" aria-hidden="true">{{ rang + 1 }}</span>
            <div class="min-w-0">
              <p class="text-[0.95rem] font-semibold leading-7 text-slate-900">{{ nom }}</p>
              <p class="text-[0.85rem] leading-snug text-slate-600">{{ texte }}</p>
            </div>
          </li>
        </ol>
        <slot />
      </div>
    </div>
  </aside>
</template>
