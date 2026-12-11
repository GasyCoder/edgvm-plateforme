<script setup lang="ts">
import { CalendarPlus, FileUp, GraduationCap, IdCard, Mail, Paperclip, Pencil, Phone, Send, Stamp, Trash2, TriangleAlert } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import type { Doctorant, Inscription, Ressource } from '~/types'

/**
 * Dossier complet d'un doctorant. Ce qui s'affiche dépend du rôle (l'API ne renvoie que ce qui est permis).
 */
const props = defineProps<{ id: string }>()

const api = useApi()
const { estSuperAdmin, estDoctorant, utilisateur } = useAuth()
/* Un candidat jamais admis peut être supprimé ; retour à la liste des candidats ensuite */
const suppression = ref(false)
const { data: doctorant, status, refresh, error } = useAsyncData(
  () => `doctorant-${props.id}`,
  () => api<Ressource<Doctorant>>(`/api/doctorants/${props.id}`).then(r => r.data),
  { lazy: true },
)

const actes = ref<{ ouvrir: () => void } | null>(null)
const dialogueInscription = ref(false)
const inscriptionModifiee = ref<Inscription | null>(null)
const envoiLien = ref(false)

/* Lettre de demande et période d'une dérogation déjà enregistrée */
const dialogueDemande = ref(false)
const inscriptionDemande = ref<Inscription | null>(null)
const ouvrirDemande = (inscription: Inscription) => {
  inscriptionDemande.value = inscription
  dialogueDemande.value = true
}
const ouvrirInscription = (inscription: Inscription | null = null) => {
  inscriptionModifiee.value = inscription
  dialogueInscription.value = true
}

/* « ?inscrire=1 » (depuis la liste) ouvre la fenêtre d'inscription ; « ?pieces=1 » (après création) amène aux pièces jointes. */
const route = useRoute()
watch(doctorant, async (fiche) => {
  if (!fiche) return
  if (fiche.peut.modifier && route.query.inscrire === '1') {
    ouvrirInscription()
    navigateTo({ query: { ...route.query, inscrire: undefined } }, { replace: true })
  }
  if (route.query.section === 'paiements') {
    await nextTick()
    document.getElementById('paiements')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
  }
  if (route.query.pieces === '1') {
    await nextTick()
    document.getElementById('pieces')?.scrollIntoView({ behavior: 'smooth', block: 'start' })
    navigateTo({ query: { ...route.query, pieces: undefined } }, { replace: true })
  }
}, { immediate: true })

async function renvoyerLien() {
  if (!doctorant.value?.compte) return
  envoiLien.value = true
  try {
    const reponse = await api<{ message: string }>(`/api/comptes/${doctorant.value.compte.id}/lien-acces`, { method: 'POST' })
    toast.success(reponse.message)
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    envoiLien.value = false
  }
}

const identite = computed(() => {
  const d = doctorant.value
  if (!d) return []
  return [
    ['Matricule', d.matricule],
    ['Genre', d.genre === 'F' ? 'Féminin' : d.genre === 'M' ? 'Masculin' : ''],
    ['Date de naissance', [formaterDate(d.date_naissance), d.lieu_naissance].filter(Boolean).join(' à ')],
    ['Nationalité', d.nationalite],
    ['Mère', d.nom_mere],
    ["Pièce d'identité", [d.numero_piece, [d.piece_delivree_le && `délivrée le ${formaterDate(d.piece_delivree_le)}`, d.piece_delivree_a && `à ${d.piece_delivree_a}`].filter(Boolean).join(' ')].filter(Boolean).join(', ')],
    ['Baccalauréat', [d.bac_serie && `Série ${d.bac_serie}`, d.bac_annee && String(d.bac_annee)].filter(Boolean).join(', ')],
    ['Bourse', d.est_boursier ? [d.taux_bourse !== null && d.taux_bourse !== undefined && `${d.taux_bourse} %`, d.bourse_demandee_le && `demandée le ${formaterDate(d.bourse_demandee_le)}`, d.bourse_reference && `réf. ${d.bourse_reference}`].filter(Boolean).join(', ') : ''],
    ['Adresse', d.adresse],
  ].filter(([, valeur]) => valeur) as [string, string][]
})

