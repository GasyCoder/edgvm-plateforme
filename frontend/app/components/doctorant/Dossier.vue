<script setup lang="ts">
import { BookOpenText, Cake, CalendarCheck, Flag, GraduationCap, HandCoins, Hash, IdCard, Mail, MapPin, Network, Paperclip, Phone, TriangleAlert, UserRound, UsersRound, VenusAndMars } from '@lucide/vue'
import type { Component } from 'vue'
import { Skeleton } from '@/components/ui/skeleton'
import type { Doctorant, Inscription, Ressource } from '~/types'

/**
 * « Mon dossier » : le résumé sur toute la largeur (photo, nom, contact, niveau, année, statut),
 * puis quatre volets (thèse, inscriptions, pièces jointes, identité), eux aussi sur toute la largeur : un sujet de thèse est souvent long.
 * Les paiements, les actes et les documents ont leur propre page. L'API ne renvoie que ce que le doctorant peut voir.
 */
const props = defineProps<{ id: string }>()

const api = useApi()
const { utilisateur } = useAuth()
const { data: doctorant, status, error, refresh } = useDonnees(
  () => `doctorant-${props.id}`,
  () => api<Ressource<Doctorant>>(`/api/doctorants/${props.id}`).then(r => r.data),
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
  return d ? [['Niveau', d.inscription_courante?.niveau_aff ?? 'Non inscrit'], ['Année', d.inscription_courante?.annee?.libelle ?? 'Aucune']] as [string, string][] : []
})
/* Sous le sujet : l'équipe, puis les encadrants, côte à côte */
const encadrement = computed<Array<{ role: string, nom: string, detail?: string | null, icone: Component }>>(() => [
  { role: "Équipe d'accueil", nom: doctorant.value?.equipe?.sigle ?? 'Non renseignée', detail: doctorant.value?.equipe?.nom, icone: Network },
  ...(encadrants.value.length ? encadrants.value : [['Directeur de thèse', 'Non renseigné']] as [string, string][]).map(([role, nom], i) => ({ role, nom, icone: i ? UserRound : GraduationCap })),
])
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

type Info = [icone: Component, libelle: string, valeur: string]
const remplies = (infos: Array<[Component, string, string | null | undefined | false]>) => infos.filter(([, , valeur]) => valeur) as Info[]
const naissance = computed(() => [formaterDate(doctorant.value?.date_naissance), doctorant.value?.lieu_naissance].filter(Boolean).join(' à '))

const contact = computed(() => {
  const d = doctorant.value
  return d ? [[Mail, 'E-mail', d.email || 'Non renseigné'], [Phone, 'Téléphone', d.telephone || 'Non renseigné'], [MapPin, 'Adresse', d.adresse || 'Non renseignée']] as Info[] : []
})
const etatCivil = computed(() => {
  const d = doctorant.value
  if (!d) return []
  return remplies([
    [UserRound, 'Nom', d.nom_complet],
    [VenusAndMars, 'Genre', d.genre === 'F' ? 'Féminin' : d.genre === 'M' ? 'Masculin' : ''],
    [Cake, 'Naissance', naissance.value],
    [Flag, 'Nationalité', d.nationalite],
    [UsersRound, 'Mère', d.nom_mere],
    [IdCard, "Pièce d'identité", [d.numero_piece, [d.piece_delivree_le && `délivrée le ${formaterDate(d.piece_delivree_le)}`, d.piece_delivree_a && `à ${d.piece_delivree_a}`].filter(Boolean).join(' ')].filter(Boolean).join(', ')],
  ])
})
const etudes = computed(() => {
  const d = doctorant.value
  if (!d) return []
  return remplies([
    [Hash, 'Matricule', d.matricule],
    [GraduationCap, 'Baccalauréat', [d.bac_serie && `Série ${d.bac_serie}`, d.bac_annee && String(d.bac_annee)].filter(Boolean).join(', ')],
    [HandCoins, 'Bourse', d.est_boursier ? ['Boursier', d.taux_bourse !== null && d.taux_bourse !== undefined && `${d.taux_bourse} %`, d.bourse_demandee_le && `demandée le ${formaterDate(d.bourse_demandee_le)}`, d.bourse_reference && `réf. ${d.bourse_reference}`].filter(Boolean).join(', ') : ''],
  ])
})

const identite = computed(() => [
  { titre: 'État civil', icone: IdCard, infos: etatCivil.value },
  { titre: 'Contact', icone: Mail, infos: contact.value },
  { titre: 'Études et bourse', icone: GraduationCap, infos: etudes.value },
])

const detailInscription = (i: Inscription) => [
  i.code_redoublement_libelle,
  i.duree_derogation_mois ? `Dérogation de ${i.duree_derogation_mois} mois` : '',
  i.decision_derogation,
].filter(Boolean).join(', ')
</script>

