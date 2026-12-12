<script setup lang="ts">
import { BadgeCheck, Ban, Download, Files, FileStack, Loader2, Printer, Search, Settings2, Stamp, X } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'
import { Textarea } from '@/components/ui/textarea'
import type { Acte, ModeleActe, Pagine, Ressource } from '~/types'

/**
 * Registre des actes pour l'administration et les membres d'équipe (le doctorant a sa propre page : DoctorantActes) :
 * onglets par état, puis un seul tableau groupé par mois de délivrance.
 */
const route = useRoute()
const router = useRouter()
const api = useApi()
const { estSuperAdmin } = useAuth()
const { annees } = useReferentiels()
const { data: modeles } = useAsyncData('modeles-disponibles', () => estSuperAdmin.value ? api<Ressource<ModeleActe[]>>('/api/modeles-actes/disponibles').then(r => r.data) : Promise.resolve([] as ModeleActe[]), { lazy: true, default: () => [] as ModeleActe[] })

const filtres = computed(() => ({
  recherche: (route.query.recherche as string) || '',
  modele: (route.query.modele as string) || 'tous',
  annee: (route.query.annee as string) || 'toutes',
  statut: (route.query.statut as string) || 'tous',
  page: Number(route.query.page) || 1,
}))
const { data, status, refresh } = useAsyncData('actes', () => api<Pagine<Acte>>('/api/actes', {
  query: {
    recherche: filtres.value.recherche || undefined,
    modele: filtres.value.modele !== 'tous' ? filtres.value.modele : undefined,
    annee: filtres.value.annee !== 'toutes' ? filtres.value.annee : undefined,
    statut: filtres.value.statut !== 'tous' ? filtres.value.statut : undefined,
    page: filtres.value.page,
  },
}), { lazy: true, watch: [() => route.query] })

function filtrer(valeurs: Record<string, string | number | undefined>) {
  const query: Record<string, unknown> = { ...route.query, page: undefined, ...valeurs }
  router.replace({ query: Object.fromEntries(Object.entries(query).filter(([, v]) => ![undefined, '', 'tous', 'toutes'].includes(v as string))) as Record<string, string> })
}
const recherche = ref(filtres.value.recherche)
watch(recherche, useDebounceFn((terme: string) => filtrer({ recherche: terme.trim() || undefined }), 350))

/* Sélection : impression groupée */
const selection = ref<number[]>([])
watch(() => route.query, () => { selection.value = [] })
const lignes = computed(() => data.value?.data ?? [])
const etatEntete = computed<boolean | 'indeterminate'>(() => lignes.value.length && lignes.value.every(a => selection.value.includes(a.id)) ? true : selection.value.length ? 'indeterminate' : false)
const basculerTout = (coche: boolean | 'indeterminate') => { selection.value = coche === true ? lignes.value.map(a => a.id) : [] }
const basculer = (id: number, coche: boolean | 'indeterminate') => { selection.value = coche === true ? [...selection.value, id] : selection.value.filter(s => s !== id) }
const imprimerSelection = () => window.open(`/telechargements/actes.pdf?${selection.value.map(id => `ids[]=${id}`).join('&')}`, '_blank', 'noopener')

/* Annulation */
const aAnnuler = ref<Acte | null>(null)
const dialogueAnnulation = ref(false)
const motif = ref('')
const erreurMotif = ref('')
const annulation = ref(false)
function demanderAnnulation(acte: Acte) {
  aAnnuler.value = acte
  motif.value = ''
  erreurMotif.value = ''
  dialogueAnnulation.value = true
}
async function annuler() {
  if (!aAnnuler.value) return
  annulation.value = true
  try {
    await api(`/api/actes/${aAnnuler.value.id}/annuler`, { method: 'POST', body: { motif: motif.value } })
    toast.success(`Acte n° ${aAnnuler.value.numero} annulé. La vérification en ligne l'indique désormais.`)
    dialogueAnnulation.value = false
    await refresh()
  }
  catch (e) {
    erreurMotif.value = erreursDeValidation(e).motif ?? messageErreur(e)
  }
  finally {
    annulation.value = false
  }
}

