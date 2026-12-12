<script setup lang="ts">
import { FileText, Plus, Presentation, TriangleAlert } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import type { LigneAvisSoutenance } from '~/types'

/**
 * Avis de soutenance en PDF, une page par doctorant : on coche une ou plusieurs soutenances (celles d'une séance, si
 * `seance`). Un avis incomplet ne se coche pas : ce qui manque se complète d'ici (`completer`), ou depuis la séance.
 */
const props = defineProps<{ seance?: number, passages?: number[], surPlace?: boolean }>()
const ouvert = defineModel<boolean>('open', { required: true })
const emit = defineEmits<{ completer: [passage: number, quoi: 'jury' | 'lieu' | 'titre'] }>()
const api = useApi()
const LOT_MAX = 50

const lignes = ref<LigneAvisSoutenance[] | null>(null)
const erreur = ref('')
const choix = ref<number[]>([])
const signature = ref(true)
const recherche = ref('')

/* Sur la fiche de la séance, chaque manque ouvre directement la bonne fenêtre */
const MANQUES: Record<string, { quoi: 'jury' | 'lieu' | 'titre', libelle: string }> = {
  'Président du jury': { quoi: 'jury', libelle: 'Ajouter le président du jury' },
  'Lieu': { quoi: 'lieu', libelle: 'Indiquer le lieu' },
  'Titre de la thèse': { quoi: 'titre', libelle: 'Saisir le titre' },
}
function completer(ligne: LigneAvisSoutenance, manque: string) {
  ouvert.value = false
  emit('completer', ligne.id, MANQUES[manque]?.quoi ?? 'jury')
}

const prete = (l: LigneAvisSoutenance) => l.manques.length === 0
watch(ouvert, async (o) => {
  if (!o) return
  lignes.value = null
  erreur.value = ''
  recherche.value = ''
  choix.value = []
  try {
    const { data } = await api<{ data: LigneAvisSoutenance[] }>('/api/soutenances/avis', { query: { seance: props.seance } })
    lignes.value = data
    const voulus = props.passages?.length ? props.passages : props.seance ? data.map(l => l.id) : []
    choix.value = data.filter(l => voulus.includes(l.id) && prete(l)).map(l => l.id)
  }
  catch (e) {
    erreur.value = messageErreur(e)
  }
})

