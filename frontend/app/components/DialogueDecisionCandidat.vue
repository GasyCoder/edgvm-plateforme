<script setup lang="ts">
import { Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Textarea } from '@/components/ui/textarea'
import type { AvisProjet, PassageADecider } from '~/types'

/**
 * Évaluation d'un candidat, comme sur la fiche d'évaluation : le projet de thèse (pertinence, originalité,
 * faisabilité) puis l'avis du jury (admis, ajourné, non admis). Plus modifiable après l'admission.
 */
const props = defineProps<{ passage: PassageADecider | null }>()
const open = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const DECISIONS = [
  { valeur: 'admis', libelle: 'Admis', teinte: 'positif', aide: 'Inscrit en première année (D1) à l\'admission.' },
  { valeur: 'ajourne', libelle: 'Ajourné', teinte: 'attention', aide: 'Il présente de nouveau son projet, corrigé, lors d\'une prochaine séance.' },
  { valeur: 'non_admis', libelle: 'Non admis', teinte: 'negatif', aide: 'La candidature est close.' },
] as const
type Decision = typeof DECISIONS[number]['valeur']

const api = useApi()
const formulaire = reactive({ avis_projet: null as AvisProjet | null, remarques_projet: '', decision: null as Decision | null, observation: '' })
const ouverture = ref('')
const enregistrement = ref(false)
const manques = ref(false)
const confirmerFermeture = ref(false)
const modifie = computed(() => JSON.stringify(formulaire) !== ouverture.value)
const aideDecision = computed(() => DECISIONS.find(d => d.valeur === formulaire.decision)?.aide)
watch(open, (ouvert) => {
  if (ouvert && props.passage) {
    Object.assign(formulaire, {
      avis_projet: (props.passage.avis_projet as AvisProjet | null) ?? null,
      remarques_projet: props.passage.remarques_projet ?? '',
      decision: (props.passage.decision as Decision | null) ?? null,
      observation: props.passage.observation ?? '',
    })
    ouverture.value = JSON.stringify(formulaire)
    manques.value = false
    confirmerFermeture.value = false
  }
})
watch(() => [formulaire.avis_projet, formulaire.decision], () => { confirmerFermeture.value = false })

/* Un clic à côté ou Échap ne perd jamais une saisie : la fermeture se confirme */
function changerOuverture(voulu: boolean) {
  if (voulu) open.value = true
  else if (modifie.value && !enregistrement.value) confirmerFermeture.value = true
  else open.value = false
}
const erreurs = computed(() => manques.value
  ? {
      avis_projet: formulaire.avis_projet ? undefined : 'Cochez l\'évaluation du projet.',
      decision: formulaire.decision ? undefined : 'Cochez l\'avis du jury.',
    }
  : {})

async function envoyer(corps: Record<string, string | null>, message: string) {
  if (!props.passage) return
  enregistrement.value = true
  try {
    await api(`/api/passages/${props.passage.id}/decision`, { method: 'PUT', body: corps })
    toast.success(message)
    open.value = false
    emit('enregistre')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    enregistrement.value = false
  }
}
const enregistrer = () => {
  if (!formulaire.avis_projet || !formulaire.decision) {
    manques.value = true
    return
  }
  envoyer({
    avis_projet: formulaire.avis_projet,
    remarques_projet: formulaire.remarques_projet.trim() || null,
    decision: formulaire.decision,
    observation: formulaire.observation.trim() || null,
  }, 'Évaluation enregistrée.')
}
const retirer = () => envoyer({ decision: null, observation: null }, 'Évaluation retirée : à saisir de nouveau.')

const section = 'flex flex-col gap-4 px-5 py-5 sm:px-6'
const titre = 'flex items-center gap-2.5 text-base font-semibold leading-snug text-slate-900'
const numero = 'flex size-6 flex-none items-center justify-center rounded-full bg-brand-100 text-xs font-bold tabular-nums text-brand-800'
const zoneTexte = 'min-h-28 bg-white px-3.5 py-2 text-base leading-relaxed md:text-[0.95rem] lg:resize-none'
</script>

