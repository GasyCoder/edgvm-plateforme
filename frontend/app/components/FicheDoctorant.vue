<script setup lang="ts">
import { CalendarPlus, ClipboardCheck, FileUp, GraduationCap, FileUser, IdCard, Mail, MoreHorizontal, Network, Paperclip, Pencil, Phone, Printer, Send, Stamp, Trash2, TriangleAlert, UserRound, Users, Wallet } from '@lucide/vue'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import type { Doctorant, Inscription, Ressource } from '~/types'

/**
 * Dossier complet d'un doctorant, pour l'administration et les membres d'équipe (l'API ne renvoie que ce qui est permis).
 * Le doctorant voit le sien dans DoctorantDossier ; un candidat a sa propre vue (FicheCandidat).
 */
const props = defineProps<{ id: string }>()

const api = useApi()
const { estSuperAdmin } = useAuth()
const { data: doctorant, status, refresh, error } = useDonnees(
  () => `doctorant-${props.id}`,
  () => api<Ressource<Doctorant>>(`/api/doctorants/${props.id}`).then(r => r.data),
)

const actes = ref<{ ouvrir: () => void } | null>(null)
const dialogueInscription = ref(false)
const inscriptionModifiee = ref<Inscription | null>(null)
const envoiLien = ref(false)
const suppression = ref(false)
const dialogueComite = ref(false)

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

