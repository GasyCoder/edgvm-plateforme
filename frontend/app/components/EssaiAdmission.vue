<script setup lang="ts">
import { Loader2, MailCheck } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'

/**
 * « M'envoyer un essai » de l'e-mail d'admission, dans les fenêtres « Admettre » : la scolarité reçoit l'e-mail avec la lettre
 * (« APERÇU ») et la liste signée des admis ; le candidat ne reçoit rien et reste à admettre.
 * Plusieurs candidats : l'essai est celui du premier (`nom`).
 */
const props = defineProps<{ doctorant: string, nom: string, plusieurs?: boolean, occupe?: boolean }>()

const api = useApi()
const { adresse, relire, retenir } = useAdresseEssai()
const enCours = ref(false)
const erreur = ref('')
relire()

async function essayer() {
  if (enCours.value || props.occupe || !adresse.value.trim()) return
  enCours.value = true
  erreur.value = ''
  try {
    const reponse = await api<{ message: string }>(`/api/doctorants/${props.doctorant}/essai-admission`, { method: 'POST', body: { adresse: adresse.value.trim() } })
    retenir()
    toast.success(reponse.message)
  }
  catch (e) {
    erreur.value = erreursDeValidation(e).adresse ?? ''
    if (!erreur.value) toast.error(messageErreur(e))
  }
  finally {
    enCours.value = false
  }
}
</script>

<template>
  <div class="grid gap-1.5 border-t border-gray-200 pt-4">
    <label class="text-sm font-medium" for="adresse-essai-admission">Essai, à votre adresse</label>
    <div class="flex flex-col gap-2 sm:flex-row">
      <Input
        id="adresse-essai-admission" v-model="adresse" type="email" autocomplete="email" placeholder="adresse@exemple.mg" class="sm:flex-1"
        :aria-invalid="!!erreur" aria-describedby="aide-essai-admission" @keydown.enter.prevent="essayer"
      />
      <Button type="button" variant="outline" :disabled="enCours || occupe || !adresse.trim()" @click="essayer"><Loader2 v-if="enCours" class="animate-spin" /><MailCheck v-else /> M'envoyer un essai</Button>
    </div>
    <p v-if="erreur" class="text-sm text-destructive">{{ erreur }}</p>
    <p id="aide-essai-admission" class="text-xs text-slate-500">
      {{ plusieurs ? `Celui de ${nom}. ` : '' }}Le candidat ne reçoit rien et n'est pas admis par l'essai.
    </p>
  </div>
</template>