<template>
  <Dialog :open="open" @update:open="changerOuverture">
    <DialogContent class="flex! max-h-[96dvh]! flex-col gap-0! overflow-hidden! p-0! max-sm:max-w-[calc(100%-1rem)]! sm:max-w-2xl lg:max-w-[min(64rem,calc(100%-2rem))]">
      <DialogHeader class="flex-none gap-1 border-b border-gray-200 bg-gray-50 px-5 py-4 pe-12 text-start sm:px-6">
        <DialogTitle class="leading-snug">Évaluation de {{ passage?.nom }}</DialogTitle>
        <DialogDescription class="leading-snug">
          Présentation du projet de thèse du {{ passage ? formaterDate(passage.date) : '' }}<template v-if="passage?.decision">. <span class="font-medium text-sun-700">Une décision modifiée est à annoncer de nouveau.</span></template>
        </DialogDescription>
      </DialogHeader>

      <div class="min-h-0 flex-1 overflow-y-auto overscroll-contain max-lg:[scrollbar-width:none]">
        <form id="form-evaluation-candidat" class="grid lg:grid-cols-2 lg:divide-x lg:divide-gray-200" novalidate @submit.prevent="enregistrer">
          <section :class="section" aria-labelledby="candidat-titre-1">
            <h3 id="candidat-titre-1" :class="titre"><span :class="numero" aria-hidden="true">1</span>Évaluation du projet de thèse</h3>
            <ChoixAvis v-model="formulaire.avis_projet" nom="avis-projet" libelle="Pertinence, originalité et faisabilité du projet présenté" requis :erreur="erreurs.avis_projet" />
            <ChampFormulaire libelle="Remarques et recommandations" pour="evaluation-remarques-projet" class="gap-1.5!">
              <Textarea id="evaluation-remarques-projet" v-model="formulaire.remarques_projet" rows="5" maxlength="2000" placeholder="Facultatif" :class="zoneTexte" />
            </ChampFormulaire>
          </section>

          <section :class="section" class="max-lg:border-t max-lg:border-gray-200" aria-labelledby="candidat-titre-2">
            <h3 id="candidat-titre-2" :class="titre"><span :class="numero" aria-hidden="true">2</span>Avis du jury sur le projet</h3>
            <div class="grid gap-2">
              <ChoixUnique v-model="formulaire.decision" nom="decision" libelle="Décision" :options="[...DECISIONS]" requis :erreur="erreurs.decision" />
              <p v-if="aideDecision" class="text-sm text-slate-600">{{ aideDecision }}</p>
            </div>
            <ChampFormulaire libelle="Remarques et recommandations générales" pour="evaluation-observation" class="gap-1.5!">
              <Textarea id="evaluation-observation" v-model="formulaire.observation" rows="5" maxlength="2000" placeholder="Facultatif" :class="zoneTexte" />
            </ChampFormulaire>
          </section>
        </form>
      </div>

      <DialogFooter class="flex-none flex-row flex-wrap items-center justify-end gap-2 border-t border-gray-200 px-5 pb-[calc(0.75rem+var(--bas-securise,0px))] pt-3 sm:px-6">
        <template v-if="confirmerFermeture">
          <p class="me-auto text-sm font-medium text-slate-800 max-sm:w-full" role="alert">Fermer sans enregistrer cette évaluation ?</p>
          <Button type="button" variant="outline" @click="confirmerFermeture = false">Continuer la saisie</Button>
          <Button type="button" variant="ghost" class="text-destructive hover:bg-red-50 hover:text-destructive" @click="open = false">Fermer sans enregistrer</Button>
        </template>
        <template v-else>
          <Button v-if="passage?.decision" type="button" variant="ghost" class="me-auto text-slate-500 hover:text-destructive" :disabled="enregistrement" @click="retirer">Retirer l'évaluation</Button>
          <Button type="button" variant="outline" :disabled="enregistrement" @click="changerOuverture(false)">Annuler</Button>
          <Button type="submit" form="form-evaluation-candidat" class="min-w-32" :disabled="enregistrement">
            <Loader2 v-if="enregistrement" class="animate-spin" /> Enregistrer
          </Button>
        </template>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
