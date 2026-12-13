<script setup lang="ts">
import { Bell, Check, CheckCheck, ChevronDown, CircleDollarSign, ClipboardCheck, Clock4, FileText, GraduationCap, Mail, Presentation, ReceiptText, TriangleAlert } from '@lucide/vue'
import { useIntervalFn } from '@vueuse/core'
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import type { NotificationPlateforme } from '~/types'

/**
 * Cloche de l'en-tête : les nouvelles notifications d'abord, celles déjà lues dessous, plus discrètes ; une même annonce
 * reçue plusieurs fois n'est montrée qu'une fois. Pour l'administration, rappel permanent du nombre de doctorants en retard.
 * Actualisée chaque minute.
 */
const api = useApi()
const { estSuperAdmin } = useAuth()
const notifications = ref<NotificationPlateforme[]>([])
const nonLues = ref(0)
const enRetard = ref<number | null>(null)
const ouvert = ref(false)

async function charger() {
  try {
    const reponse = await api<{ data: NotificationPlateforme[], non_lues: number, en_retard: number | null }>('/api/notifications')
    notifications.value = reponse.data
    nonLues.value = reponse.non_lues
    enRetard.value = reponse.en_retard
  }
  catch {
    // Silencieux : la cloche réessaie à la prochaine minute.
  }
}
onMounted(charger)
useIntervalFn(charger, 60_000)
const route = useRoute()
watch(() => route.path, charger)

/** Une ligne de la liste : la notification la plus récente, et ses répétitions au même contenu */
interface Ligne extends NotificationPlateforme { ids: string[] }
function regrouper(liste: NotificationPlateforme[]): Ligne[] {
  const lignes = new Map<string, Ligne>()
  for (const n of liste) {
    const cle = [n.titre, n.message, n.lien].join('|')
    const deja = lignes.get(cle)
    if (deja) deja.ids.push(n.id)
    else lignes.set(cle, { ...n, ids: [n.id] })
  }
  return [...lignes.values()]
}
const nouvelles = computed(() => regrouper(notifications.value.filter(n => !n.lue)))
const lues = computed(() => {
  const affichees = new Set(nouvelles.value.map(n => [n.titre, n.message, n.lien].join('|')))
  return regrouper(notifications.value.filter(n => n.lue)).filter(n => !affichees.has([n.titre, n.message, n.lien].join('|')))
})
/* Les anciennes ne s'étalent pas : quelques-unes, puis le reste sur demande */
const LUES_VISIBLES = 4
const toutesLues = ref(false)
const groupes = computed(() => [
  { cle: 'nouvelles', titre: 'Nouvelles', lignes: nouvelles.value },
  { cle: 'lues', titre: 'Déjà lues', lignes: toutesLues.value ? lues.value : lues.value.slice(0, LUES_VISIBLES) },
].filter(g => g.lignes.length))
watch(ouvert, (o) => { if (o) toutesLues.value = false })

async function marquerLue(ligne: Ligne) {
  if (ligne.lue) return
  notifications.value = notifications.value.map(n => ligne.ids.includes(n.id) ? { ...n, lue: true } : n)
  nonLues.value = Math.max(0, nonLues.value - ligne.ids.length)
  await Promise.all(ligne.ids.map(id => api(`/api/notifications/${id}/lue`, { method: 'POST' }))).catch(charger)
}

async function ouvrirNotification(ligne: Ligne) {
  ouvert.value = false
  marquerLue(ligne)
  if (ligne.lien) await navigateTo(ligne.lien)
}

async function toutMarquerLu() {
  notifications.value = notifications.value.map(n => ({ ...n, lue: true }))
  nonLues.value = 0
  await api('/api/notifications/tout-lu', { method: 'POST' }).catch(charger)
}

const icone = (categorie: string) => ({ paiement: CircleDollarSign, frais: ReceiptText, rappel: Clock4, retards: TriangleAlert, seance: Presentation, message: Mail, demande: FileText, evaluation: ClipboardCheck, admission: GraduationCap } as Record<string, typeof Bell>)[categorie] ?? Bell
const couleur = (categorie: string) => ({ paiement: 'bg-leaf-50 text-leaf-600', frais: 'bg-brand-50 text-brand-700', rappel: 'bg-sun-50 text-sun-700', retards: 'bg-red-50 text-destructive', seance: 'bg-brand-50 text-brand-700', message: 'bg-brand-50 text-brand-700', demande: 'bg-brand-50 text-brand-700', evaluation: 'bg-brand-50 text-brand-700', admission: 'bg-leaf-50 text-leaf-600' } as Record<string, string>)[categorie] ?? 'bg-gray-100 text-slate-500'
const pastille = computed(() => nonLues.value > 99 ? '99+' : String(nonLues.value))
</script>

