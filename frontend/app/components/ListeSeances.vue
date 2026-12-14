<script setup lang="ts">
import { Ban, CalendarCheck, CalendarClock, CalendarX, Clock, FileDown, FileText, MapPin, Pencil, Plus, Presentation, Send, Trash2, Wallet } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { Pagine, Seance, TypeSeance } from '~/types'

/**
 * Séances vues par l'administration et les membres d'équipe (le doctorant a sa propre page : DoctorantSeances) :
 * onglets avec compteurs (à venir, sans passage et à convoquer pour l'administration, passées), types en un clic,
 * tableau groupé par mois ; l'administration modifie, supprime ou annule une séance sans ouvrir sa fiche.
 */
const route = useRoute()
const router = useRouter()
const api = useApi()
const { estSuperAdmin } = useAuth()

const TYPES: Array<[TypeSeance, string]> = [['etat_avancement', "État d'avancement"], ['presentation_projet', 'Présentation de projet'], ['soutenance', 'Soutenance de thèse'], ['seminaire', 'Séminaire doctoral'], ['autre', 'Autres']]
type Onglet = 'a_venir' | 'sans_passage' | 'a_convoquer' | 'passees'
const ONGLETS = computed(() => [
  { valeur: 'a_venir' as Onglet, libelle: 'À venir', icone: CalendarClock },
  ...(estSuperAdmin.value
    ? [{ valeur: 'sans_passage' as Onglet, libelle: 'Sans passage', icone: CalendarX }, { valeur: 'a_convoquer' as Onglet, libelle: 'À convoquer', icone: Send }]
    : []),
  { valeur: 'passees' as Onglet, libelle: 'Passées', icone: CalendarCheck },
])
function filtrer(valeurs: Record<string, string | number | undefined>) {
  const query: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  router.replace({ query: Object.fromEntries(Object.entries(query).filter(([, v]) => v !== undefined)) as Record<string, string> })
}
const periode = computed<'a_venir' | 'passees'>(() => route.query.periode === 'passees' ? 'passees' : 'a_venir')
const etatFiltre = computed(() => periode.value === 'a_venir' && estSuperAdmin.value && ['sans_passage', 'a_convoquer'].includes(route.query.etat as string) ? route.query.etat as 'sans_passage' | 'a_convoquer' : undefined)
const onglet = computed<Onglet>({
  get: () => periode.value === 'passees' ? 'passees' : etatFiltre.value ?? 'a_venir',
  set: v => filtrer({ periode: v === 'passees' ? v : undefined, etat: v === 'sans_passage' || v === 'a_convoquer' ? v : undefined }),
})
const type = computed(() => TYPES.find(([v]) => v === route.query.type)?.[0])
const { data, status, error, refresh } = useDonnees('seances', () => api<Pagine<Seance> & { compteurs?: Partial<Record<Onglet, number>> }>('/api/seances', {
  query: { periode: periode.value, type: type.value, etat: etatFiltre.value, page: Number(route.query.page) > 1 ? Number(route.query.page) : undefined },
}), { watch: [() => [route.query.periode, route.query.type, route.query.etat, route.query.page]] })
const compteurs = computed(() => data.value?.compteurs)

