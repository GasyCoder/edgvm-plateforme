<script setup lang="ts">
import { Check, Combine, ExternalLink, EyeOff, Link2, Loader2, Pencil, UserPlus, Wrench } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Label } from '@/components/ui/label'
import { Textarea } from '@/components/ui/textarea'
import type { Anomalie } from '~/types'

/**
 * Anomalies avec leurs actions : réparer, choisir, corriger dans le dossier, fusionner, rattacher, ignorer.
 * « dansFiche » masque le nom du dossier (déjà affiché par la fiche).
 */
const props = defineProps<{ anomalies: Anomalie[], dansFiche?: boolean }>()
const emit = defineEmits<{ change: [] }>()

const api = useApi()
const { rafraichir } = useAnomalies()
const enCours = ref<number | null>(null)

async function agir(anomalie: Anomalie, chemin: string, corps: Record<string, unknown> | undefined, succes: string) {
  enCours.value = anomalie.id
  try {
    await api(`/api/anomalies/${anomalie.id}/${chemin}`, { method: 'POST', body: corps })
    toast.success(succes)
    emit('change')
    rafraichir()
  }
  catch (e) {
    toast.error(erreursDeValidation(e).valeur ?? messageErreur(e))
  }
  finally {
    enCours.value = null
  }
}

const reparer = (a: Anomalie) => agir(a, 'reparer', undefined, 'Anomalie réparée.')
const choisir = (a: Anomalie, valeur: string, succes = 'Choix enregistré.') => agir(a, 'choisir', { valeur }, succes)

/* Mise de côté avec un motif */
const aIgnorer = ref<Anomalie | null>(null)
const motif = ref('')
const erreurMotif = ref('')
function demanderIgnorer(a: Anomalie) {
  aIgnorer.value = a
  motif.value = ''
  erreurMotif.value = ''
}
async function ignorer() {
  const cible = aIgnorer.value
  if (!cible) return
  enCours.value = cible.id
  try {
    await api(`/api/anomalies/${cible.id}/ignorer`, { method: 'POST', body: { motif: motif.value } })
    toast.success('Anomalie ignorée : elle ne reviendra plus.')
    aIgnorer.value = null
    emit('change')
    rafraichir()
  }
  catch (e) {
    erreurMotif.value = erreursDeValidation(e).motif ?? messageErreur(e)
  }
  finally {
    enCours.value = null
  }
}

/* Fusion d'un doublon et rattachement d'une personne introuvable */
const aFusionner = ref<Anomalie | null>(null)
const aRattacher = ref<Anomalie | null>(null)
const apresDialogue = () => {
  emit('change')
  rafraichir()
}

/* « Créer le dossier » : le brouillon du formulaire de création est prérempli avec la ligne du fichier. */
function creerDossier(a: Anomalie) {
  const v = a.details.valeurs ?? {}
  const cle = 'edgvm-nouveau-doctorant'
  const brouillon = JSON.parse(sessionStorage.getItem(cle) ?? '{}')
  sessionStorage.setItem(cle, JSON.stringify({
    ...brouillon,
    nom: v.nom ?? '', prenoms: v.prenoms ?? '', email: v.email ?? '', lieu_naissance: v.lieu_naissance ?? '',
    sujet_these: v.sujet_these ?? '', directeur_these: v.directeur_these ?? '', co_directeur: v.co_directeur ?? '',
    co_encadrant: v.co_encadrant ?? '', matricule: v.matricule ?? '',
  }))
  toast.info('Formulaire prérempli. Une fois le dossier créé, revenez ici et choisissez « Rattacher ».')
  navigateTo('/doctorants/nouveau')
}

const tronquer = (texte: string, longueur = 28) => texte.length > longueur ? `${texte.slice(0, longueur - 1)}…` : texte
const lienDossier = (a: Anomalie) => a.doctorant ? `/doctorants/${a.doctorant.uuid}` : null
</script>

