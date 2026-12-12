<script setup lang="ts">
import { ArrowRightLeft, Loader2, UserRound } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { MembreEquipe } from '~/types'

/** Place une ou plusieurs personnes dans une autre équipe d'accueil, ou hors de toute équipe. `membre` : une seule, nommée. */
const props = defineProps<{ ids: number[], membre?: MembreEquipe | null, equipeActuelle?: { id: number, sigle: string } | null }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const api = useApi()
const { equipes } = useReferentiels()
const AUCUNE = 'aucune'
const choix = ref('')
const erreur = ref('')
const envoi = ref(false)
watch(ouvert, (o) => {
  if (!o) return
  choix.value = ''
  erreur.value = ''
})

const actuelle = computed(() => props.membre ? (props.equipeActuelle?.id ?? props.membre.equipe?.id ?? null) : undefined)
const options = computed(() => [
  ...equipes.value.map(e => ({ valeur: String(e.id), sigle: e.sigle, nom: e.nom, actuelle: actuelle.value === e.id })),
  { valeur: AUCUNE, sigle: 'Aucune équipe', nom: 'Personne extérieure', actuelle: actuelle.value === null },
])
const choisie = computed(() => options.value.find(o => o.valeur === choix.value))
const etaitResponsable = computed(() => props.membre?.fonction === 'responsable')

async function enregistrer() {
  if (!choisie.value) return
  envoi.value = true
  erreur.value = ''
  try {
    const { message, avertissements } = await api<{ message: string, avertissements: string[] }>('/api/membres-equipe/changer-equipe', {
      method: 'POST',
      body: { ids: props.ids, equipe_accueil_id: choix.value === AUCUNE ? null : Number(choix.value) },
    })
    if (avertissements.length) toast.warning(message, { description: avertissements.join(' '), duration: 15000 })
    else toast.success(message)
    ouvert.value = false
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
  <Dialog v-model:open="ouvert">
    <DialogContent class="flex max-h-[90dvh] flex-col gap-4 sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>Changer d'équipe</DialogTitle>
        <DialogDescription>
          <template v-if="membre">{{ membre.nom_avec_titre }}. </template><template v-else>{{ ids.length }} personne{{ ids.length > 1 ? 's' : '' }} sélectionnée{{ ids.length > 1 ? 's' : '' }}. </template>
          Les séances et jurys déjà prévus ne changent pas.
        </DialogDescription>
      </DialogHeader>

      <div role="radiogroup" aria-label="Nouvelle équipe d'accueil" class="-mx-1 flex min-h-0 flex-col gap-1.5 overflow-y-auto px-1 py-0.5">
        <button
          v-for="o in options"
          :key="o.valeur"
          type="button"
          role="radio"
          :aria-checked="choix === o.valeur"
          :disabled="o.actuelle"
          class="flex min-h-12 flex-none items-center gap-3 rounded-md border px-3 py-2 text-start transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-brand-500 disabled:cursor-not-allowed disabled:opacity-60"
          :class="choix === o.valeur ? 'border-brand-600 bg-brand-50' : 'border-gray-200 bg-white enabled:hover:bg-gray-50'"
          @click="choix = o.valeur"
        >
          <span v-if="o.valeur !== AUCUNE" class="min-w-14 flex-none whitespace-nowrap rounded bg-brand-50 px-1.5 py-0.5 text-center text-xs font-bold text-brand-800">{{ o.sigle }}</span>
          <span v-else class="flex w-14 flex-none justify-center"><UserRound class="size-4 text-slate-400" aria-hidden="true" /></span>
          <span class="line-clamp-2 min-w-0 flex-1 text-sm leading-snug text-slate-700" :title="o.nom">{{ o.valeur === AUCUNE ? `${o.sigle} (personne extérieure)` : o.nom }}</span>
          <span v-if="o.actuelle" class="flex-none text-xs text-slate-500">Actuelle</span>
          <span v-else class="flex size-4 flex-none items-center justify-center rounded-full border" :class="choix === o.valeur ? 'border-brand-700' : 'border-gray-300'" aria-hidden="true">
            <span v-if="choix === o.valeur" class="size-2 rounded-full bg-brand-700" />
          </span>
        </button>
      </div>

      <p class="text-[0.8rem] text-slate-500">
        {{ etaitResponsable ? 'Cette personne est responsable de son équipe : elle deviendra encadrant.' : 'La fonction ne change pas, sauf pour un responsable, qui devient encadrant.' }}
      </p>
      <p v-if="erreur" class="text-sm text-destructive">{{ erreur }}</p>

      <DialogFooter>
        <Button variant="outline" :disabled="envoi" @click="ouvert = false">Annuler</Button>
        <Button :disabled="envoi || !choisie" @click="enregistrer">
          <Loader2 v-if="envoi" class="animate-spin" /><ArrowRightLeft v-else />
          {{ !choisie ? 'Choisir une équipe' : choix === AUCUNE ? 'Retirer de l\'équipe' : `Placer dans ${choisie.sigle}` }}
        </Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