/* Groupes par mois, dans l'ordre de la liste */
const nomMois = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' })
const mois = computed(() => {
  const groupes: Array<{ titre: string, seances: Seance[] }> = []
  for (const seance of data.value?.data ?? []) {
    const texte = nomMois.format(new Date(`${seance.date}T00:00:00`))
    const titre = texte.charAt(0).toUpperCase() + texte.slice(1)
    const dernier = groupes.at(-1)
    if (dernier?.titre === titre) dernier.seances.push(seance)
    else groupes.push({ titre, seances: [seance] })
  }
  return groupes
})
const etat = (s: Seance) => ({ brouillon: 'bg-gray-100 text-slate-700', publiee: 'bg-leaf-50 text-leaf-600', annulee: 'bg-red-50 text-destructive' })[s.statut]
const modifiable = (s: Seance) => s.peut.modifier && s.statut !== 'annulee'
/* Séance à venir encore vide : à programmer ; passages placés sans convocation : à convoquer */
const vide = (s: Seance) => periode.value === 'a_venir' && s.statut !== 'annulee' && !s.passages_count
const aConvoquer = (s: Seance) => periode.value === 'a_venir' && s.statut === 'brouillon' && !!s.passages_count
const bord = (s: Seance) => s.statut === 'annulee' ? 'bord-gauche etat-alerte' : vide(s) || aConvoquer(s) ? 'bord-gauche etat-attention' : ''
const proche = (s: Seance) => periode.value === 'a_venir' && s.statut !== 'annulee' && ['Aujourd\'hui', 'Demain'].includes(formaterDelai(s.date))
const programme = (s: Seance) => s.peut.telecharger_programme && !!s.passages_count && s.statut !== 'annulee'
const VIDES: Record<Onglet, { titre: string, texte?: string }> = {
  a_venir: { titre: 'Aucune séance prévue' },
  sans_passage: { titre: 'Toutes les séances à venir ont des passages' },
  a_convoquer: { titre: 'Aucune convocation en attente', texte: 'Les séances dont les passages sont placés apparaissent ici jusqu\'à l\'envoi des convocations.' },
  passees: { titre: 'Aucune séance passée' },
}
const passages = (s: Seance) => s.passages_count ? `${s.passages_count} passage${s.passages_count > 1 ? 's' : ''}` : 'Aucun passage'

/* Créer, modifier, supprimer ou annuler */
const dialogue = ref(false)
const dialogueAvis = ref(false)
const choisie = ref<Seance | null>(null)
const fin = ref(false)
function editer(seance: Seance | null) {
  choisie.value = seance
  dialogue.value = true
}
function terminer(seance: Seance) {
  choisie.value = seance
  fin.value = true
}
async function enregistree(seance: Seance) {
  if (choisie.value) await refresh()
  else await navigateTo(`/seances/${seance.id}`)
}
/* Toute la ligne ouvre la fiche, sauf ses boutons et son lien */
function ouvrirLigne(evenement: MouseEvent, seance: Seance) {
  if ((evenement.target as HTMLElement).closest('a, button') || window.getSelection()?.toString()) return
  navigateTo(`/seances/${seance.id}`)
}

const th = 'border-b border-gray-200 px-4 py-2.5 text-start text-[0.8rem] font-semibold text-slate-500'
const td = 'border-b border-gray-200 px-4 py-3.5 text-sm group-last/mois:group-last/ligne:border-b-0'
</script>