<template>
  <ul class="divide-y">
    <li v-for="a in props.anomalies" :key="a.id" class="flex flex-col gap-3 py-3.5 lg:flex-row lg:items-start lg:gap-6">
      <div class="min-w-0 flex-1">
        <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
          <span class="rounded px-1.5 py-0.5 text-xs font-semibold" :class="a.automatique ? 'bg-leaf-50 text-leaf-600' : a.origine === 'import' ? 'bg-brand-50 text-brand-700' : 'bg-sun-50 text-sun-700'">{{ a.type_libelle }}</span>
          <NuxtLink v-if="!dansFiche && lienDossier(a)" :to="lienDossier(a)!" class="font-semibold text-slate-700 hover:text-brand-700 hover:underline">
            {{ nomDossier(a.doctorant) }}
          </NuxtLink>
          <span v-else-if="a.type === 'introuvable_import'" class="font-semibold text-slate-700">{{ a.details.libelle }}</span>
          <span v-if="!dansFiche && a.doctorant?.matricule" class="text-xs text-slate-400">{{ a.doctorant.matricule }}</span>
        </p>
        <p class="mt-1 text-sm text-slate-600">{{ explicationAnomalie(a) }}</p>
        <p v-if="a.statut !== 'a_traiter'" class="mt-1 text-xs text-slate-400">{{ traitementAnomalie(a) }}</p>
      </div>

      <div v-if="a.statut === 'a_traiter'" class="flex flex-wrap items-center gap-2 lg:max-w-[55%] lg:justify-end">
        <Loader2 v-if="enCours === a.id" class="size-4 animate-spin text-slate-400" />

        <Button v-if="a.automatique" size="sm" :disabled="enCours === a.id" @click="reparer(a)"><Wrench /> Réparer</Button>

        <template v-else-if="a.type === 'ecart_import'">
          <Button size="sm" variant="outline" :disabled="enCours === a.id" :title="a.details.dossier" @click="choisir(a, 'dossier')">
            <Check /> Garder « {{ tronquer(a.details.dossier) }} »
          </Button>
          <Button size="sm" :disabled="enCours === a.id" :title="a.details.fichier" @click="choisir(a, 'fichier', 'Orthographe du fichier reprise.')">
            Prendre « {{ tronquer(a.details.fichier) }} »
          </Button>
        </template>

        <template v-else-if="a.type === 'carte_en_double_import'">
          <Button
            v-for="c in a.details.candidats" :key="c.uuid" size="sm" variant="outline" :disabled="enCours === a.id"
            @click="choisir(a, c.uuid, `Carte ${a.details.matricule} donnée.`)"
          >
            Donner à {{ tronquer(c.libelle, 24) }}
          </Button>
        </template>

        <template v-else-if="a.type === 'introuvable_import'">
          <Button size="sm" variant="outline" @click="creerDossier(a)"><UserPlus /> Créer le dossier</Button>
          <Button size="sm" @click="aRattacher = a"><Link2 /> Rattacher</Button>
        </template>

        <Button v-else-if="a.type === 'doublon_probable'" size="sm" @click="aFusionner = a"><Combine /> Comparer et fusionner</Button>

        <Button v-else-if="a.type === 'derogation_probable' && a.doctorant" size="sm" variant="outline" as-child>
          <NuxtLink :to="`/doctorants/${a.doctorant.uuid}`"><ExternalLink /> Ouvrir la fiche</NuxtLink>
        </Button>

        <Button v-else-if="a.doctorant" size="sm" variant="outline" as-child>
          <NuxtLink :to="`/doctorants/${a.doctorant.uuid}/modifier`"><Pencil /> Corriger</NuxtLink>
        </Button>

        <Button size="sm" variant="ghost" class="text-slate-500" :disabled="enCours === a.id" @click="demanderIgnorer(a)"><EyeOff /> Ignorer</Button>
      </div>
    </li>
  </ul>

  <Dialog :open="!!aIgnorer" @update:open="ouvert => { if (!ouvert) aIgnorer = null }">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>Ignorer cette anomalie</DialogTitle>
        <DialogDescription>Elle ne reviendra plus aux contrôles suivants. Le motif reste dans l'historique.</DialogDescription>
      </DialogHeader>
      <div class="grid gap-2">
        <Label for="motif-anomalie">Motif</Label>
        <Textarea id="motif-anomalie" v-model="motif" rows="3" placeholder="Par exemple : prénom absent de l'acte de naissance" />
        <p v-if="erreurMotif" class="text-sm text-destructive">{{ erreurMotif }}</p>
      </div>
      <DialogFooter>
        <Button variant="outline" @click="aIgnorer = null">Annuler</Button>
        <Button :disabled="enCours !== null" @click="ignorer"><Loader2 v-if="enCours !== null" class="animate-spin" /> Ignorer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>

  <DialogueFusion v-if="aFusionner" :anomalie="aFusionner" @close="aFusionner = null" @fusionne="apresDialogue" />
  <DialogueRattacher v-if="aRattacher" :anomalie="aRattacher" @close="aRattacher = null" @rattache="apresDialogue" />
</template>
