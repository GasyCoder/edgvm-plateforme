<script setup lang="ts">
import { CalendarPlus, CircleCheck, CircleX, Gavel, Hourglass, Loader2, Mail, Plus, Printer, RotateCcw, Send, UserCheck } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { AlertDialog, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle } from '@/components/ui/alert-dialog'
import type { Doctorant, PassageADecider } from '~/types'

/**
 * Présentations du projet de thèse et décisions du jury, avec la prochaine action de la scolarité en tête
 * (programmer, imprimer la fiche, saisir la décision, informer, admettre). Sur la fiche d'un doctorant admis : son historique.
 */
const props = defineProps<{ doctorant: Doctorant }>()
const emit = defineEmits<{ admis: [], change: [] }>()

const api = useApi()
const { estSuperAdmin } = useAuth()
const { rafraichir: rafraichirEvaluations } = useEvaluations()
const confirmation = ref(false)

/* Évaluation : décision du jury pour une présentation, tant que le candidat n'est pas admis */
type PresentationCandidat = NonNullable<NonNullable<Doctorant['candidature']>['presentations']>[number]
const decision = ref(false)
const aDecider = ref<PassageADecider | null>(null)
function evaluer(p: PresentationCandidat) {
  aDecider.value = { id: p.passage_id, nom: props.doctorant.nom_complet, date: p.date, decision: p.decision, avis_projet: p.avis_projet, remarques_projet: p.remarques_projet, modalite_audition: p.modalite_audition, observation: p.observation }
  decision.value = true
}
function apresDecision() {
  rafraichirEvaluations()
  emit('change')
}
const envoi = ref(false)

/* Informer l'ajourné ou le non admis, puis renvoyer l'e-mail (décision ou admission) à tout moment */
const enCours = ref<number | null>(null)
const aRenvoyer = ref<PresentationCandidat | null>(null)
const confirmerInformation = ref(false)
async function envoyer(p: PresentationCandidat, renvoi: boolean) {
  enCours.value = p.passage_id
  try {
    const reponse = renvoi
      ? await api<{ message: string }>('/api/evaluations/candidatures/renvoyer', { method: 'POST', body: { passages: [p.passage_id] } })
      : await api<{ message: string }>(`/api/passages/${p.passage_id}/informer`, { method: 'POST' })
    toast.success(reponse.message)
    aRenvoyer.value = null
    confirmerInformation.value = false
    clearNuxtData(cle => cle.startsWith('evaluations'))
    apresDecision()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    enCours.value = null
  }
}
const aInformer = (p: PresentationCandidat) => props.doctorant.est_candidat && !p.informe_le && (p.decision === 'ajourne' || p.decision === 'non_admis')

const candidature = computed(() => props.doctorant.candidature)
/* État de la candidature, bien visible : couleur et icône selon la décision */
const etat = computed(() => {
  const c = candidature.value
  if (c?.admis_le) return { libelle: `Admis le ${formaterDate(c.admis_le)}`, icone: CircleCheck, classe: 'border-brand-200 bg-brand-50 text-brand-800' }
  return ({
    admis: { libelle: 'Admis par le jury, à inscrire', icone: CircleCheck, classe: 'border-leaf-400/50 bg-leaf-50 text-leaf-600' },
    ajourne: { libelle: 'Ajourné, à représenter', icone: RotateCcw, classe: 'border-sun-300 bg-sun-50 text-sun-700' },
    non_admis: { libelle: 'Non admis', icone: CircleX, classe: 'border-red-200 bg-red-50 text-destructive' },
  } as Record<string, { libelle: string, icone: typeof CircleCheck, classe: string }>)[c?.decision ?? '']
    ?? { libelle: 'En attente de présentation', icone: Hourglass, classe: 'border-sun-300 bg-sun-50 text-sun-700' }
})
/* Prochaine action de la scolarité, d'après la présentation la plus récente */
type Action = 'programmer' | 'fiche' | 'decider' | 'informer' | 'admettre'
const derniere = computed(() => candidature.value?.presentations?.[0] ?? null)
const prochaine = computed<{ texte: string, action: Action } | null>(() => {
  if (!estSuperAdmin.value || !props.doctorant.est_candidat) return null
  const p = derniere.value
  if (!p) return { texte: 'Programmez-le dans une séance « Présentation de projet de thèse ».', action: 'programmer' }
  if (!p.decision) {
    return new Date(p.date).getTime() > Date.now()
      ? { texte: `Présentation le ${formaterDateHeure(p.date)}. Imprimez la fiche d'évaluation pour les modérateurs.`, action: 'fiche' }
      : { texte: 'La présentation a eu lieu : saisissez la décision du jury.', action: 'decider' }
  }
  if (p.decision === 'admis') return { texte: 'Le jury l\'a déclaré admis : prononcez son admission en D1.', action: 'admettre' }
  if (aInformer(p)) return { texte: `Informez-le de la décision du jury (${p.decision_libelle?.toLowerCase()}).`, action: 'informer' }
  if (p.decision === 'ajourne') return { texte: 'Ajourné : il peut se représenter lors d\'une prochaine présentation.', action: 'programmer' }
  return null
})
const PROGRAMMER = { path: '/seances', query: { type: 'presentation_projet' } }
const jour = (date: string) => new Date(date)
/* Fiche d'évaluation vierge pour le jury de cette présentation */
function imprimerFiche(p: { seance_id: number, passage_id: number }) {
  window.open(`/telechargements/seances/${p.seance_id}/fiches-candidature.pdf?passages[]=${p.passage_id}`, '_blank', 'noopener')
}
const couleur = (decision: string | null) => ({ admis: 'bg-leaf-50 text-leaf-600', ajourne: 'bg-sun-100 text-sun-700', non_admis: 'bg-red-50 text-destructive' } as Record<string, string>)[decision ?? ''] ?? 'bg-gray-100 text-slate-500'