const ETATS = [{ valeur: 'tous', libelle: 'Tous', icone: Files }, { valeur: 'valide', libelle: 'Valides', icone: BadgeCheck }, { valeur: 'annule', libelle: 'Annulés', icone: Ban }]
const etat = computed({ get: () => filtres.value.statut, set: v => filtrer({ statut: v }) })
const filtre = computed(() => !!filtres.value.recherche || filtres.value.modele !== 'tous' || filtres.value.annee !== 'toutes')
function effacerFiltres() {
  recherche.value = ''
  filtrer({ recherche: undefined, modele: undefined, annee: undefined })
}

/* Groupes par mois de délivrance, dans l'ordre de la liste */
const nomMois = new Intl.DateTimeFormat('fr-FR', { month: 'long', year: 'numeric' })
const mois = computed(() => {
  const groupes: Array<{ titre: string, actes: Acte[] }> = []
  for (const acte of lignes.value) {
    const texte = nomMois.format(new Date(acte.delivre_le))
    const titre = texte.charAt(0).toUpperCase() + texte.slice(1)
    const dernier = groupes.at(-1)
    if (dernier?.titre === titre) dernier.actes.push(acte)
    else groupes.push({ titre, actes: [acte] })
  }
  return groupes
})
const th = 'border-b border-gray-200 px-4 py-2.5 text-start text-[0.8rem] font-semibold text-slate-500'
const td = 'border-b border-gray-200 px-4 py-3 text-sm group-last/mois:group-last/ligne:border-b-0'
</script>

