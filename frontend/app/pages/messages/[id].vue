<script setup lang="ts">
import { ArrowLeft, CircleAlert, CircleCheck, Clock4, Loader2, Mail, MessageSquareText, RotateCcw } from '@lucide/vue'
import { useIntervalFn } from '@vueuse/core'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Skeleton } from '@/components/ui/skeleton'
import type { Diffusion, Ressource, StatutEnvoi } from '~/types'

/*
 * Un e-mail de l'École. Pour qui l'a reçu : le message et ses pièces jointes.
 * Pour l'administration : le message, puis le suivi des envois par personne (relance des échecs).
 */
const route = useRoute()
const api = useApi()
const { estSuperAdmin, estDoctorant } = useAuth()
const id = computed(() => Number(route.params.id))

const { data, error, refresh } = useDonnees(`diffusion-${id.value}`, () => api<Ressource<Diffusion>>(`/api/diffusions/${id.value}`).then(r => r.data))
useHead({ title: () => data.value?.objet ?? 'Message' })

/* Un brouillon s'ouvre dans l'éditeur */
watch(data, (d) => {
  if (d?.statut === 'brouillon') navigateTo(`/messages/ecrire?brouillon=${d.id}`, { replace: true })
}, { immediate: true })

/* Tant que des e-mails attendent leur tour, le suivi s'actualise */
const enAttente = computed(() => data.value?.suivi ? data.value.suivi.envois - data.value.suivi.envoyes - data.value.suivi.echecs : 0)
const { pause, resume } = useIntervalFn(() => refresh(), 10_000, { immediate: false })
watch(enAttente, n => (n > 0 && estSuperAdmin.value ? resume() : pause()), { immediate: true })

const FILTRES: { valeur: 'tous' | StatutEnvoi, libelle: string }[] = [
  { valeur: 'tous', libelle: 'Tous' },
  { valeur: 'echec', libelle: 'Échecs' },
  { valeur: 'en_attente', libelle: 'En attente' },
  { valeur: 'envoye', libelle: 'Envoyés' },
]
const filtre = ref<'tous' | StatutEnvoi>('tous')
/* Les nombres sont déjà au dessus : les onglets restent courts */
const options = FILTRES
const destinataires = computed(() => (data.value?.destinataires ?? []).filter(d => filtre.value === 'tous' || d.statut === filtre.value || d.statut_sms === filtre.value))
const TYPES = { doctorant: 'doctorant', candidat: 'candidat', membre: 'membre d\'équipe', adresse: 'adresse saisie', numero: 'numéro saisi' }
type Destinataire = NonNullable<Diffusion['destinataires']>[number]
/* Un envoi par canal utilisé pour cette personne */
const envois = (d: Destinataire) => [
  ...(d.statut ? [{ cle: 'email', icone: Mail, vers: d.email, statut: d.statut, erreur: d.erreur, quand: d.envoye_le }] : []),
  ...(d.statut_sms ? [{ cle: 'sms', icone: MessageSquareText, vers: d.telephone, statut: d.statut_sms, erreur: d.erreur_sms, quand: d.sms_envoye_le }] : []),
]
const LIBELLES = { envoye: 'Envoyé', echec: 'Échec', en_attente: 'En attente' }
const heure = (iso: string) => new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
const ICONES = { envoye: CircleCheck, echec: CircleAlert, en_attente: Clock4 }
const COULEURS = { envoye: 'text-leaf-600', echec: 'text-destructive', en_attente: 'text-slate-400' }

const relance = ref(false)
async function relancer() {
  relance.value = true
  try {
    const { message } = await api<{ message: string }>(`/api/diffusions/${id.value}/relancer`, { method: 'POST' })
    toast.success(message)
    refresh()
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    relance.value = false
  }
}
</script>