async function admettre() {
  envoi.value = true
  try {
    const reponse = await api<{ message: string }>(`/api/doctorants/${props.doctorant.id}/admettre`, { method: 'POST' })
    toast.success(reponse.message)
    confirmation.value = false
    clearNuxtData(cle => cle.startsWith('doctorant') || cle.startsWith('candidats'))
    rafraichirEvaluations()
    emit('admis')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <section v-if="candidature" class="@container/carte carte-app overflow-hidden" aria-labelledby="titre-presentations">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-5 py-3.5">
      <h2 id="titre-presentations" class="font-bold text-slate-700">{{ doctorant.est_candidat ? 'Présentations du projet de thèse' : 'Candidature' }}</h2>
      <span v-if="!doctorant.est_candidat" class="inline-flex items-center gap-1.5 rounded px-2 py-0.5 text-xs font-semibold" :class="etat.classe" role="status">
        <component :is="etat.icone" class="size-3.5 flex-none" aria-hidden="true" />{{ etat.libelle }}
      </span>
    </div>

    <!-- Ce qu'il reste à faire, avec son bouton -->
    <div v-if="prochaine" class="bord-gauche etat-attention flex flex-col gap-3 border-b border-gray-200 bg-sun-50/50 px-5 py-3.5 @2xl/carte:flex-row @2xl/carte:items-center">
      <div class="min-w-0 flex-1 text-sm">
        <p class="text-xs font-semibold uppercase tracking-wide text-sun-800">Prochaine étape</p>
        <p class="text-slate-800">{{ prochaine.texte }}</p>
      </div>
      <Button v-if="prochaine.action === 'programmer'" size="sm" as-child><NuxtLink :to="PROGRAMMER"><CalendarPlus /> Choisir une séance</NuxtLink></Button>
      <Button v-else-if="prochaine.action === 'fiche'" size="sm" @click="imprimerFiche(derniere!)"><Printer /> Fiche d'évaluation</Button>
      <Button v-else-if="prochaine.action === 'decider'" size="sm" @click="evaluer(derniere!)"><Plus /> Saisir la décision</Button>
      <Button v-else-if="prochaine.action === 'informer'" size="sm" :disabled="enCours !== null" @click="confirmerInformation = true"><Mail /> Informer</Button>
      <Button v-else-if="prochaine.action === 'admettre'" size="sm" @click="confirmation = true"><UserCheck /> Admettre en doctorat</Button>
    </div>

    <ul v-if="candidature.presentations?.length" class="divide-y divide-gray-200">
      <li v-for="p in candidature.presentations" :key="p.passage_id" class="grid gap-3 px-5 py-4">
        <div class="flex min-w-0 gap-4">
          <div class="flex w-12 flex-none flex-col items-center self-start rounded-md border border-gray-200 py-1 leading-none" aria-hidden="true">
            <span class="text-[0.65rem] font-semibold uppercase text-brand-700">{{ jour(p.date).toLocaleDateString('fr-FR', { month: 'short' }).replace('.', '') }}</span>
            <span class="text-lg font-bold text-slate-800">{{ jour(p.date).getDate() }}</span>
            <span class="text-[0.65rem] text-slate-400">{{ jour(p.date).getFullYear() }}</span>
          </div>
          <div class="min-w-0 text-sm">
            <NuxtLink :to="`/seances/${p.seance_id}`" class="font-semibold text-slate-800 hover:text-brand-700 hover:underline">{{ p.seance }}</NuxtLink>
            <p class="text-xs text-slate-500">{{ formaterDateHeure(p.date) }}</p>
            <p class="mt-1.5 flex flex-wrap items-center gap-2">
              <span class="rounded px-2 py-0.5 text-xs font-semibold" :class="couleur(p.decision)">{{ p.decision_libelle ?? (new Date(p.date).getTime() > Date.now() ? 'À venir' : 'Décision à saisir') }}</span>
              <span v-if="estSuperAdmin && p.informe_le && p.decision" class="text-xs text-slate-500">E-mail envoyé le {{ formaterDate(p.informe_le) }}</span>
            </p>
            <p v-if="p.observation" class="mt-1.5 text-xs italic text-slate-500">« {{ p.observation }} »</p>
          </div>
        </div>
        <div v-if="estSuperAdmin" class="flex flex-wrap items-center gap-1.5 ps-16">
          <Button size="sm" variant="outline" @click="imprimerFiche(p)"><Printer /> Fiche</Button>
          <Button v-if="doctorant.est_candidat && p.decision" size="sm" variant="outline" @click="evaluer(p)"><Gavel /> Modifier la décision</Button>
          <Button v-else-if="doctorant.est_candidat && !(prochaine?.action === 'decider' && p === derniere)" size="sm" variant="outline" @click="evaluer(p)"><Plus /> Décision</Button>
          <Button v-if="p.renvoi" size="sm" variant="outline" :disabled="enCours !== null" @click="aRenvoyer = p"><Send /> Renvoyer l'e-mail</Button>
        </div>
      </li>
    </ul>
    <p v-else class="px-5 py-6 text-center text-sm text-slate-400">Aucune présentation pour l'instant.</p>
    <DialogueDecisionCandidat v-if="estSuperAdmin" v-model:open="decision" :passage="aDecider" @enregistre="apresDecision" />

    <AlertDialog v-model:open="confirmerInformation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Informer {{ doctorant.nom_complet }} ?</AlertDialogTitle>
          <AlertDialogDescription>Un e-mail part aussitôt avec la décision du jury « {{ derniere?.decision_libelle }} », l'évaluation du projet et les remarques.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="enCours !== null">Annuler</AlertDialogCancel>
          <Button :disabled="enCours !== null" @click="derniere && envoyer(derniere, false)"><Loader2 v-if="enCours !== null" class="animate-spin" /><Mail v-else /> Informer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <AlertDialog :open="aRenvoyer !== null" @update:open="o => { if (!o) aRenvoyer = null }">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Renvoyer l'e-mail à {{ doctorant.nom_complet }} ?</AlertDialogTitle>
          <AlertDialogDescription v-if="aRenvoyer?.renvoi === 'admission'">L'e-mail d'admission repart avec la lettre d'admission et la liste signée des candidats admis, et un nouveau lien d'accès s'il ne s'est jamais connecté.</AlertDialogDescription>
          <AlertDialogDescription v-else>La décision du jury « {{ aRenvoyer?.decision_libelle }} » repart avec l'évaluation du projet et les remarques.</AlertDialogDescription>
        </AlertDialogHeader>
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="enCours !== null">Annuler</AlertDialogCancel>
          <Button :disabled="enCours !== null" @click="aRenvoyer && envoyer(aRenvoyer, true)"><Loader2 v-if="enCours !== null" class="animate-spin" /><Send v-else /> Renvoyer</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>

    <AlertDialog v-model:open="confirmation">
      <AlertDialogContent>
        <AlertDialogHeader>
          <AlertDialogTitle>Admettre {{ doctorant.nom_complet }} ?</AlertDialogTitle>
          <AlertDialogDescription>En une seule fois :</AlertDialogDescription>
        </AlertDialogHeader>
        <ul class="grid list-disc gap-1 ps-5 text-sm text-slate-600">
          <li>il devient doctorant et reçoit son matricule ;</li>
          <li>il est inscrit en D1 pour l'année en cours, avec ses droits d'inscription ;</li>
          <li>la lettre d'admission et la fiche d'évaluation sont délivrées ;</li>
          <li>il reçoit un e-mail avec la lettre, la liste signée des candidats admis et son lien d'accès à la plateforme.</li>
        </ul>
        <AvertissementDirecteurs v-if="confirmation" :candidats="[doctorant.id]" />
        <EssaiAdmission v-if="confirmation" :doctorant="doctorant.id" :nom="doctorant.nom_complet" :occupe="envoi" />
        <AlertDialogFooter>
          <AlertDialogCancel :disabled="envoi">Annuler</AlertDialogCancel>
          <Button :disabled="envoi" @click="admettre"><Loader2 v-if="envoi" class="animate-spin" /><UserCheck v-else /> Admettre</Button>
        </AlertDialogFooter>
      </AlertDialogContent>
    </AlertDialog>
  </section>
</template>