<template>
  <div>
    <AppTitre icone="dossier" titre="Mon dossier" texte="Votre parcours à l'École doctorale." />

    <div v-if="status === 'pending' && !doctorant" class="grid gap-6" aria-busy="true"><Skeleton class="h-28 rounded-xl" /><Skeleton class="h-11 rounded-md" /><Skeleton class="h-56 rounded-xl" /><Skeleton class="h-32 rounded-xl" /></div>
    <AppVide v-else-if="error" icone="dossier" titre="Dossier inaccessible" :texte="messageErreur(error, 'Ce dossier est introuvable.')" />

    <div v-else-if="doctorant" class="dossier grid gap-6">
      <section class="carte-app @3xl/page:flex" aria-label="Résumé">
        <div class="flex min-w-0 flex-1 items-center gap-4 p-4 @3xl/page:px-6 @3xl/page:py-5">
          <AvatarCompte :nom="doctorant.nom_complet" :photo-url="doctorant.photo_url ?? utilisateur?.photo_url" class="size-16 text-lg @3xl/page:size-20" />
          <div class="min-w-0 flex-1">
            <p class="text-lg font-semibold leading-snug text-slate-900 @3xl/page:text-xl">{{ doctorant.nom_complet }}</p>
            <p class="mt-0.5 text-[0.9rem] tabular-nums text-slate-600">N° {{ doctorant.matricule }}</p>
            <p class="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-[0.9rem] text-slate-700 @max-3xl/page:hidden">
              <span v-if="doctorant.email" class="inline-flex min-w-0 items-center gap-2 break-all"><Mail class="size-4 flex-none text-slate-500" aria-label="E-mail" />{{ doctorant.email }}</span>
              <span v-if="doctorant.telephone" class="inline-flex items-center gap-2 tabular-nums"><Phone class="size-4 flex-none text-slate-500" aria-label="Téléphone" />{{ doctorant.telephone }}</span>
            </p>
          </div>
        </div>
        <dl class="grid flex-none grid-cols-3 divide-x divide-gray-200 border-gray-200 @max-3xl/page:border-t @3xl/page:grid-cols-[repeat(3,minmax(8.5rem,auto))] @3xl/page:border-s">
          <div v-for="[libelle, valeur] in reperes" :key="libelle" class="min-w-0 px-4 py-3 @3xl/page:content-center @3xl/page:px-6">
            <dt class="text-[0.85rem] text-slate-600">{{ libelle }}</dt>
            <dd class="mt-1 font-semibold tabular-nums text-slate-900 @3xl/page:text-lg">{{ valeur }}</dd>
          </div>
          <div class="min-w-0 px-4 py-3 @3xl/page:content-center @3xl/page:px-6">
            <dt class="text-[0.85rem] text-slate-600">Statut</dt>
            <dd class="mt-1"><BadgeStatut :statut="doctorant.statut" :libelle="doctorant.statut_libelle" class="rounded-full! px-2.5! py-1! text-[0.85rem]! font-semibold! leading-tight" /></dd>
          </div>
        </dl>
      </section>

      <div v-if="doctorant.inscription_courante?.derogation_en_attente" class="carte-app bord-gauche etat-attention flex gap-3 p-4 text-sm text-slate-700">
        <AppPastille :icone="TriangleAlert" teinte="attention" />
        <p><span class="font-semibold">Dérogation en attente de décision</span> pour {{ doctorant.inscription_courante.annee?.libelle }}. Aucune attestation ne pourra être délivrée avant la décision.</p>
      </div>

      <AppSegments v-model="volet" :options="VOLETS" libelle="Volets du dossier" />

      <template v-if="volet === 'these'">
        <section aria-labelledby="titre-sujet">
          <h2 id="titre-sujet" class="titre-section"><BookOpenText aria-hidden="true" />Sujet de thèse</h2>
          <div class="carte-app overflow-hidden">
            <p class="text-pretty px-4 py-5 text-lg font-semibold leading-relaxed @3xl/page:px-6 @3xl/page:py-6 @3xl/page:text-xl @3xl/page:leading-relaxed" :class="doctorant.sujet_these ? 'text-slate-900' : 'text-slate-500'">{{ doctorant.sujet_these || 'Sujet non renseigné' }}</p>
            <dl class="grid divide-gray-200 border-t border-gray-200 @max-3xl/page:divide-y @3xl/page:auto-cols-fr @3xl/page:grid-flow-col @3xl/page:divide-x">
              <div v-for="e in encadrement" :key="e.role" class="flex min-w-0 gap-3 px-4 py-3.5 @3xl/page:px-6 @3xl/page:py-4">
                <component :is="e.icone" class="mt-0.5 size-5 flex-none text-slate-500" :stroke-width="1.8" aria-hidden="true" />
                <div class="min-w-0">
                  <dt class="text-[0.85rem] text-slate-600">{{ e.role }}</dt>
                  <dd class="mt-0.5 text-[0.95rem] font-semibold leading-snug text-slate-900">{{ e.nom }}<span v-if="e.detail" class="mt-0.5 block text-[0.85rem] font-normal text-slate-600">{{ e.detail }}</span></dd>
                </div>
              </div>
            </dl>
          </div>
        </section>
        <div class="grid gap-6" :class="parcoursVisible ? '@5xl/page:grid-cols-2 @5xl/page:items-start' : ''">
          <CarteThese v-if="parcoursVisible" :doctorant="doctorant" @change="refresh()" />
          <EvaluationsDoctorant :doctorant="doctorant" />
        </div>
      </template>

      <template v-else-if="volet === 'inscriptions'">
        <AppVide v-if="!doctorant.inscriptions?.length" icone="dossier" titre="Aucune inscription" texte="Vos inscriptions annuelles s'afficheront ici." />
        <section v-else aria-labelledby="titre-inscriptions">
          <h2 id="titre-inscriptions" class="titre-section"><CalendarCheck aria-hidden="true" />Mes inscriptions</h2>
          <div class="carte-app tableau-app [--colonnes:minmax(0,1fr)_9rem_12rem_10rem_9rem]">
            <div class="tableau-entete" aria-hidden="true"><span>Année universitaire</span><span>Niveau</span><span>Type</span><span class="text-end">Droits</span><span>État</span></div>
            <ul>
              <li v-for="i in doctorant.inscriptions" :key="i.id" class="tableau-ligne avec-etat" :class="i.statut === 'annulee' ? 'opacity-60' : ''">
                <div class="tableau-cellule">
                  <p class="text-[0.95rem] font-semibold tabular-nums text-slate-900">{{ i.annee?.libelle }}</p>
                  <p v-if="detailInscription(i)" class="mt-0.5 text-[0.85rem] leading-snug text-slate-600">{{ detailInscription(i) }}</p>
                  <a v-if="i.demande_derogation" :href="`/telechargements/pieces/${i.demande_derogation.id}?afficher=1`" target="_blank" rel="noopener" class="mt-1 inline-flex items-center gap-1.5 text-[0.85rem] font-medium text-brand-700 underline-offset-2 hover:underline"><Paperclip class="size-4" aria-hidden="true" />Demande de dérogation</a>
                </div>
                <dl class="tableau-montants">
                  <div class="tableau-cellule"><dt>Niveau</dt><dd class="text-start!"><BadgeNiveau :inscription="i" /></dd></div>
                  <div class="tableau-cellule"><dt>Type</dt><dd class="text-start! text-slate-700">{{ i.type_libelle }}</dd></div>
                  <div class="tableau-cellule"><dt>Droits</dt><dd class="text-slate-700">{{ i.frais ? formaterMontant(i.frais) : 'Non renseigné' }}</dd></div>
                </dl>
                <div class="tableau-cellule tableau-etat"><BadgeStatut :statut="i.statut" :libelle="i.statut_libelle" class="rounded-full! px-2.5! py-1! text-[0.8rem]! font-semibold! leading-none" /></div>
              </li>
            </ul>
          </div>
        </section>
      </template>

      <PiecesJointes v-else-if="volet === 'pieces'" :doctorant-id="doctorant.id" peut-ajouter />

      <template v-else>
        <div class="grid gap-6 @3xl/page:grid-cols-2 @3xl/page:items-start @6xl/page:grid-cols-3">
          <section v-for="groupe in identite" :key="groupe.titre">
            <h2 class="titre-section"><component :is="groupe.icone" aria-hidden="true" />{{ groupe.titre }}</h2>
            <div class="carte-app groupe-app overflow-hidden">
              <AppLigne v-for="[icone, libelle, valeur] in groupe.infos" :key="libelle" :icone="icone" fiche :titre="libelle" :detail="valeur" />
            </div>
          </section>
        </div>
        <p class="text-sm text-slate-600">Une information est inexacte ? Signalez-la à la scolarité de l'École.</p>
      </template>
    </div>
  </div>
</template>

<style scoped>
/* Parcours, évaluations et pièces sont partagés avec l'administration : ici, leur titre passe au dessus de la carte, comme les autres parties */
.dossier :deep([data-slot='card']) {
  gap: 0.625rem;
  border: 0;
  background: none;
  padding: 0;
}

.dossier :deep([data-slot='card-header']) {
  align-items: flex-end;
  padding: 0;
}

.dossier :deep([data-slot='card-title']) {
  font-size: 1rem;
  line-height: 1.5rem;
  color: var(--color-slate-800);
}

.dossier :deep([data-slot='card-content']) {
  border: 1px solid var(--color-gray-200);
  border-radius: 0.75rem;
  background: var(--color-white);
  padding: 1rem 1.25rem;
}
</style>
