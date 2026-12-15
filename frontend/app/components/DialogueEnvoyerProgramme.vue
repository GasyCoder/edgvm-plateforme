<script setup lang="ts">
import { Check, Loader2, Send } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import type { PassageSeance, Seance } from '~/types'

/**
 * Envoyer le programme de la séance (PDF) à une adresse saisie, sans convoquer. Ouvert depuis un passage, l'adresse du
 * doctorant est déjà là et le PDF ne contient que son passage. La fenêtre reste ouverte pour l'adresse suivante.
 */
const props = defineProps<{ seance: Seance, passage: PassageSeance | null }>()
const ouvert = defineModel<boolean>('open', { default: false })

const api = useApi()
const email = ref('')
const erreur = ref('')
const envoi = ref(false)
const envoyes = ref<string[]>([])

watch(ouvert, (vrai) => {
  if (!vrai) return
  email.value = props.passage?.doctorant.email ?? ''
  erreur.value = ''
  envoyes.value = []
})

async function envoyer() {
  if (envoi.value) return
  envoi.value = true
  erreur.value = ''
  try {
    const { message } = await api<{ message: string }>(`/api/seances/${props.seance.id}/envoyer-programme`, { method: 'POST', body: { email: email.value, passage: props.passage?.id ?? null } })
    toast.success(message)
    if (props.passage) {
      ouvert.value = false
      return
    }
    envoyes.value = [...new Set([email.value.trim().toLowerCase(), ...envoyes.value])]
    email.value = ''
    await nextTick()
    document.getElementById('programme-email')?.focus()
  }
  catch (e) {
    const erreurs = erreursDeValidation(e)
    erreur.value = erreurs.email ?? erreurs.passage ?? ''
    if (!erreur.value) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Envoyer le programme</DialogTitle>
        <DialogDescription>
          <template v-if="passage">À {{ passage.doctorant.nom_complet }}, avec son horaire : {{ passage.heure_debut }} à {{ passage.heure_fin }}.</template>
          <template v-else>Saisissez une adresse, puis envoyez. Ce n'est pas une convocation.</template>
        </DialogDescription>
      </DialogHeader>
      <form id="form-programme" class="grid gap-4" novalidate @submit.prevent="envoyer">
        <ChampFormulaire libelle="Adresse e-mail" pour="programme-email" :erreur="erreur" requis>
          <Input id="programme-email" v-model="email" type="email" inputmode="email" autocomplete="off" maxlength="190" placeholder="nom@exemple.mg" />
        </ChampFormulaire>
        <p class="flex items-center gap-2.5 rounded-md bg-gray-50 px-3 py-2.5 text-sm text-slate-700">
          <AppFichier nom="programme.pdf" class="h-8 w-6 flex-none" /> {{ passage ? 'Deux PDF : son programme personnel et le programme complet de la séance.' : 'Programme entier de la séance, en PDF.' }}
        </p>
        <ul v-if="envoyes.length" class="grid max-h-32 gap-1 overflow-y-auto text-sm text-slate-600" aria-label="Déjà envoyé à">
          <li v-for="adresse in envoyes" :key="adresse" class="flex min-w-0 items-center gap-2"><Check class="size-4 flex-none text-leaf-600" aria-hidden="true" /><span class="truncate">{{ adresse }}</span></li>
        </ul>
      </form>
      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">{{ envoyes.length ? 'Terminer' : 'Annuler' }}</Button>
        <Button type="submit" form="form-programme" :disabled="envoi || !email.trim()"><Loader2 v-if="envoi" class="animate-spin" /><Send v-else /> Envoyer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
