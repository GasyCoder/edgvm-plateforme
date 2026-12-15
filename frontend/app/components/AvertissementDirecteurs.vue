<script setup lang="ts">
import { TriangleAlert } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'

/**
 * Avertit quand un directeur de thèse atteint ou dépasse la limite de l'École : sous le champ « Directeur de thèse »
 * d'un dossier (`nom`, sans recompter le doctorant modifié `sauf`) ou avant d'admettre des candidats (`candidats`).
 * Rien n'est bloqué : l'École décide. Administration seulement ; une erreur de liaison n'affiche rien.
 */
const props = defineProps<{ nom?: string | null, sauf?: string | null, candidats?: string[] }>()

interface Avertissement { nom: string, actuels: number, ajout: number, apres: number, limite: number, depasse: boolean }

const api = useApi()
const { estSuperAdmin } = useAuth()
const avertissements = ref<Avertissement[]>([])

const verifier = useDebounceFn(async () => {
  const nom = (props.nom ?? '').trim()
  const candidats = props.candidats ?? []
  if (!estSuperAdmin.value || (nom.length < 3 && !candidats.length)) {
    avertissements.value = []
    return
  }
  try {
    avertissements.value = (await api<{ data: Avertissement[] }>('/api/encadrements/verifier', { query: { 'nom': nom || undefined, 'sauf': props.sauf || undefined, 'doctorants[]': candidats } })).data
  }
  catch {
    avertissements.value = []
  }
}, 400)
watch(() => [props.nom, props.sauf, (props.candidats ?? []).join(',')], verifier, { immediate: true })

const nombre = (valeur: number) => String(valeur).replace('.', ',')
const ajout = (a: Avertissement) => props.candidats?.length ? (a.ajout > 1 ? `ces ${a.ajout} admissions` : 'cette admission') : 'ce doctorant'
</script>

<template>
  <div v-if="avertissements.length" role="status" class="grid gap-1.5">
    <p
      v-for="a in avertissements"
      :key="a.nom"
      class="flex items-start gap-2 rounded-md border px-3 py-2 text-sm"
      :class="a.depasse ? 'border-red-200 bg-red-50 text-red-800' : 'border-sun-300 bg-sun-50 text-sun-800'"
    >
      <TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" />
      <span>
        <template v-if="a.depasse"><strong>{{ a.nom }}</strong> dirige déjà {{ nombre(a.actuels) }} doctorant{{ a.actuels > 1 ? 's' : '' }} : avec {{ ajout(a) }}, il en aurait {{ nombre(a.apres) }}, au-delà de la limite de l'École ({{ a.limite }}).</template>
        <template v-else>Avec {{ ajout(a) }}, <strong>{{ a.nom }}</strong> atteint la limite de l'École : {{ a.limite }} doctorants.</template>
        <NuxtLink :to="{ path: '/encadrants', query: { recherche: a.nom } }" class="ms-1 font-medium underline underline-offset-2" target="_blank">Voir ses doctorants</NuxtLink>
      </span>
    </p>
  </div>
</template>