<template>
  <div class="@container/page">
    <NuxtLink v-if="estSuperAdmin" to="/messages" class="mb-4 inline-flex items-center gap-1.5 text-sm text-slate-500 hover:text-brand-700"><ArrowLeft class="size-4" /> E-mails et SMS</NuxtLink>
    <AppRetour v-else-if="estDoctorant" class="mb-5 sm:mb-7" />

    <div v-if="error && !data" class="carte-app p-6">
      <EtatVide titre="Message introuvable" texte="Il a peut-être été retiré, ou il ne vous était pas adressé." class="border-none" />
    </div>

    <div v-else-if="!data || data.statut === 'brouillon'" class="grid gap-5" aria-busy="true">
      <div class="carte-app grid gap-3 p-5"><Skeleton class="h-6 w-2/3" /><Skeleton class="h-4 w-1/3" /><Skeleton class="h-40 w-full" /></div>
    </div>

    <div v-else class="grid items-start gap-5" :class="estSuperAdmin ? '@5xl/page:grid-cols-[minmax(0,1fr)_26rem]' : 'max-w-3xl'">
      <article class="carte-app overflow-hidden">
        <header class="flex items-start gap-4 border-b border-gray-200 p-4 sm:p-5">
          <AppIcone nom="messages" class="size-11 max-sm:hidden" />
          <div class="min-w-0">
            <h1 class="text-lg font-semibold leading-snug text-slate-900 sm:text-xl">{{ data.objet || 'Message de l\'École' }}</h1>
            <p class="mt-1 text-sm text-slate-500">
              École doctorale, {{ formaterDateHeure(data.envoyee_le) }}<template v-if="estSuperAdmin && data.auteur">, écrit par {{ data.auteur }}</template>
            </p>
            <p v-if="estSuperAdmin" class="mt-1 text-sm text-slate-600">
              Par {{ { email: 'e-mail', sms: 'SMS', les_deux: 'e-mail et SMS' }[data.canal] }}, à : {{ data.cible_libelle }}<template v-if="data.equipe">, {{ data.equipe }}</template><template v-if="data.niveau">, {{ data.niveau === 'derogation' ? 'en dérogation' : data.niveau }}</template>
            </p>
          </div>
        </header>

        <dl v-if="data.details?.length" class="grid gap-x-6 gap-y-1 border-b border-gray-200 bg-gray-50 px-4 py-3 text-sm sm:grid-cols-[auto_minmax(0,1fr)] sm:px-5">
          <template v-for="d in data.details" :key="d.libelle">
            <dt class="text-slate-500">{{ d.libelle }}</dt>
            <dd class="font-medium text-slate-800">{{ d.valeur }}</dd>
          </template>
        </dl>

        <!-- Texte nettoyé par le serveur (NettoyeurHtml) : seulement la mise en forme et des liens http, https ou mailto -->
        <div v-if="data.contenu && data.canal !== 'sms'" class="texte-courriel px-4 py-5 sm:px-5" v-html="data.contenu" />
        <div v-if="data.texte_sms && (estSuperAdmin || data.canal === 'sms')" class="px-4 py-4 sm:px-5" :class="data.canal === 'sms' ? '' : 'border-t border-gray-200'">
          <p v-if="estSuperAdmin" class="mb-1 text-xs text-slate-500">SMS</p>
          <p class="whitespace-pre-line text-[0.95rem] leading-relaxed text-slate-800">{{ data.texte_sms }}</p>
        </div>

        <section v-if="data.pieces?.length" class="border-t border-gray-200 px-4 py-4 sm:px-5" aria-label="Pièces jointes">
          <h2 class="mb-3 text-sm font-medium text-slate-700">Pièce{{ data.pieces.length > 1 ? 's' : '' }} jointe{{ data.pieces.length > 1 ? 's' : '' }}</h2>
          <ul class="grid gap-2 @2xl/page:grid-cols-2">
            <li v-for="p in data.pieces" :key="p.id">
              <a :href="p.affichable ? `${p.url}?afficher=1` : p.url" :target="p.affichable ? '_blank' : undefined" rel="noopener" class="flex items-center gap-3 rounded-md border border-gray-200 px-3 py-2 hover:bg-gray-50">
                <AppFichier :nom="p.nom" class="h-9 w-7" />
                <span class="min-w-0 flex-1"><span class="block truncate text-sm font-medium text-slate-800">{{ p.nom }}</span><span class="text-xs text-slate-500">{{ formaterTaille(p.taille) }}</span></span>
              </a>
            </li>
          </ul>
        </section>
      </article>

      <!-- Suivi des envois -->
      <section v-if="estSuperAdmin && data.suivi" class="carte-app overflow-hidden" aria-label="Suivi des envois">
        <div class="grid grid-cols-3 divide-x divide-gray-200 border-b border-gray-200 text-center">
          <div class="px-2 py-3"><p class="text-xl font-semibold tabular-nums text-slate-800">{{ data.suivi.envoyes }}</p><p class="text-xs text-slate-500">envoyés</p></div>
          <div class="px-2 py-3"><p class="text-xl font-semibold tabular-nums text-slate-800">{{ enAttente }}</p><p class="text-xs text-slate-500">en attente</p></div>
          <div class="px-2 py-3"><p class="text-xl font-semibold tabular-nums" :class="data.suivi.echecs ? 'text-destructive' : 'text-slate-800'">{{ data.suivi.echecs }}</p><p class="text-xs text-slate-500">échecs</p></div>
        </div>
        <div v-if="enAttente" class="flex items-center gap-2 border-b border-gray-200 px-4 py-2.5 text-sm text-slate-600">
          <Loader2 class="size-4 animate-spin text-slate-400" aria-hidden="true" /> Envoi en cours, l'un après l'autre.
        </div>
        <div v-if="data.suivi.echecs" class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-4 py-2.5">
          <p class="text-sm text-slate-600">Certains envois n'ont pas abouti.</p>
          <Button size="sm" variant="outline" class="bg-white" :disabled="relance" @click="relancer"><Loader2 v-if="relance" class="animate-spin" /><RotateCcw v-else /> Relancer les échecs</Button>
        </div>

        <AppSegments v-model="filtre" :options="options" libelle="Filtrer les destinataires" class="sans-barre overflow-x-auto overflow-y-hidden px-2" />
        <ul class="max-h-[32rem] divide-y divide-gray-200 overflow-y-auto">
          <li v-for="d in destinataires" :key="d.id" class="flex items-start gap-3 px-4 py-2.5">
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-medium text-slate-800">{{ d.nom }}<span class="font-normal text-slate-500">, {{ TYPES[d.type] }}</span></p>
              <div v-for="e in envois(d)" :key="e.cle" class="mt-1">
                <p class="flex items-center gap-2 text-xs text-slate-500">
                  <component :is="e.icone" class="size-3.5 flex-none text-slate-400" aria-hidden="true" />
                  <span class="min-w-0 flex-1 truncate">{{ e.vers }}</span>
                  <span v-if="e.quand" class="flex-none tabular-nums">{{ heure(e.quand) }}</span>
                  <component :is="ICONES[e.statut]" class="size-4 flex-none" :class="COULEURS[e.statut]" :aria-label="LIBELLES[e.statut]" />
                </p>
                <p v-if="e.erreur" class="ps-5 text-xs text-destructive">{{ e.erreur }}</p>
              </div>
            </div>
          </li>
          <li v-if="!destinataires.length" class="px-4 py-6 text-center text-sm text-slate-500">Personne dans cette liste.</li>
        </ul>
      </section>
    </div>
  </div>
</template>