/* « ?inscrire=1 » (depuis la liste) ouvre la fenêtre d'inscription ; « ?pieces=1 » (après création) ouvre les pièces jointes. */
const route = useRoute()
watch(doctorant, async (fiche) => {
  if (!fiche) return
  if (fiche.peut.modifier && route.query.inscrire === '1') {
    ouvrirInscription()
    navigateTo({ query: { ...route.query, inscrire: undefined } }, { replace: true })
  }
  /* Anciens liens (notifications, e-mails) : « ?section=paiements » et « ?pieces=1 » ouvrent le volet correspondant */
  if (route.query.section === 'paiements' || route.query.pieces === '1') {
    navigateTo({ query: { ...route.query, section: undefined, pieces: undefined, volet: route.query.pieces === '1' ? 'pieces' : 'paiements' } }, { replace: true })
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
    ['Référence du dossier', d.reference_dossier ?? ''],
    ['Genre', d.genre === 'F' ? 'Féminin' : d.genre === 'M' ? 'Masculin' : ''],
    ['Date de naissance', [formaterDate(d.date_naissance), d.lieu_naissance].filter(Boolean).join(' à ')],
    ['Nationalité', d.nationalite],
    ['Mère', d.nom_mere],
    ["Pièce d'identité", [d.numero_piece, [d.piece_delivree_le && `délivrée le ${formaterDate(d.piece_delivree_le)}`, d.piece_delivree_a && `à ${d.piece_delivree_a}`].filter(Boolean).join(' ')].filter(Boolean).join(', ')],
    ['Baccalauréat', [d.bac_serie && `Série ${d.bac_serie}`, d.bac_annee && String(d.bac_annee)].filter(Boolean).join(', ')],
    ['Diplôme', d.diplome],
    ['Université de délivrance', d.universite_diplome],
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

/* Volets de la fiche, gardés dans l'adresse (?volet=) ; tous restent montés pour garder leurs données et leurs fenêtres */
type Volet = 'these' | 'paiements' | 'evaluations' | 'actes' | 'pieces' | 'identite'
const volets = computed(() => [
  { valeur: 'these' as const, libelle: 'Thèse et inscriptions', icone: GraduationCap },
  ...(estSuperAdmin.value ? [{ valeur: 'paiements' as const, libelle: 'Paiements', icone: Wallet }] : []),
  { valeur: 'evaluations' as const, libelle: 'Évaluations', icone: ClipboardCheck },
  { valeur: 'actes' as const, libelle: 'Actes', icone: Stamp },
  { valeur: 'pieces' as const, libelle: 'Pièces jointes', icone: Paperclip },
  { valeur: 'identite' as const, libelle: estSuperAdmin.value ? 'Identité et compte' : 'Identité', icone: IdCard },
])
const volet = computed<Volet>({
  get: () => volets.value.find(v => v.valeur === route.query.volet)?.valeur ?? 'these',
  set: valeur => navigateTo({ query: { ...route.query, volet: valeur === 'these' ? undefined : valeur } }, { replace: true }),
})
function delivrerActe() {
  volet.value = 'actes'
  actes.value?.ouvrir()
}

/* Repères du résumé : équipe, inscription de l'année, direction de la thèse, paiement */
const reperes = computed(() => {
  const d = doctorant.value
  if (!d) return []
  const i = d.inscription_courante
  const p = d.paiement
  return [
    { libelle: "Équipe d'accueil", valeur: d.equipe?.sigle ?? 'Non renseignée', detail: d.equipe?.nom, icone: Network },
    { libelle: 'Inscription', valeur: i ? `${i.niveau_aff}, ${i.annee?.libelle ?? ''}` : 'Pas inscrit cette année', detail: i?.statut_libelle ?? (d.derniere_inscription ? `Dernière : ${d.derniere_inscription.niveau_aff}, ${d.derniere_inscription.annee?.libelle ?? ''}` : null), icone: CalendarPlus },
    { libelle: 'Direction de la thèse', valeur: d.directeur_these || 'Non renseignée', detail: [d.co_directeur, d.co_encadrant].filter(Boolean).join(', ') || null, icone: UserRound },
    ...(p && estSuperAdmin.value ? [{ libelle: 'Reste à payer', valeur: p.reste !== undefined ? formaterMontant(p.reste) : p.statut_libelle, detail: p.reste !== undefined ? p.statut_libelle : null, icone: Wallet }] : p ? [{ libelle: 'Paiement', valeur: p.statut_libelle, detail: null, icone: Wallet }] : []),
  ]
})

useHead(() => ({ title: doctorant.value ? doctorant.value.nom_complet : 'Dossier doctorant' }))
</script>

<template>
  <SqueletteFiche v-if="status === 'pending' && !doctorant" />

  <EtatVide v-else-if="error" :icone="TriangleAlert" titre="Dossier inaccessible" :texte="messageErreur(error, 'Ce dossier est introuvable.')" />

  <FicheCandidat v-else-if="doctorant?.est_candidat" :doctorant="doctorant" @change="refresh()" />

  <div v-else-if="doctorant" class="grid gap-5">
    <!-- Résumé : identité, actions, repères séparés par des filets -->
    <section class="carte-app @container/resume overflow-hidden">
      <div class="flex flex-col gap-4 p-4 sm:p-5 @3xl/resume:flex-row @3xl/resume:items-center @3xl/resume:justify-between">
        <div class="flex min-w-0 items-center gap-4">
          <img v-if="doctorant.photo_url" :src="doctorant.photo_url" :alt="`Photo de ${doctorant.nom_complet}`" class="size-16 flex-none rounded-full border border-gray-200 object-cover object-top">
          <span v-else class="flex size-16 flex-none items-center justify-center rounded-full text-lg font-semibold text-white" :class="couleurAvatar(doctorant.nom_complet)">{{ initiales(doctorant.nom_complet) }}</span>
          <div class="min-w-0">
            <h1 class="text-xl font-bold leading-snug tracking-tight text-slate-800 sm:text-2xl">{{ doctorant.nom_complet }}</h1>
            <div class="mt-1 flex flex-wrap items-center gap-2 text-sm text-slate-500">
              <span class="tabular-nums">{{ doctorant.matricule }}</span>
              <BadgeStatut :statut="doctorant.statut" :libelle="doctorant.statut_libelle" />
              <BadgeNiveau :inscription="doctorant.inscription_courante" :derniere="doctorant.derniere_inscription" :resultat-en-cours="doctorant.resultat_en_cours" />
              <span v-if="doctorant.est_boursier" class="inline-flex items-center gap-1 rounded bg-brand-50 px-1.5 py-0.5 text-xs font-semibold text-brand-700"><GraduationCap class="size-3.5" aria-hidden="true" />Boursier</span>
              <span v-if="doctorant.est_retardataire" class="rounded bg-sun-100 px-1.5 py-0.5 text-xs font-semibold text-sun-800">Retardataire</span>
            </div>
          </div>
        </div>
        <div v-if="doctorant.peut.modifier" class="flex flex-none flex-wrap gap-2">
          <Button @click="ouvrirInscription()"><CalendarPlus /> Inscrire</Button>
          <Button variant="outline" class="bg-white" as-child>
            <NuxtLink :to="cheminDossier(doctorant, '/modifier')"><Pencil /> Modifier</NuxtLink>
          </Button>
          <Button variant="outline" class="bg-white" @click="delivrerActe"><Stamp /> Délivrer un acte</Button>
          <DropdownMenu v-if="estSuperAdmin">
            <DropdownMenuTrigger as-child>
              <Button variant="outline" size="icon" class="bg-white" aria-label="Autres actions"><MoreHorizontal /></Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-60">
              <DropdownMenuItem v-if="doctorant.url_carte" as-child>
                <a :href="doctorant.url_carte" target="_blank" rel="noopener"><IdCard /> Carte de doctorat<span v-if="!doctorant.photo_url" class="ms-auto text-xs text-slate-400">sans photo</span></a>
              </DropdownMenuItem>
              <DropdownMenuItem v-if="doctorant.url_fiche_inscription" as-child>
                <a :href="doctorant.url_fiche_inscription" target="_blank" rel="noopener"><FileUser /> Fiche d'inscription{{ doctorant.inscription_courante?.niveau === 'D1' ? ' (vierge)' : '' }}</a>
              </DropdownMenuItem>
              <DropdownMenuItem v-if="doctorant.url_fiche_inscription" as-child>
                <a :href="versionWord(doctorant.url_fiche_inscription)"><FileUser /> Fiche d'inscription, Word</a>
              </DropdownMenuItem>
              <DropdownMenuItem v-if="doctorant.email" as-child>
                <NuxtLink :to="{ path: '/messages/ecrire', query: { doctorant: doctorant.id } }"><Mail /> Envoyer un e-mail</NuxtLink>
              </DropdownMenuItem>
              <DropdownMenuItem v-if="doctorant.compte" :disabled="envoiLien" @select="renvoyerLien"><Send /> Renvoyer le lien d'accès</DropdownMenuItem>
              <DropdownMenuSeparator />
              <DropdownMenuItem class="text-destructive" @select="suppression = true"><Trash2 /> Supprimer le dossier</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </div>
      <dl class="grid border-t border-gray-200 @2xl/resume:grid-cols-2 @5xl/resume:auto-cols-fr @5xl/resume:grid-flow-col @5xl/resume:grid-cols-none">
        <div v-for="r in reperes" :key="r.libelle" class="flex min-w-0 gap-3 border-gray-200 px-4 py-3 not-last:border-b sm:px-5 @2xl/resume:odd:border-e @5xl/resume:not-last:border-e @5xl/resume:border-b-0">
          <component :is="r.icone" class="mt-0.5 size-[1.15rem] flex-none text-slate-400" :stroke-width="1.8" aria-hidden="true" />
          <div class="min-w-0">
            <dt class="text-xs text-slate-500">{{ r.libelle }}</dt>
            <dd class="text-sm font-semibold leading-snug text-slate-800">{{ r.valeur }}<span v-if="r.detail" class="block truncate text-xs font-normal text-slate-500" :title="r.detail">{{ r.detail }}</span></dd>
          </div>
        </div>
      </dl>
    </section>

    <AnomaliesDossier v-if="estSuperAdmin" :doctorant-id="doctorant.id" @change="refresh()" />

    <p v-if="doctorant.inscription_courante?.derogation_en_attente" class="carte-app bord-gauche etat-attention flex gap-3 px-4 py-3 text-sm text-sun-800 sm:px-5">
      <TriangleAlert class="size-5 flex-none" aria-hidden="true" />
      Dérogation en attente de décision pour {{ doctorant.inscription_courante.annee?.libelle }}. Aucune attestation ne pourra être délivrée avant la décision.
    </p>

    <!-- Volets -->
    <div class="grid gap-5">
      <div class="carte-app overflow-hidden">
        <OngletsCompteurs v-model="volet" :options="volets" libelle="Parties du dossier" class="border-b-0" />
      </div>

      <div v-show="volet === 'these'" class="grid gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="grid content-start gap-5">
          <CarteCandidature v-if="doctorant.candidature && estSuperAdmin" :doctorant="doctorant" @admis="refresh()" @change="refresh()" />

          <section class="carte-app overflow-hidden" aria-labelledby="titre-these">
            <h2 id="titre-these" class="flex items-center gap-2 border-b border-gray-200 px-5 py-3 font-semibold text-slate-800"><GraduationCap class="size-[1.15rem] text-brand-600" aria-hidden="true" /> Thèse</h2>
            <div class="grid gap-4 px-5 py-4 text-sm">
              <div>
                <p class="text-xs text-slate-500">Sujet</p>
                <p class="mt-0.5 font-medium leading-relaxed text-slate-800">{{ doctorant.sujet_these || 'Non renseigné' }}</p>
              </div>
              <div>
                <p class="text-xs text-slate-500">Équipe d'accueil</p>
                <p class="mt-0.5 text-slate-700">{{ doctorant.equipe ? `${doctorant.equipe.sigle}, ${doctorant.equipe.nom}` : 'Non renseignée' }}</p>
              </div>
              <div class="grid gap-4 sm:grid-cols-3">
                <div>
                  <p class="text-xs text-slate-500">Directeur de thèse</p>
                  <p class="mt-0.5 text-slate-700">{{ doctorant.directeur_these || 'Non renseigné' }}</p>
                </div>
                <div v-if="doctorant.co_directeur">
                  <p class="text-xs text-slate-500">Co-directeur</p>
                  <p class="mt-0.5 text-slate-700">{{ doctorant.co_directeur }}</p>
                </div>
                <div v-if="doctorant.co_encadrant">
                  <p class="text-xs text-slate-500">Co-encadrant</p>
                  <p class="mt-0.5 text-slate-700">{{ doctorant.co_encadrant }}</p>
                </div>
              </div>
            </div>
            <div v-if="estSuperAdmin || doctorant.comite_suivi?.length" class="flex flex-wrap items-start justify-between gap-3 border-t border-gray-200 px-5 py-4 text-sm">
              <div class="min-w-0">
                <p class="text-xs text-slate-500">Comité de suivi, personnalités extérieures</p>
                <p v-for="p in doctorant.comite_suivi" :key="p.nom_avec_titre" class="mt-0.5 text-slate-700">{{ p.nom_avec_titre }}<span v-if="p.etablissement" class="text-slate-500">, {{ p.etablissement }}</span></p>
                <p v-if="!doctorant.comite_suivi?.length" class="mt-0.5 text-slate-700">Non renseignées</p>
              </div>
              <div v-if="estSuperAdmin" class="flex flex-none flex-wrap gap-2">
                <Button size="sm" variant="outline" @click="dialogueComite = true"><Users /> {{ doctorant.comite_suivi?.length ? 'Modifier' : 'Ajouter' }}</Button>
                <Button v-if="doctorant.formulaire_comite" size="sm" variant="outline" as-child>
                  <a :href="`/telechargements/doctorants/${doctorant.id}/formulaire-comite.pdf`" target="_blank" rel="noopener"><Printer /> {{ doctorant.formulaire_comite.titre }}</a>
                </Button>
              </div>
            </div>
          </section>

          <section class="carte-app overflow-hidden" aria-labelledby="titre-inscriptions">
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 px-5 py-2.5">
              <h2 id="titre-inscriptions" class="flex items-center gap-2 font-semibold text-slate-800">
                <CalendarPlus class="size-[1.15rem] text-brand-600" aria-hidden="true" /> Inscriptions
                <span class="min-w-5 rounded-full bg-gray-100 px-1.5 text-center text-xs font-medium tabular-nums text-slate-500">{{ doctorant.inscriptions?.length ?? 0 }}</span>
              </h2>
              <Button v-if="doctorant.peut.modifier" variant="outline" size="sm" @click="ouvrirInscription()"><CalendarPlus /> Ajouter</Button>
            </div>
            <p v-if="!doctorant.inscriptions?.length" class="px-5 py-4 text-sm text-slate-500">Aucune inscription enregistrée.</p>
            <ul v-else class="divide-y divide-gray-200">
              <li v-for="inscription in doctorant.inscriptions" :key="inscription.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3" :class="inscription.derogation_en_attente ? 'bord-gauche etat-attention' : ''">
                <div class="min-w-28">
                  <p class="font-medium text-slate-800">{{ inscription.annee?.libelle }}</p>
                  <p class="text-xs text-slate-500">{{ inscription.type_libelle }}<template v-if="inscription.code_redoublement_libelle"> · {{ inscription.code_redoublement_libelle }}</template></p>
                </div>
                <BadgeNiveau :inscription="inscription" />
                <BadgeStatut :statut="inscription.statut" :libelle="inscription.statut_libelle" />
                <span v-if="inscription.frais" class="text-sm tabular-nums text-slate-500">{{ formaterMontant(inscription.frais) }}</span>
                <span v-if="inscription.decision_derogation" class="w-full text-xs text-slate-500 sm:w-auto">{{ inscription.decision_derogation }}</span>
                <span v-if="inscription.est_derogation && (inscription.duree_derogation_mois || inscription.demande_derogation || doctorant.peut.modifier)" class="flex w-full flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 sm:w-auto">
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
                <Button v-if="doctorant.peut.modifier" variant="ghost" size="icon-sm" class="ml-auto text-slate-400 hover:text-brand-700" aria-label="Modifier l'inscription" @click="ouvrirInscription(inscription)">
                  <Pencil />
                </Button>
              </li>
            </ul>
          </section>
        </div>
        <div class="grid content-start gap-5">
          <CarteThese v-if="doctorant.these && parcoursVisible" :doctorant="doctorant" @change="refresh()" />
          <section v-else class="carte-app px-5 py-4 text-sm text-slate-500">
            <p class="flex items-center gap-2 font-semibold text-slate-800"><GraduationCap class="size-[1.15rem] text-brand-600" aria-hidden="true" /> Parcours de la thèse</p>
            <p class="mt-2">Dépôt du livre, commission de lecture et soutenance s'affichent à partir de la D3.</p>
          </section>
        </div>
      </div>

      <div v-if="estSuperAdmin" v-show="volet === 'paiements'" id="paiements">
        <CartePaiements :doctorant-id="doctorant.id" :nom-complet="doctorant.nom_complet" @change="refresh()" />
      </div>

      <div v-show="volet === 'evaluations'">
        <EvaluationsDoctorant :doctorant="doctorant" @enregistre="refresh()" />
      </div>

      <div v-show="volet === 'actes'">
        <ActesDoctorant ref="actes" :doctorant="doctorant" />
      </div>

      <div v-show="volet === 'pieces'" id="pieces">
        <PiecesJointes :doctorant-id="doctorant.id" :peut-ajouter="estSuperAdmin" />
      </div>

      <div v-show="volet === 'identite'" class="grid gap-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section class="carte-app overflow-hidden" aria-labelledby="titre-identite">
          <h2 id="titre-identite" class="flex items-center gap-2 border-b border-gray-200 px-5 py-3 font-semibold text-slate-800"><IdCard class="size-[1.15rem] text-brand-600" aria-hidden="true" /> Identité</h2>
          <dl v-if="identite.length" class="grid gap-x-6 gap-y-3 px-5 py-4 text-sm sm:grid-cols-2">
            <div v-for="[libelle, valeur] in identite" :key="libelle" :class="libelle === 'Adresse' || libelle === 'Bourse' ? 'sm:col-span-2' : ''">
              <dt class="text-xs text-slate-500">{{ libelle }}</dt>
              <dd class="mt-0.5 font-medium text-slate-800">{{ valeur }}</dd>
            </div>
          </dl>
          <p v-else class="px-5 py-4 text-sm text-slate-500">Aucune information d'identité.</p>
        </section>

        <div class="grid content-start gap-5">
          <section class="carte-app overflow-hidden" aria-labelledby="titre-contact">
            <h2 id="titre-contact" class="flex items-center gap-2 border-b border-gray-200 px-5 py-3 font-semibold text-slate-800"><Mail class="size-[1.15rem] text-brand-600" aria-hidden="true" /> Contact</h2>
            <div class="grid gap-2.5 px-5 py-4 text-sm">
              <a v-if="doctorant.email" :href="`mailto:${doctorant.email}`" class="flex items-center gap-2 break-all text-slate-700 hover:text-brand-700 hover:underline"><Mail class="size-4 flex-none text-slate-400" />{{ doctorant.email }}</a>
              <a v-if="doctorant.telephone" :href="`tel:${doctorant.telephone}`" class="flex items-center gap-2 text-slate-700 hover:text-brand-700 hover:underline"><Phone class="size-4 flex-none text-slate-400" />{{ doctorant.telephone }}</a>
              <p v-if="!doctorant.email && !doctorant.telephone" class="text-slate-500">Aucun contact.</p>
            </div>
          </section>

          <section v-if="estSuperAdmin && doctorant.compte" class="carte-app overflow-hidden" aria-labelledby="titre-compte">
            <h2 id="titre-compte" class="flex items-center gap-2 border-b border-gray-200 px-5 py-3 font-semibold text-slate-800"><UserRound class="size-[1.15rem] text-brand-600" aria-hidden="true" /> Compte</h2>
            <div class="grid gap-2.5 px-5 py-4 text-sm text-slate-700">
              <p>{{ doctorant.compte.derniere_connexion_le ? `Dernière connexion : ${formaterDateHeure(doctorant.compte.derniere_connexion_le)}` : "Le doctorant ne s'est jamais connecté." }}</p>
              <p>Annuaire du site : {{ doctorant.visible_annuaire ? 'visible' : 'non visible' }}</p>
              <p v-if="doctorant.observation" class="rounded-md bg-gray-50 p-3 text-slate-600">{{ doctorant.observation }}</p>
              <Button variant="outline" size="sm" class="justify-self-start" :disabled="envoiLien" @click="renvoyerLien"><Send /> Renvoyer le lien d'accès</Button>
            </div>
          </section>
        </div>
      </div>
    </div>

    <DialogueSuppressionDoctorants v-if="estSuperAdmin" v-model:open="suppression" :doctorants="[{ id: doctorant.id, nom_complet: doctorant.nom_complet }]" @supprime="navigateTo('/doctorants')" />
    <DialogueDemandeDerogation v-if="doctorant.peut.modifier" v-model:open="dialogueDemande" :inscription="inscriptionDemande" @enregistre="refresh()" />
    <DialogueInscription v-if="doctorant.peut.modifier" v-model:open="dialogueInscription" :doctorant="doctorant" :inscription="inscriptionModifiee" @enregistree="refresh()" />
    <DialogueComiteSuivi v-if="estSuperAdmin" v-model:open="dialogueComite" :doctorant="{ id: doctorant.id, nom_complet: doctorant.nom_complet, equipe: doctorant.equipe?.sigle }" :comite="doctorant.comite_suivi ?? []" :proposition="doctorant.formulaire_comite?.proposition" @enregistre="refresh()" />
  </div>
</template>