<template>
  <DropdownMenu v-model:open="ouvert">
    <DropdownMenuTrigger class="relative flex size-10 items-center justify-center rounded-full text-slate-500 outline-none hover:bg-gray-100 hover:text-slate-700" :aria-label="nonLues ? `Notifications, ${nonLues} non lues` : 'Notifications'">
      <Bell class="size-5" />
      <span v-if="nonLues" class="absolute right-1 top-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-bold leading-none text-white">{{ pastille }}</span>
      <span v-else-if="enRetard" class="absolute right-2 top-2 size-2 rounded-full bg-sun-500" />
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" class="w-[min(24rem,calc(100vw-1.5rem))] p-0">
      <div class="flex min-h-13 items-center justify-between gap-3 border-b border-gray-200 py-2 pe-2 ps-4">
        <p class="font-semibold text-slate-800">Notifications</p>
        <button v-if="nonLues" type="button" class="flex min-h-9 items-center gap-1.5 rounded-md px-2 text-[0.8rem] font-medium text-brand-700 outline-none hover:bg-brand-50 focus-visible:ring-2 focus-visible:ring-brand-500" @click="toutMarquerLu"><CheckCheck class="size-4" aria-hidden="true" /> Tout marquer comme lu</button>
        <p v-else-if="notifications.length" class="flex items-center gap-1.5 px-2 text-[0.8rem] text-slate-500"><CheckCheck class="size-4 text-leaf-600" aria-hidden="true" /> Tout est lu</p>
      </div>

      <NuxtLink
        v-if="estSuperAdmin && enRetard"
        to="/paiements?situation=en_retard"
        class="flex items-center gap-3 border-b bg-red-50/60 px-4 py-3 hover:bg-red-50"
        @click="ouvert = false"
      >
        <span class="flex size-9 flex-none items-center justify-center rounded-full bg-red-100 text-destructive"><TriangleAlert class="size-4" /></span>
        <span class="min-w-0 text-sm">
          <span class="block font-semibold text-slate-700">{{ enRetard }} doctorant{{ enRetard > 1 ? 's' : '' }} en retard de paiement</span>
          <span class="block text-xs text-slate-500">Voir la liste et relancer</span>
        </span>
      </NuxtLink>

      <div v-if="notifications.length" class="max-h-[min(32rem,65vh)] overflow-y-auto overscroll-contain">
        <section v-for="groupe in groupes" :key="groupe.cle" :aria-label="groupe.titre">
          <h3 class="sticky top-0 z-10 flex items-center gap-2 border-b border-gray-200 bg-gray-50 px-4 py-1.5 text-[0.8rem] font-semibold text-slate-600">
            {{ groupe.titre }}<span v-if="groupe.cle === 'nouvelles'" class="rounded-full bg-brand-700 px-1.5 text-[0.7rem] leading-4.5 text-white">{{ pastille }}</span>
          </h3>
          <ul>
            <li v-for="n in groupe.lignes" :key="n.id" class="flex border-b border-gray-200" :class="n.lue ? '' : 'bg-brand-50/50'">
              <button type="button" class="flex min-w-0 flex-1 gap-3 py-3 pe-2 ps-4 text-start outline-none hover:bg-gray-50 focus-visible:bg-gray-100" @click="ouvrirNotification(n)">
                <span class="flex size-9 flex-none items-center justify-center rounded-full" :class="n.lue ? 'bg-gray-100 text-slate-500' : couleur(n.categorie)"><component :is="icone(n.categorie)" class="size-4" aria-hidden="true" /></span>
                <span class="min-w-0 flex-1">
                  <span class="line-clamp-2 text-sm leading-snug" :class="n.lue ? 'font-medium text-slate-600' : 'font-semibold text-slate-900'">{{ n.titre }}</span>
                  <span class="mt-0.5 line-clamp-2 text-[0.8rem] leading-snug" :class="n.lue ? 'text-slate-500' : 'text-slate-700'">{{ n.message }}</span>
                  <span class="mt-1 block text-xs text-slate-500">{{ momentHumain(n.cree_le) }}{{ n.ids.length > 1 ? `, reçue ${n.ids.length} fois` : '' }}</span>
                </span>
              </button>
              <button v-if="!n.lue" type="button" class="my-2 me-2 flex size-9 flex-none items-center justify-center rounded-full text-brand-700 outline-none hover:bg-brand-100 focus-visible:ring-2 focus-visible:ring-brand-500" :aria-label="`Marquer comme lue : ${n.titre}`" title="Marquer comme lue" @click="marquerLue(n)"><Check class="size-4.5" aria-hidden="true" /></button>
            </li>
          </ul>
        </section>
        <button v-if="!toutesLues && lues.length > LUES_VISIBLES" type="button" class="flex min-h-11 w-full items-center justify-center gap-1.5 text-[0.85rem] font-medium text-brand-700 outline-none hover:bg-gray-50 focus-visible:bg-gray-100" @click="toutesLues = true">Voir les plus anciennes ({{ lues.length - LUES_VISIBLES }}) <ChevronDown class="size-4" aria-hidden="true" /></button>
      </div>
      <div v-else class="flex flex-col items-center gap-2 px-4 py-10 text-center text-sm text-slate-500"><Bell class="size-6 text-slate-400" aria-hidden="true" />Aucune notification pour le moment.</div>
    </DropdownMenuContent>
  </DropdownMenu>
</template>
