<script setup lang="ts">
import { FileText, FileUp, Loader2, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import type { SoutenanceEvaluation } from '~/types'

/** Résultat d'une soutenance, d'après le PV du jury : mention, remarques et scan du PV signé. */
const props = defineProps<{ soutenance: SoutenanceEvaluation | null }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const api = useApi()
const MENTIONS = [['honorable', 'Honorable'], ['tres_honorable', 'Très honorable'], ['tres_honorable_felicitations', 'Très honorable avec les félicitations du jury']] as const
const TAILLE_MAX = 10 * 1024 * 1024
const formulaire = reactive({ mention: '', observation: '' })
const fichier = ref<File | null>(null)
const pvRetire = ref(false)
const erreurs = ref<Record<string, string>>({})
const envoi = ref(false)
const champFichier = ref<HTMLInputElement | null>(null)
watch(ouvert, (o) => {
  if (!o || !props.soutenance) return
  Object.assign(formulaire, { mention: props.soutenance.mention ?? '', observation: props.soutenance.observation ?? '' })
  fichier.value = null
  pvRetire.value = false
  erreurs.value = {}
})
const pvActuel = computed(() => pvRetire.value ? null : props.soutenance?.pv ?? null)

function choisir(evenement: Event) {
  const champ = evenement.target as HTMLInputElement
  const choisi = champ.files?.[0] ?? null
  champ.value = ''
  delete erreurs.value.fichier
  if (choisi && choisi.size > TAILLE_MAX) {
    erreurs.value.fichier = 'Le fichier ne doit pas dépasser 10 Mo.'
    return
  }
  fichier.value = choisi
}

async function enregistrer(retirerResultat = false) {
  const s = props.soutenance
  if (!s) return
  erreurs.value = {}
  if (!retirerResultat && !formulaire.mention) {
    erreurs.value.mention = 'Choisissez la mention décernée par le jury.'
    return
  }
  envoi.value = true
  try {
    /* Le PV d'abord : s'il est refusé, le résultat n'est pas enregistré sans lui */
    if (fichier.value) {
      const corps = new FormData()
      corps.append('fichier', fichier.value)
      await api(`/api/passages/${s.id}/pv-soutenance`, { method: 'POST', body: corps })
    }
    else if (pvRetire.value && s.pv) {
      await api(`/api/passages/${s.id}/pv-soutenance`, { method: 'DELETE' })
    }
    await api(`/api/passages/${s.id}/resultat`, { method: 'PUT', body: retirerResultat ? { mention: null, observation: null } : { mention: formulaire.mention, observation: formulaire.observation.trim() || null } })
    toast.success(retirerResultat ? 'Résultat retiré : la soutenance est de nouveau à évaluer.' : 'Résultat de la soutenance enregistré.')
    ouvert.value = false
    emit('enregistre')
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Résultat de la soutenance</DialogTitle>
        <DialogDescription>{{ soutenance?.doctorant.nom_complet }}. À remplir d'après le PV du jury ; sert à délivrer l'attestation de soutenance.</DialogDescription>
      </DialogHeader>
      <form id="form-resultat-soutenance" class="grid gap-4" novalidate @submit.prevent="enregistrer()">
        <p v-if="soutenance?.jury" class="rounded-md bg-gray-50 px-3 py-2 text-[0.8rem] leading-relaxed text-slate-600"><span class="font-medium text-slate-700">Jury :</span> {{ soutenance.jury }}</p>
        <ChampFormulaire libelle="Mention" pour="soutenance-mention" :erreur="erreurs.mention" requis>
          <Select v-model="formulaire.mention">
            <SelectTrigger id="soutenance-mention" class="w-full"><SelectValue placeholder="Choisir" /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="[valeur, libelle] in MENTIONS" :key="valeur" :value="valeur">{{ libelle }}</SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>
        <ChampFormulaire libelle="Remarques du jury" pour="soutenance-remarques" :erreur="erreurs.observation">
          <Textarea id="soutenance-remarques" v-model="formulaire.observation" rows="4" maxlength="2000" class="resize-y" placeholder="Appréciations, corrections demandées..." />
        </ChampFormulaire>
        <div class="grid gap-2">
          <span class="text-sm font-medium">PV signé par le jury</span>
          <div v-if="fichier || pvActuel" class="flex items-center gap-3 rounded-md border border-gray-200 px-3 py-2">
            <AppFichier :nom="fichier?.name ?? pvActuel?.nom" class="h-9 w-7" />
            <a v-if="!fichier && pvActuel" :href="pvActuel.url" target="_blank" rel="noopener" class="min-w-0 flex-1 truncate text-sm font-medium text-brand-700 hover:underline">{{ pvActuel.nom }}</a>
            <span v-else class="min-w-0 flex-1 truncate text-sm font-medium text-slate-800">{{ fichier?.name }}</span>
            <button type="button" class="rounded p-1 text-slate-400 hover:bg-gray-100 hover:text-destructive" aria-label="Retirer le PV" @click="fichier ? fichier = null : pvRetire = true"><X class="size-4" /></button>
          </div>
          <input ref="champFichier" type="file" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" aria-label="PV signé" @change="choisir">
          <div><Button type="button" variant="outline" size="sm" @click="champFichier?.click()"><FileUp /> {{ fichier || pvActuel ? 'Remplacer' : 'Joindre le PV' }}</Button></div>
          <p class="text-[0.8rem] text-slate-500">Facultatif. Scan ou photo, PDF, JPG ou PNG, 10 Mo au plus. Visible par l'administration seulement.</p>
          <p v-if="erreurs.fichier" class="text-sm text-destructive">{{ erreurs.fichier }}</p>
        </div>
      </form>
      <DialogFooter>
        <Button v-if="soutenance?.mention" variant="ghost" class="text-slate-500 sm:me-auto" :disabled="envoi" @click="enregistrer(true)">Retirer le résultat</Button>
        <Button variant="outline" :disabled="envoi" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-resultat-soutenance" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /><FileText v-else /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