/*
 * Parcours de la thèse (livre, commission de lecture, soutenance) : à partir de la D3, dérogation comprise.
 * Reste affiché si une étape est déjà enregistrée, pour ne pas cacher un dossier en cours.
 */
const parcoursVisible = computed(() => {
  const d = doctorant.value
  if (!d?.these) return false
  const t = d.these
  const enD3 = d.inscriptions?.some(i => i.niveau === 'D3' && i.statut !== 'annulee') ?? false
  return enD3 || !!(t.livre_depose_le || t.lecture_le || t.corrections_validees_le || t.livre_final_depose_le || t.soutenance || t.commission?.length)
})

useHead(() => ({ title: doctorant.value ? doctorant.value.nom_complet : 'Dossier doctorant' }))
</script>

<template>
  <SqueletteFiche v-if="status === 'pending' && !doctorant" />

  <EtatVide v-else-if="error" :icone="TriangleAlert" titre="Dossier inaccessible" :texte="messageErreur(error, 'Ce dossier est introuvable.')" />

  <div v-else-if="doctorant" class="grid gap-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
      <div class="flex min-w-0 items-center gap-4">
        <img v-if="doctorant.photo_url" :src="doctorant.photo_url" :alt="`Photo de ${doctorant.nom_complet}`" class="size-16 flex-none rounded-full border border-gray-200 object-cover object-top">
        <span v-else class="flex size-14 flex-none items-center justify-center rounded-full bg-brand-800 text-lg font-semibold text-white">{{ initiales(doctorant.nom_complet) }}</span>
        <div class="min-w-0">
          <h1 class="truncate text-2xl font-bold tracking-tight text-brand-900">{{ doctorant.nom_complet }}</h1>
          <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
            <span>{{ doctorant.matricule }}</span>
            <BadgeStatut :statut="doctorant.statut" :libelle="doctorant.statut_libelle" />
            <BadgeNiveau v-if="!doctorant.est_candidat" :inscription="doctorant.inscription_courante" />
            <span v-if="doctorant.est_boursier" class="inline-flex items-center gap-1 rounded bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700"><GraduationCap class="size-3.5" aria-hidden="true" />Boursier</span>
            <BadgePaiement v-if="doctorant.paiement && doctorant.paiement.statut !== 'rien_a_payer'" :statut="doctorant.paiement.statut" :libelle="doctorant.paiement.statut_libelle" />
          </div>
        </div>
      </div>
      <div v-if="doctorant.peut.modifier" class="flex flex-wrap gap-2">
        <Button variant="outline" as-child>
          <NuxtLink :to="cheminDossier(doctorant, '/modifier')"><Pencil /> Modifier</NuxtLink>
        </Button>
        <Button v-if="!doctorant.est_candidat" variant="outline" @click="actes?.ouvrir()"><Stamp /> Délivrer un acte</Button>
        <Button v-if="doctorant.url_carte && !doctorant.est_candidat" variant="outline" as-child :title="doctorant.photo_url ? undefined : 'Sans photo : ajoutez-la depuis « Modifier »'">
          <a :href="doctorant.url_carte" target="_blank" rel="noopener"><IdCard /> Carte de doctorat</a>
        </Button>
        <Button v-if="!doctorant.est_candidat" @click="ouvrirInscription()"><CalendarPlus /> Inscrire</Button>
        <Button v-if="doctorant.est_candidat && estSuperAdmin" variant="outline" class="text-destructive hover:text-destructive" @click="suppression = true"><Trash2 /> Supprimer</Button>
      </div>
    </div>

    <AnomaliesDossier v-if="estSuperAdmin" :doctorant-id="doctorant.id" @change="refresh()" />

    <div
      v-if="doctorant.inscription_courante?.derogation_en_attente"
      class="flex gap-3 rounded-lg border border-sun-300 bg-sun-50 p-4 text-sm text-sun-700"
    >
      <TriangleAlert class="size-5 flex-none" />
      <p>Dérogation en attente de décision pour {{ doctorant.inscription_courante.annee?.libelle }}. Aucune attestation ne pourra être délivrée avant la décision.</p>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
      <div class="grid content-start gap-6 lg:col-span-2">
        <CarteCandidature v-if="doctorant.candidature && (doctorant.est_candidat || estSuperAdmin)" :doctorant="doctorant" @admis="refresh()" @change="refresh()" />

        <Card>
          <CardHeader><CardTitle>{{ doctorant.est_candidat ? 'Projet de thèse' : 'Thèse' }}</CardTitle></CardHeader>
          <CardContent class="grid gap-3 text-sm">
            <div>
              <p class="text-muted-foreground">Équipe d'accueil</p>
              <p class="font-medium">{{ doctorant.equipe ? `${doctorant.equipe.sigle}, ${doctorant.equipe.nom}` : 'Non renseignée' }}</p>
            </div>
            <div>
              <p class="text-muted-foreground">Sujet</p>
              <p class="font-medium">{{ doctorant.sujet_these || 'Non renseigné' }}</p>
            </div>
            <div class="grid gap-3 sm:grid-cols-3">
              <div>
                <p class="text-muted-foreground">Directeur de thèse</p>
                <p class="font-medium">{{ doctorant.directeur_these || 'Non renseigné' }}</p>
              </div>
              <div v-if="doctorant.co_directeur">
                <p class="text-muted-foreground">Co-directeur</p>
                <p class="font-medium">{{ doctorant.co_directeur }}</p>
              </div>
              <div v-if="doctorant.co_encadrant">
                <p class="text-muted-foreground">Co-encadrant</p>
                <p class="font-medium">{{ doctorant.co_encadrant }}</p>
              </div>
            </div>
          </CardContent>
        </Card>

        <Card v-if="!doctorant.est_candidat">
          <CardHeader class="flex flex-row items-center justify-between">
            <CardTitle>Inscriptions</CardTitle>
            <Button v-if="doctorant.peut.modifier" variant="ghost" size="sm" @click="ouvrirInscription()"><CalendarPlus /> Ajouter</Button>
          </CardHeader>
          <CardContent>
            <p v-if="!doctorant.inscriptions?.length" class="text-sm text-muted-foreground">Aucune inscription enregistrée.</p>
            <ul v-else class="divide-y">
              <li v-for="inscription in doctorant.inscriptions" :key="inscription.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                <div class="min-w-28">
                  <p class="font-medium">{{ inscription.annee?.libelle }}</p>
                  <p class="text-xs text-muted-foreground">{{ inscription.type_libelle }}<template v-if="inscription.code_redoublement_libelle"> · {{ inscription.code_redoublement_libelle }}</template></p>
                </div>
                <BadgeNiveau :inscription="inscription" />
                <BadgeStatut :statut="inscription.statut" :libelle="inscription.statut_libelle" />
                <span v-if="inscription.frais" class="text-sm tabular-nums text-slate-500">{{ formaterMontant(inscription.frais) }}</span>
                <span v-if="inscription.decision_derogation" class="w-full text-xs text-muted-foreground sm:w-auto">{{ inscription.decision_derogation }}</span>
                <span v-if="inscription.est_derogation && (inscription.duree_derogation_mois || inscription.demande_derogation || doctorant.peut.modifier)" class="flex w-full flex-wrap items-center gap-x-3 gap-y-1 text-xs text-muted-foreground sm:w-auto">
                  <template v-if="inscription.duree_derogation_mois">Dérogation de {{ inscription.duree_derogation_mois }} mois</template>
                  <a v-if="inscription.demande_derogation" :href="`/telechargements/pieces/${inscription.demande_derogation.id}?afficher=1`" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-brand-700 underline-offset-2 hover:underline">
                    <Paperclip class="size-3.5" /> Demande
                  </a>
                  <button
                    v-if="doctorant.peut.modifier && inscription.statut !== 'annulee'"
                    type="button"
                    class="inline-flex items-center gap-1 font-medium underline-offset-2 hover:underline"
                    :class="inscription.demande_derogation ? 'text-slate-500' : 'text-brand-700'"
                    @click="ouvrirDemande(inscription)"
                  >
                    <FileUp v-if="!inscription.demande_derogation" class="size-3.5" />
                    {{ inscription.demande_derogation ? 'Remplacer' : 'Joindre la lettre' }}
                  </button>
                </span>
                <Button v-if="doctorant.peut.modifier" variant="ghost" size="icon-sm" class="ml-auto" aria-label="Modifier l'inscription" @click="ouvrirInscription(inscription)">
                  <Pencil />
                </Button>
              </li>
            </ul>
          </CardContent>
        </Card>

        <CartePaiements v-if="!doctorant.est_candidat && (estSuperAdmin || utilisateur?.doctorant_id === doctorant.id)" :doctorant-id="doctorant.id" :nom-complet="doctorant.nom_complet" @change="refresh()" />

        <PiecesJointes :doctorant-id="doctorant.id" :peut-ajouter="estSuperAdmin || utilisateur?.doctorant_id === doctorant.id" />

        <DemandesDocumentsDoctorant v-if="utilisateur?.doctorant_id === doctorant.id" />

        <DocumentsEcoleDoctorant v-if="utilisateur?.doctorant_id === doctorant.id" />
      </div>

      <div class="grid content-start gap-6">
        <CarteThese v-if="doctorant.these && parcoursVisible" :doctorant="doctorant" @change="refresh()" />
        <EvaluationsDoctorant v-if="!doctorant.est_candidat" :doctorant="doctorant" @enregistre="refresh()" />
        <ActesDoctorant v-if="!doctorant.est_candidat" ref="actes" :doctorant="doctorant" />

        <Card>
          <CardHeader><CardTitle>Contact</CardTitle></CardHeader>
          <CardContent class="grid gap-3 text-sm">
            <a v-if="doctorant.email" :href="`mailto:${doctorant.email}`" class="flex items-center gap-2 break-all hover:underline"><Mail class="size-4 flex-none text-muted-foreground" />{{ doctorant.email }}</a>
            <a v-if="doctorant.telephone" :href="`tel:${doctorant.telephone}`" class="flex items-center gap-2 hover:underline"><Phone class="size-4 flex-none text-muted-foreground" />{{ doctorant.telephone }}</a>
          </CardContent>
        </Card>

        <Card v-if="identite.length">
          <CardHeader><CardTitle>Identité</CardTitle></CardHeader>
          <CardContent>
            <dl class="grid gap-3 text-sm">
              <div v-for="[libelle, valeur] in identite" :key="libelle">
                <dt class="text-muted-foreground">{{ libelle }}</dt>
                <dd class="font-medium">{{ valeur }}</dd>
              </div>
            </dl>
          </CardContent>
        </Card>

        <Card v-if="estSuperAdmin && doctorant.compte">
          <CardHeader><CardTitle>Compte</CardTitle></CardHeader>
          <CardContent class="grid gap-3 text-sm">
            <p>
              <template v-if="doctorant.est_candidat">Pas encore d'accès à la plateforme : le lien d'accès part à l'admission.</template>
              <template v-else>{{ doctorant.compte.derniere_connexion_le ? `Dernière connexion : ${formaterDateHeure(doctorant.compte.derniere_connexion_le)}` : "Le doctorant ne s'est jamais connecté." }}</template>
            </p>
            <p>Annuaire du site : {{ doctorant.visible_annuaire ? 'visible' : 'non visible' }}</p>
            <p v-if="doctorant.observation" class="rounded-md bg-muted p-3">{{ doctorant.observation }}</p>
            <Button v-if="!doctorant.est_candidat" variant="outline" size="sm" :disabled="envoiLien" @click="renvoyerLien"><Send /> Renvoyer le lien d'accès</Button>
          </CardContent>
        </Card>

        <p v-if="estDoctorant" class="text-xs text-muted-foreground">Une information est inexacte ? Signalez-la à la scolarité de l'École.</p>
      </div>
    </div>

    <DialogueDemandeDerogation v-if="doctorant.peut.modifier" v-model:open="dialogueDemande" :inscription="inscriptionDemande" @enregistre="refresh()" />
    <DialogueInscription v-if="doctorant.peut.modifier" v-model:open="dialogueInscription" :doctorant="doctorant" :inscription="inscriptionModifiee" @enregistree="refresh()" />
    <DialogueSuppressionCandidats v-if="doctorant?.est_candidat && estSuperAdmin" v-model:open="suppression" :candidats="[{ id: doctorant.id, nom_complet: doctorant.nom_complet }]" @supprime="navigateTo('/candidats')" />
  </div>
</template>
