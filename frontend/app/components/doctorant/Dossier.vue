<script setup lang="ts">
import { BadgeCheck, BookOpenText, CalendarCheck, GraduationCap, IdCard, Mail, Network, Paperclip, Phone, TriangleAlert, UserRound, UsersRound } from '@lucide/vue'
import type { Component } from 'vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { Doctorant, Inscription, Ressource } from '~/types'

/**
 * « Mon dossier » : la carte de doctorat, puis quatre volets (thèse, inscriptions, pièces jointes, identité).
 * Les paiements, les actes et les documents ont leur propre page. L'API ne renvoie que ce que le doctorant peut voir.
 */
const props = defineProps<{ id: string }>()

const api = useApi()
const { utilisateur } = useAuth()
const { data: doctorant, status, error, refresh } = useAsyncData(
  () => `doctorant-${props.id}`,
  () => api<Ressource<Doctorant>>(`/api/doctorants/${props.id}`).then(r => r.data),
  { lazy: true },
)

type Volet = 'these' | 'inscriptions' | 'pieces' | 'identite'
const VOLETS: Array<{ valeur: Volet, libelle: string, icone: Component }> = [
  { valeur: 'these', libelle: 'Thèse', icone: BookOpenText },
  { valeur: 'inscriptions', libelle: 'Inscriptions', icone: CalendarCheck },
  { valeur: 'pieces', libelle: 'Pièces', icone: Paperclip },
  { valeur: 'identite', libelle: 'Identité', icone: IdCard },
]
/* Le volet ouvert reste dans l'adresse : le retour et le rechargement le retrouvent. */
const route = useRoute()
const router = useRouter()
const volet = computed<Volet>({
  get: () => VOLETS.find(v => v.valeur === route.query.volet)?.valeur ?? 'these',
  set: v => router.replace({ query: { ...route.query, volet: v === 'these' ? undefined : v } }),
})

const reperes = computed(() => {
  const d = doctorant.value
  return d ? [{ libelle: 'Équipe', valeur: d.equipe?.sigle ?? 'Non précisée' }, { libelle: 'Année', valeur: d.inscription_courante?.annee?.libelle ?? 'Non inscrit' }, { libelle: 'Statut', valeur: d.statut_libelle }] : []
})
const encadrants = computed(() => {
  const d = doctorant.value
  if (!d) return []
  return [['Directeur de thèse', d.directeur_these], ['Co-directeur', d.co_directeur], ['Co-encadrant', d.co_encadrant]].filter(([, nom]) => nom) as [string, string][]
})

/* Parcours vers la soutenance : à partir de la D3, ou dès qu'une étape est enregistrée. */
const parcoursVisible = computed(() => {
  const t = doctorant.value?.these
  if (!t) return false
  const enD3 = doctorant.value?.inscriptions?.some(i => i.niveau === 'D3' && i.statut !== 'annulee') ?? false
  return enD3 || !!(t.livre_depose_le || t.lecture_le || t.corrections_validees_le || t.livre_final_depose_le || t.soutenance || t.commission?.length)
})

const identite = computed(() => {
  const d = doctorant.value
  if (!d) return []
  return [
    ['Genre', d.genre === 'F' ? 'Féminin' : d.genre === 'M' ? 'Masculin' : ''],
    ['Naissance', [formaterDate(d.date_naissance), d.lieu_naissance].filter(Boolean).join(' à ')],
    ['Nationalité', d.nationalite],
    ['Mère', d.nom_mere],
    ["Pièce d'identité", [d.numero_piece, [d.piece_delivree_le && `délivrée le ${formaterDate(d.piece_delivree_le)}`, d.piece_delivree_a && `à ${d.piece_delivree_a}`].filter(Boolean).join(' ')].filter(Boolean).join(', ')],
    ['Baccalauréat', [d.bac_serie && `Série ${d.bac_serie}`, d.bac_annee && String(d.bac_annee)].filter(Boolean).join(', ')],
    ['Bourse', d.est_boursier ? ['Boursier', d.taux_bourse !== null && d.taux_bourse !== undefined && `${d.taux_bourse} %`, d.bourse_demandee_le && `demandée le ${formaterDate(d.bourse_demandee_le)}`, d.bourse_reference && `réf. ${d.bourse_reference}`].filter(Boolean).join(', ') : ''],
    ['Adresse', d.adresse],
  ].filter(([, valeur]) => valeur) as [string, string][]
})

const detailInscription = (i: Inscription) => [
  [i.type_libelle, i.code_redoublement_libelle].filter(Boolean).join(', '),
  i.frais ? `Droits : ${formaterMontant(i.frais)}` : '',
  i.duree_derogation_mois ? `Dérogation de ${i.duree_derogation_mois} mois` : '',
].filter(Boolean)
</script>