<template>
  <div>
    <EnTetePage icone="seances" titre="Séances" :description="estSuperAdmin ? 'Programme, modérateurs et convocations des séances de l\'École.' : 'Séances de vos doctorants et celles où vous intervenez.'">
      <template v-if="estSuperAdmin" #actions>
        <Button variant="outline" class="bg-white max-sm:flex-1" @click="dialogueAvis = true"><FileText /> Avis de soutenance</Button>
        <Button class="max-sm:flex-1" @click="editer(null)"><Plus /> Nouvelle séance</Button>
      </template>
    </EnTetePage>

    <div class="carte-app overflow-hidden">
      <OngletsCompteurs v-model="onglet" :options="ONGLETS" :compteurs="compteurs" :attention="['sans_passage', 'a_convoquer']" libelle="Séances" />

      <!-- Types, en un clic -->
      <div class="flex items-center gap-3 border-b border-gray-200 px-4 py-3">
        <div class="flex min-w-0 flex-1 gap-1.5 overflow-x-auto [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="group" aria-label="Type de séance">
          <button
            v-for="[valeur, libelle] in [['tous', 'Tous les types'], ...TYPES]"
            :key="valeur"
            type="button"
            class="flex-none rounded-full border px-3 py-1 text-[0.8rem] font-medium outline-none transition-colors focus-visible:ring-2 focus-visible:ring-brand-500"
            :class="(type ?? 'tous') === valeur ? 'border-brand-600 bg-brand-50 text-brand-800' : 'border-gray-200 text-slate-600 hover:border-gray-300 hover:bg-gray-50'"
            :aria-pressed="(type ?? 'tous') === valeur"
            @click="filtrer({ type: valeur === 'tous' ? undefined : valeur })"
          >
            {{ libelle }}
          </button>
        </div>
        <p v-if="data" class="flex-none text-sm text-slate-500 max-sm:hidden">{{ data.meta.total }} séance{{ data.meta.total > 1 ? 's' : '' }}</p>
      </div>

      <div :class="status === 'pending' && data ? 'opacity-60' : ''">
        <div v-if="status === 'pending' && !data" aria-busy="true">
          <div v-for="n in 4" :key="n" class="flex items-center gap-4 border-b border-gray-200 px-4 py-3.5 last:border-b-0">
            <Skeleton class="size-12 flex-none" />
            <div class="grid flex-1 gap-1.5"><Skeleton class="h-4 w-52 max-w-full" /><Skeleton class="h-3 w-32" /></div>
            <Skeleton class="hidden h-4 w-36 md:block" /><Skeleton class="hidden h-4 w-24 md:block" />
          </div>
        </div>
        <p v-else-if="error && !data" class="p-6 text-sm text-destructive">{{ messageErreur(error) }}</p>

        <table v-else-if="mois.length" class="w-full border-separate border-spacing-0">
          <thead>
            <tr>
              <th :class="th">Séance</th>
              <th :class="th" class="hidden border-s lg:table-cell">Date et heure</th>
              <th :class="th" class="hidden border-s 2xl:table-cell">Lieu</th>
              <th :class="th" class="hidden border-s md:table-cell">Passages</th>
              <th :class="th" class="hidden border-s sm:table-cell">État</th>
              <th :class="th" class="sm:border-s"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody v-for="groupe in mois" :key="groupe.titre" class="group/mois">
            <tr><th colspan="6" scope="colgroup" class="bandeau-app text-start">{{ groupe.titre }}</th></tr>
            <tr v-for="s in groupe.seances" :key="s.id" class="group/ligne cursor-pointer transition-colors hover:bg-gray-50" @click="ouvrirLigne($event, s)">
              <td :class="[td, bord(s)]">
                <div class="flex items-start gap-3.5 md:items-center">
                  <AppIcone nom="seances" :date="s.date" class="size-12" :class="s.statut === 'annulee' ? 'opacity-50' : ''" />
                  <div class="min-w-0">
                    <NuxtLink :to="`/seances/${s.id}`" class="rounded text-[0.95rem] font-semibold leading-snug outline-none hover:underline focus-visible:ring-2 focus-visible:ring-brand-500" :class="s.statut === 'annulee' ? 'text-slate-500 line-through' : 'text-slate-800 group-hover/ligne:text-brand-700'">{{ s.titre }}</NuxtLink>
                    <p v-if="s.type_libelle !== s.titre" class="mt-0.5 text-[0.8rem] text-slate-500">{{ s.type_libelle }}</p>
                    <p v-if="s.exige_paiement_solde" class="mt-0.5 flex items-center gap-1.5 text-[0.8rem] text-slate-500"><Wallet class="size-3.5 flex-none" aria-hidden="true" />Paiement soldé exigé</p>
                    <div class="mt-1 grid gap-0.5 text-[0.8rem] text-slate-600 2xl:hidden">
                      <p class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 lg:hidden">
                        <Clock class="size-3.5 flex-none" aria-hidden="true" />{{ formaterJour(s.date) }}, {{ s.heure_debut }}
                        <span v-if="proche(s)" class="rounded-full bg-brand-50 px-2 text-[0.75rem] font-semibold text-brand-800">{{ formaterDelai(s.date) }}</span>
                      </p>
                      <p v-if="s.lieu" class="flex items-start gap-1.5"><MapPin class="mt-0.5 size-3.5 flex-none" aria-hidden="true" />{{ s.lieu }}</p>
                      <p class="md:hidden" :class="vide(s) || aConvoquer(s) ? 'font-medium text-sun-700' : ''">{{ passages(s) }}<template v-if="aConvoquer(s)">, convocations à envoyer</template></p>
                    </div>
                    <span class="mt-1.5 inline-flex rounded-full px-2.5 py-1 text-[0.8rem] font-semibold leading-tight sm:hidden" :class="etat(s)">{{ s.statut_libelle }}</span>
                  </div>
                </div>
              </td>
              <td :class="td" class="hidden whitespace-nowrap border-s lg:table-cell">
                <span class="flex items-center gap-2 font-medium text-slate-700">
                  {{ formaterJour(s.date) }}
                  <span v-if="proche(s)" class="rounded-full bg-brand-50 px-2 py-0.5 text-[0.75rem] font-semibold text-brand-800">{{ formaterDelai(s.date) }}</span>
                </span>
                <span class="mt-0.5 block text-[0.8rem] text-slate-500">À partir de {{ s.heure_debut }}{{ periode === 'a_venir' && s.statut !== 'annulee' && !proche(s) ? `, ${formaterDelai(s.date).toLowerCase()}` : '' }}</span>
              </td>
              <td :class="td" class="hidden border-s 2xl:table-cell"><span :class="s.lieu ? 'text-slate-700' : 'text-slate-500'">{{ s.lieu || 'À préciser' }}</span></td>
              <td :class="td" class="hidden whitespace-nowrap border-s md:table-cell">
                <span class="block" :class="vide(s) ? 'font-medium text-sun-700' : 'text-slate-700'">{{ passages(s) }}</span>
                <span v-if="vide(s)" class="mt-0.5 block text-[0.8rem] text-slate-500">Doctorants à programmer</span>
                <span v-else-if="aConvoquer(s)" class="mt-0.5 flex items-center gap-1.5 text-[0.8rem] font-medium text-sun-700"><Send class="size-3.5" aria-hidden="true" />Convocations à envoyer</span>
              </td>
              <td :class="td" class="hidden border-s sm:table-cell"><span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-[0.8rem] font-semibold leading-tight" :class="etat(s)">{{ s.statut_libelle }}</span></td>
              <td :class="td" class="w-px whitespace-nowrap px-2! align-top sm:border-s md:align-middle">
                <div class="flex gap-1 max-sm:flex-col">
                  <a v-if="programme(s)" :href="`/telechargements/seances/${s.id}/programme.pdf`" target="_blank" rel="noopener" class="bouton-rond" :aria-label="`Programme de ${s.titre}`" title="Programme (PDF)"><FileDown class="size-[1.15rem]" aria-hidden="true" /></a>
                  <template v-if="estSuperAdmin && modifiable(s)">
                    <button type="button" class="bouton-rond" :aria-label="`Modifier ${s.titre}`" title="Modifier" @click="editer(s)"><Pencil class="size-[1.15rem]" aria-hidden="true" /></button>
                    <button type="button" class="bouton-rond hover:bg-red-50! hover:text-destructive!" :aria-label="`${s.convocations_envoyees_le ? 'Annuler' : 'Supprimer'} ${s.titre}`" :title="s.convocations_envoyees_le ? 'Annuler la séance (convocations envoyées)' : 'Supprimer'" @click="terminer(s)">
                      <component :is="s.convocations_envoyees_le ? Ban : Trash2" class="size-[1.15rem]" aria-hidden="true" />
                    </button>
                  </template>
                </div>
              </td>
            </tr>
          </tbody>
        </table>

        <EtatVide
          v-else-if="data"
          :icone="Presentation"
          :titre="type ? 'Aucune séance de ce type' : VIDES[onglet].titre"
          :texte="type ? undefined : estSuperAdmin && onglet === 'a_venir' ? 'Créez un état d\'avancement, une présentation de projet ou une soutenance.' : VIDES[onglet].texte"
          class="rounded-none border-none"
        >
          <Button v-if="type" variant="outline" size="sm" @click="filtrer({ type: undefined })">Voir tous les types</Button>
          <Button v-else-if="estSuperAdmin && onglet === 'a_venir'" size="sm" @click="editer(null)"><Plus /> Nouvelle séance</Button>
        </EtatVide>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p > 1 ? p : undefined })" />

    <template v-if="estSuperAdmin">
      <DialogueAvisSoutenance v-model:open="dialogueAvis" />
      <DialogueSeance v-model:open="dialogue" :seance="choisie" @enregistre="enregistree" />
      <DialogueFinSeance v-if="choisie" v-model:open="fin" :seance="choisie" @supprimee="refresh()" @annulee="refresh()" />
    </template>
  </div>
</template>
