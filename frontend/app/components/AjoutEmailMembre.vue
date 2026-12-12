<script setup lang="ts">
import { Check, Loader2, Plus, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import type { MembreEquipe } from '~/types'

/** Ajout direct de l'e-mail d'un membre d'équipe qui n'en a pas, depuis la liste (sans e-mail, pas de convocation). */
const props = defineProps<{ membre: MembreEquipe }>()
const emit = defineEmits<{ enregistre: [] }>()

const api = useApi()
const ouvert = ref(false)
const email = ref('')
const erreur = ref('')
const envoi = ref(false)
const formulaire = ref<HTMLFormElement | null>(null)
const idErreur = useId()

async function ouvrir() {
  ouvert.value = true
  await nextTick()
  formulaire.value?.querySelector('input')?.focus()
}
function fermer() {
  ouvert.value = false
  email.value = ''
  erreur.value = ''
}
async function enregistrer() {
  if (envoi.value) return
  if (!email.value.trim()) {
    erreur.value = 'Saisissez une adresse e-mail.'
    return
  }
  envoi.value = true
  erreur.value = ''
  try {
    const { id, nom, fonction } = props.membre
    await api(`/api/membres-equipe/${id}`, { method: 'PUT', body: { nom, fonction, email: email.value.trim() } })
    toast.success(`E-mail ajouté pour ${props.membre.nom_avec_titre}.`)
    fermer()
    emit('enregistre')
  }
  catch (e) {
    erreur.value = Object.values(erreursDeValidation(e))[0] ?? messageErreur(e)
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <div>
    <button
      v-if="!ouvert"
      type="button"
      class="-mx-1.5 inline-flex items-center gap-1.5 rounded px-1.5 py-1 text-sm font-medium text-brand-700 hover:bg-brand-50"
      title="Sans e-mail, pas de convocation possible"
      :aria-label="`Ajouter un e-mail pour ${membre.nom_avec_titre}`"
      @click="ouvrir"
    >
      <span class="grid size-5 flex-none place-items-center rounded-full border border-brand-600"><Plus class="size-3.5" aria-hidden="true" /></span>
      Ajouter un e-mail
    </button>
    <form v-else ref="formulaire" novalidate class="max-w-80" @submit.prevent="enregistrer" @keydown.esc.prevent="fermer">
      <div class="flex items-center gap-1">
        <Input v-model="email" type="email" inputmode="email" autocomplete="off" placeholder="nom@exemple.mg" class="h-9 min-w-0 flex-1" :disabled="envoi" :aria-label="`E-mail de ${membre.nom_avec_titre}`" :aria-invalid="!!erreur" :aria-describedby="erreur ? idErreur : undefined" />
        <Button type="submit" size="icon" class="size-9 flex-none" :disabled="envoi" aria-label="Enregistrer l'e-mail"><Loader2 v-if="envoi" class="animate-spin" /><Check v-else /></Button>
        <Button type="button" variant="ghost" size="icon" class="size-9 flex-none text-slate-500" :disabled="envoi" aria-label="Annuler" @click="fermer"><X /></Button>
      </div>
      <p v-if="erreur" :id="idErreur" role="alert" class="mt-1 text-xs text-destructive">{{ erreur }}</p>
    </form>
  </div>
</template>