<template>
  <div>
    <AppTitre icone="dossier" titre="Mon dossier" texte="Votre parcours à l'École doctorale." />

    <div v-if="status === 'pending' && !doctorant" class="grid gap-5" aria-busy="true"><Skeleton class="h-52 rounded-xl" /><Skeleton class="h-11 rounded-full" /><Skeleton class="h-60 rounded-xl" /></div>
    <AppVide v-else-if="error" icone="dossier" titre="Dossier inaccessible" :texte="messageErreur(error, 'Ce dossier est introuvable.')" />

    <div v-else-if="doctorant" class="grid gap-6 @4xl/page:grid-cols-[minmax(0,24rem)_minmax(0,1fr)] @4xl/page:items-start @4xl/page:gap-7 @6xl/page:grid-cols-[minmax(0,27rem)_minmax(0,1fr)] @6xl/page:gap-8">
      <div class="grid gap-4 @4xl/page:sticky @4xl/page:top-24">
        <AppCartePass :nom="doctorant.nom_complet" :matricule="doctorant.matricule" :photo-url="doctorant.photo_url ?? utilisateur?.photo_url" :niveau="doctorant.inscription_courante?.niveau_aff" :reperes="reperes" />
        <div v-if="doctorant.inscription_courante?.derogation_en_attente" class="carte-app bord-gauche etat-attention flex gap-3 p-4 text-sm text-slate-700">
          <AppPastille :icone="TriangleAlert" teinte="attention" />
          <p><span class="font-semibold">Dérogation en attente de décision</span> pour {{ doctorant.inscription_courante.annee?.libelle }}. Aucune attestation ne pourra être délivrée avant la décision.</p>
        </div>
      </div>

      <div class="grid gap-6">
        <AppSegments v-model="volet" :options="VOLETS" libelle="Volets du dossier" />

        <template v-if="volet === 'these'">
          <div class="grid gap-6 @6xl/page:grid-cols-2 @6xl/page:items-start">
            <AppGroupe titre="Sujet de thèse">
              <div class="flex gap-3 p-4">
                <AppPastille :icone="BookOpenText" />
                <p class="min-w-0 pt-0.5 text-[1.02rem] font-semibold leading-relaxed text-slate-800">{{ doctorant.sujet_these || 'Sujet non renseigné' }}</p>
              </div>
            </AppGroupe>
            <AppGroupe titre="Encadrement">
              <AppLigne :icone="Network" :titre="doctorant.equipe?.sigle ?? `Équipe d'accueil`" :detail="doctorant.equipe?.nom ?? 'Non renseignée'" />
              <AppLigne v-for="([role, nom], i) in encadrants" :key="role" :icone="i ? UsersRound : GraduationCap" :titre="nom" :detail="role" />
              <AppLigne v-if="!encadrants.length" :icone="GraduationCap" titre="Directeur de thèse" detail="Non renseigné" />
            </AppGroupe>
          </div>
          <CarteThese v-if="parcoursVisible" :doctorant="doctorant" @change="refresh()" />
          <EvaluationsDoctorant :doctorant="doctorant" />
        </template>

        <template v-else-if="volet === 'inscriptions'">
          <AppVide v-if="!doctorant.inscriptions?.length" icone="dossier" titre="Aucune inscription" texte="Vos inscriptions annuelles s'afficheront ici." />
          <AppGroupe v-else titre="Années universitaires">
            <template v-for="i in doctorant.inscriptions" :key="i.id">
              <AppLigne :icone="i.statut === 'validee' ? BadgeCheck : CalendarCheck" :teinte="i.statut === 'validee' ? 'positif' : i.statut === 'annulee' ? 'neutre' : 'attention'" :class="i.statut === 'annulee' ? 'opacity-60' : ''">
                <span class="flex flex-wrap items-center gap-2"><span class="text-base font-semibold text-slate-800">{{ i.annee?.libelle }}</span><BadgeNiveau :inscription="i" /></span>
                <span v-for="ligne in detailInscription(i)" :key="ligne" class="mt-0.5 block text-[0.8rem] text-slate-500">{{ ligne }}</span>
                <span v-if="i.decision_derogation" class="mt-0.5 block text-[0.8rem] text-slate-500">{{ i.decision_derogation }}</span>
                <template #apres><BadgeStatut :statut="i.statut" :libelle="i.statut_libelle" class="flex-none" /></template>
              </AppLigne>
              <AppLigne v-if="i.demande_derogation" :href="`/telechargements/pieces/${i.demande_derogation.id}?afficher=1`" :icone="Paperclip" titre="Demande de dérogation" :detail="i.annee?.libelle" />
            </template>
          </AppGroupe>
        </template>

        <PiecesJointes v-else-if="volet === 'pieces'" :doctorant-id="doctorant.id" peut-ajouter />

        <div v-else class="grid gap-6 @6xl/page:grid-cols-2 @6xl/page:items-start">
          <AppGroupe titre="Contact">
            <AppLigne v-if="doctorant.email" :icone="Mail"><span class="block text-xs text-slate-500">E-mail</span><span class="block break-all text-[0.95rem] font-semibold text-slate-800">{{ doctorant.email }}</span></AppLigne>
            <AppLigne :icone="Phone" fiche titre="Téléphone" :detail="doctorant.telephone || 'Non renseigné'" />
          </AppGroupe>
          <AppGroupe titre="Identité" note="Une information est inexacte ? Signalez-la à la scolarité de l'École.">
            <AppLigne :icone="UserRound" fiche titre="Nom" :detail="doctorant.nom_complet" />
            <AppLigne :icone="IdCard" fiche titre="Matricule" :detail="doctorant.matricule" />
            <AppLigne v-for="[libelle, valeur] in identite" :key="libelle" fiche :titre="libelle" :detail="valeur" />
          </AppGroupe>
        </div>
      </div>
    </div>
  </div>
</template>
