<script setup lang="ts">
import { ChevronRight } from '@lucide/vue'
import type { Component } from 'vue'
import { NuxtLink } from '#components'
import type { Teinte } from './Pastille.vue'

/**
 * Ligne d'un groupe : icône, titre, détail, valeur. Toute la ligne se touche quand elle mène quelque part
 * (« vers » : page de la plateforme, « href » : fichier ouvert à part, « bouton » : action).
 * Les teintes « attention » et « alerte » posent aussi un bord de couleur à gauche.
 */
const props = defineProps<{
  titre?: string
  detail?: string | null
  valeur?: string | null
  vers?: string
  href?: string
  bouton?: boolean
  icone?: Component
  teinte?: Teinte
  /** Libellé au dessus, valeur en grand dessous (fiche d'identité) */
  fiche?: boolean
}>()

const balise = computed(() => props.vers ? NuxtLink : props.href ? 'a' : props.bouton ? 'button' : 'div')
const attributs = computed(() => props.vers
  ? { to: props.vers }
  : props.href
    ? { href: props.href, target: '_blank', rel: 'noopener' }
    : props.bouton ? { type: 'button' } : {})
const active = computed(() => !!(props.vers || props.href || props.bouton))
</script>

<template>
  <component
    :is="balise"
    v-bind="attributs"
    class="ligne-app flex w-full items-center gap-4 ps-4 text-start"
    :class="[active ? 'transition-colors hover:bg-gray-50 active:bg-gray-100' : '', teinte === 'attention' || teinte === 'alerte' ? `bord-gauche etat-${teinte}` : '']"
  >
    <slot name="avant"><AppPastille v-if="icone" :icone="icone" :teinte="teinte" /></slot>
    <span class="ligne-corps flex min-h-13 min-w-0 flex-1 items-center gap-3 py-2 pe-4">
      <span class="min-w-0 flex-1">
        <slot>
          <template v-if="fiche">
            <span class="block text-xs text-slate-500">{{ titre }}</span>
            <span class="block break-words text-[0.95rem] font-medium text-slate-800">{{ detail }}</span>
          </template>
          <template v-else>
            <span class="block text-[0.95rem] font-medium leading-snug text-slate-800">{{ titre }}</span>
            <span v-if="detail" class="mt-0.5 block text-[0.8rem] leading-snug text-slate-500">{{ detail }}</span>
          </template>
        </slot>
      </span>
      <slot name="apres"><span v-if="valeur" class="flex-none text-sm text-slate-500">{{ valeur }}</span></slot>
      <ChevronRight v-if="active" class="-me-1 size-4 flex-none text-slate-400" aria-hidden="true" />
    </span>
  </component>
</template>