const simplifier = (texte: string) => texte.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const visibles = computed(() => {
  const mot = simplifier(recherche.value.trim())
  return (lignes.value ?? []).filter(l => !mot || simplifier(`${l.doctorant} ${l.titre} ${l.equipe ?? ''}`).includes(mot))
})
const cochables = computed(() => visibles.value.filter(prete).map(l => l.id))
const toutCoche = computed<boolean | 'indeterminate'>(() => cochables.value.length > 0 && cochables.value.every(id => choix.value.includes(id)) ? true : cochables.value.some(id => choix.value.includes(id)) ? 'indeterminate' : false)
function basculer(ids: number[], coche: boolean | 'indeterminate') {
  choix.value = coche === true ? [...new Set([...choix.value, ...ids])] : choix.value.filter(id => !ids.includes(id))
}
const provisoires = computed(() => (lignes.value ?? []).filter(l => choix.value.includes(l.id) && l.provisoire).length)
const trop = computed(() => choix.value.length > LOT_MAX)
const adresse = computed(() => `/telechargements/avis-soutenance.pdf?${choix.value.map(id => `passages[]=${id}`).join('&')}${signature.value ? '&signature=1' : ''}`)
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="flex max-h-[90dvh] flex-col gap-4 sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>Avis de soutenance</DialogTitle>
        <DialogDescription>Un PDF à afficher ou à distribuer, une page par doctorant, avec un QR code de vérification.</DialogDescription>
      </DialogHeader>

      <p v-if="erreur" class="text-sm text-destructive">{{ erreur }}</p>
      <div v-else-if="!lignes" class="grid gap-2" aria-busy="true"><Skeleton v-for="n in 3" :key="n" class="h-16 w-full" /></div>
      <EtatVide v-else-if="!lignes.length" :icone="Presentation" titre="Aucune soutenance programmée" texte="Créez une séance de type « Soutenance de thèse » et programmez-y le doctorant." class="border-none py-6" />

      <template v-else>
        <Input v-if="lignes.length > 6" v-model="recherche" type="search" placeholder="Doctorant, titre ou équipe" aria-label="Rechercher une soutenance" />
        <div class="min-h-0 overflow-y-auto rounded-md border border-gray-200">
          <label v-if="lignes.length > 1" class="flex items-center gap-3 border-b border-gray-200 bg-gray-50 px-3 py-2 text-sm text-slate-600">
            <Checkbox :model-value="toutCoche" :disabled="!cochables.length" @update:model-value="c => basculer(cochables, c)" /> Tout sélectionner
          </label>
          <ul class="divide-y divide-gray-200">
            <li v-for="l in visibles" :key="l.id" class="flex items-start gap-3 px-3 py-3">
              <Checkbox :id="`avis-${l.id}`" class="mt-0.5" :model-value="choix.includes(l.id)" :disabled="!prete(l)" @update:model-value="c => basculer([l.id], c)" />
              <div class="min-w-0 flex-1">
                <label :for="`avis-${l.id}`" class="block text-sm font-medium text-slate-800">{{ l.doctorant }}<span v-if="l.equipe" class="font-normal text-slate-500">, {{ l.equipe }}</span></label>
                <p class="text-[0.8rem] text-slate-500">{{ formaterDate(l.date) }} à {{ l.heure }}{{ l.lieu ? `, ${l.lieu}` : '' }}</p>
                <p v-if="l.titre" class="truncate text-[0.8rem] text-slate-500" :title="l.titre">{{ l.titre }}</p>
                <div v-if="!prete(l)" class="mt-1.5 grid gap-2">
                  <p class="flex items-start gap-1.5 text-[0.8rem] text-sun-800">
                    <TriangleAlert class="mt-0.5 size-3.5 flex-none" aria-hidden="true" />
                    <span>Avis impossible pour l'instant, il manque : {{ l.manques.join(', ').toLowerCase() }}. <NuxtLink v-if="!surPlace" :to="`/seances/${l.seance_id}`" class="font-medium underline" @click="ouvert = false">Compléter dans la séance</NuxtLink></span>
                  </p>
                  <div v-if="surPlace" class="flex flex-wrap gap-2">
                    <Button v-for="m in l.manques" :key="m" size="sm" @click="completer(l, m)"><Plus /> {{ MANQUES[m]?.libelle ?? m }}</Button>
                  </div>
                </div>
                <p v-else-if="!l.specialite" class="mt-0.5 text-[0.8rem] text-slate-400">Spécialité non indiquée (facultative).</p>
              </div>
            </li>
            <li v-if="!visibles.length" class="px-3 py-6 text-center text-sm text-slate-500">Aucune soutenance trouvée.</li>
          </ul>
        </div>

        <label class="flex items-start gap-3 text-sm">
          <Switch v-model="signature" class="mt-0.5" />
          <span><span class="font-medium text-slate-700">Signature et cachet de la Direction</span><br><span class="text-[0.8rem] text-slate-500">Sinon, la place reste libre pour signer à la main.</span></span>
        </label>
        <p v-if="provisoires" class="flex items-start gap-1.5 text-[0.8rem] text-sun-800">
          <TriangleAlert class="mt-0.5 size-3.5 flex-none" aria-hidden="true" />
          {{ provisoires > 1 ? `${provisoires} avis seront marqués` : 'Avis marqué' }} « provisoire » et sans signature : envoyez d'abord les convocations ou annoncez la soutenance.
        </p>
        <p v-if="trop" class="text-sm text-destructive">{{ LOT_MAX }} avis au plus à la fois.</p>
      </template>

      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Fermer</Button>
        <Button v-if="choix.length && !trop" as-child><a :href="adresse" target="_blank" rel="noopener"><FileText /> {{ choix.length > 1 ? `Générer ${choix.length} avis` : 'Générer l\'avis' }}</a></Button>
        <Button v-else disabled><FileText /> Générer l'avis</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