<template>
  <div>
    <EnTetePage icone="actes" titre="Actes administratifs" :description="estSuperAdmin ? 'Registre des actes délivrés par l\'École.' : 'Actes délivrés aux doctorants de vos équipes.'">
      <template v-if="estSuperAdmin" #actions>
        <Button variant="outline" class="bg-white max-sm:flex-1" as-child><NuxtLink to="/actes/modeles"><Settings2 /> Modèles et signature</NuxtLink></Button>
        <Button class="max-sm:flex-1" as-child><NuxtLink to="/doctorants"><Stamp /> Délivrer des actes</NuxtLink></Button>
      </template>
    </EnTetePage>

    <AppSegments v-model="etat" :options="ETATS" libelle="État des actes" class="mb-5" />

    <div class="carte-app overflow-hidden" :class="status === 'pending' && data ? 'opacity-60' : ''">
      <div class="flex flex-col gap-3 border-b border-gray-200 p-4 lg:min-h-[4.35rem] lg:flex-row lg:items-center">
        <div v-if="selection.length" class="flex flex-1 flex-wrap items-center gap-3">
          <span class="text-sm font-semibold text-slate-700">{{ selection.length }} sélectionné{{ selection.length > 1 ? 's' : '' }}</span>
          <Button size="sm" @click="imprimerSelection"><Printer /> Ouvrir en un seul PDF</Button>
          <Button size="sm" variant="ghost" @click="selection = []"><X /> Désélectionner</Button>
        </div>
        <template v-else>
          <div class="relative flex-1 lg:max-w-sm">
            <Search class="absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" aria-hidden="true" />
            <Input v-model="recherche" type="search" placeholder="Numéro, nom ou matricule" class="pl-9" aria-label="Rechercher un acte" />
          </div>
          <div class="grid gap-2 sm:flex sm:flex-wrap lg:ms-auto" :class="estSuperAdmin ? 'grid-cols-2' : ''">
            <Select v-if="estSuperAdmin" :model-value="filtres.modele" @update:model-value="v => filtrer({ modele: String(v) })">
              <SelectTrigger class="w-full sm:w-56" aria-label="Type d'acte"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="tous">Tous les types</SelectItem>
                <SelectItem v-for="m in modeles" :key="m.id" :value="String(m.id)">{{ m.nom }}</SelectItem>
              </SelectContent>
            </Select>
            <Select :model-value="filtres.annee" @update:model-value="v => filtrer({ annee: String(v) })">
              <SelectTrigger class="w-full sm:w-44" aria-label="Année universitaire"><SelectValue /></SelectTrigger>
              <SelectContent>
                <SelectItem value="toutes">Toutes les années</SelectItem>
                <SelectItem v-for="annee in annees" :key="annee.id" :value="String(annee.id)">{{ annee.libelle }}</SelectItem>
              </SelectContent>
            </Select>
          </div>
          <p v-if="data" class="text-sm text-slate-500 max-lg:hidden">{{ data.meta.total }} acte{{ data.meta.total > 1 ? 's' : '' }}</p>
        </template>
      </div>

      <div v-if="status === 'pending' && !data" aria-busy="true">
        <div v-for="n in 6" :key="n" class="flex items-center gap-4 border-b border-gray-200 px-4 py-3 last:border-b-0">
          <Skeleton class="size-4" /><Skeleton class="h-11 w-9" />
          <div class="grid flex-1 gap-1.5"><Skeleton class="h-4 w-44" /><Skeleton class="h-3 w-28" /></div>
          <Skeleton class="hidden h-4 w-36 md:block" /><Skeleton class="hidden h-4 w-24 sm:block" />
        </div>
      </div>

      <table v-else-if="lignes.length" class="w-full border-separate border-spacing-0">
        <thead>
          <tr>
            <th :class="th" class="w-12 pe-0"><Checkbox :model-value="etatEntete" aria-label="Tout sélectionner" class="align-middle" @update:model-value="basculerTout" /></th>
            <th :class="th">Acte</th>
            <th :class="th" class="hidden border-s md:table-cell">Doctorant</th>
            <th :class="th" class="hidden border-s xl:table-cell">Année</th>
            <th :class="th" class="hidden border-s sm:table-cell">Délivré le</th>
            <th :class="th"><span class="sr-only">Actions</span></th>
          </tr>
        </thead>
        <tbody v-for="groupe in mois" :key="groupe.titre" class="group/mois">
          <tr><th colspan="6" scope="colgroup" class="bandeau-app text-start">{{ groupe.titre }}</th></tr>
          <tr v-for="acte in groupe.actes" :key="acte.id" class="group/ligne transition-colors hover:bg-gray-50">
            <td :class="[td, acte.annule_le ? 'bord-gauche etat-alerte' : '']" class="pe-0"><Checkbox :model-value="selection.includes(acte.id)" class="align-middle" :aria-label="`Sélectionner ${acte.numero}`" @update:model-value="c => basculer(acte.id, c)" /></td>
            <td :class="td" class="w-full max-w-0 md:w-auto md:max-w-none">
              <a :href="acte.url_pdf" target="_blank" rel="noopener" class="group/acte flex items-center gap-3 rounded outline-none focus-visible:ring-2 focus-visible:ring-brand-500" :aria-label="`Ouvrir ${acte.modele?.nom}, n° ${acte.numero}`">
                <AppFichier type="application/pdf" :pale="!!acte.annule_le" class="h-11 w-9" />
                <span class="min-w-0">
                  <span class="block font-medium leading-snug" :class="acte.annule_le ? 'text-slate-500 line-through' : 'text-slate-800 group-hover/acte:text-brand-700 group-hover/acte:underline'">{{ acte.modele?.nom ?? acte.titre }}</span>
                  <span class="mt-0.5 block text-[0.8rem] tabular-nums text-slate-500">N° {{ acte.numero }}</span>
                  <span class="block truncate text-[0.8rem] text-slate-600 md:hidden">{{ acte.doctorant?.nom_complet }}</span>
                  <span v-if="acte.annule_le" class="mt-0.5 block text-[0.8rem] text-destructive">Annulé{{ acte.motif_annulation ? ` : ${acte.motif_annulation}` : '' }}</span>
                </span>
              </a>
            </td>
            <td :class="td" class="hidden border-s md:table-cell">
              <NuxtLink :to="`/doctorants/${acte.doctorant?.id}`" class="font-medium text-slate-700 hover:text-brand-700 hover:underline">{{ acte.doctorant?.nom_complet }}</NuxtLink>
              <span class="mt-0.5 block text-[0.8rem] text-slate-500">{{ acte.doctorant?.matricule }}</span>
            </td>
            <td :class="td" class="hidden whitespace-nowrap border-s text-slate-600 xl:table-cell">{{ acte.annee || '' }}</td>
            <td :class="td" class="hidden whitespace-nowrap border-s text-slate-600 sm:table-cell">
              {{ formaterDate(acte.delivre_le) }}
              <span v-if="acte.delivre_par" class="mt-0.5 block text-[0.8rem] text-slate-500">par {{ acte.delivre_par }}</span>
            </td>
            <td :class="td" class="w-px whitespace-nowrap ps-0 text-end sm:border-s sm:ps-4">
              <div class="flex justify-end gap-1">
                <a :href="acte.url_pdf" download class="bouton-rond" :aria-label="`Télécharger l'acte ${acte.numero}`" title="Télécharger"><Download class="size-[1.15rem]" aria-hidden="true" /></a>
                <button v-if="acte.peut_annuler" type="button" class="bouton-rond hover:bg-red-50! hover:text-destructive!" :aria-label="`Annuler l'acte ${acte.numero}`" title="Annuler l'acte" @click="demanderAnnulation(acte)"><Ban class="size-[1.15rem]" aria-hidden="true" /></button>
                <span v-else-if="estSuperAdmin" class="size-10 max-sm:hidden" aria-hidden="true" />
              </div>
            </td>
          </tr>
        </tbody>
      </table>

      <div v-else-if="data" class="p-6">
        <EtatVide
          :icone="FileStack"
          :titre="filtre ? 'Aucun acte trouvé' : etat === 'annule' ? 'Aucun acte annulé' : 'Aucun acte'"
          :texte="filtre ? 'Essayez un autre nom ou un autre filtre.' : etat === 'annule' ? undefined : estSuperAdmin ? 'Délivrez un acte depuis un dossier doctorant, ou sélectionnez plusieurs doctorants dans la liste.' : 'Les actes délivrés par l\'École apparaîtront ici.'"
          class="border-none"
        >
          <Button v-if="filtre" variant="outline" size="sm" @click="effacerFiltres">Effacer les filtres</Button>
        </EtatVide>
      </div>
    </div>

    <PaginationSimple v-if="data" :meta="data.meta" @page="p => filtrer({ page: p > 1 ? p : undefined })" />

    <Dialog v-model:open="dialogueAnnulation">
      <DialogContent class="sm:max-w-md">
        <DialogHeader>
          <DialogTitle>Annuler l'acte n° {{ aAnnuler?.numero }} ?</DialogTitle>
          <DialogDescription>L'acte reste dans le registre, marqué « annulé » sur le PDF et sur la page de vérification. Pour corriger une erreur, délivrez ensuite un nouvel acte.</DialogDescription>
        </DialogHeader>
        <ChampFormulaire libelle="Motif" pour="motif" :erreur="erreurMotif" requis>
          <Textarea id="motif" v-model="motif" rows="3" placeholder="Par exemple : erreur sur le niveau d'inscription" />
        </ChampFormulaire>
        <DialogFooter>
          <Button variant="outline" @click="dialogueAnnulation = false">Garder l'acte</Button>
          <Button variant="destructive" :disabled="annulation" @click="annuler"><Loader2 v-if="annulation" class="animate-spin" /><Ban v-else /> Annuler l'acte</Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  </div>
</template>
