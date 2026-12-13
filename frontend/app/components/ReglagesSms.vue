<script setup lang="ts">
import { CircleCheck, FlaskConical, Loader2, RefreshCw, TriangleAlert } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/skeleton'
import { Switch } from '@/components/ui/switch'
import type { EtatSms, Ressource } from '~/types'

/** Paramètres > SMS : état du compte mAPI, SMS restants, envois automatiques (payants, éteints au départ) et essai. */
const api = useApi()
const { utilisateur } = useAuth()
const { data: etat, status, error, refresh } = useAsyncData('reglages-sms', () => api<Ressource<EtatSms>>('/api/sms').then(r => r.data))

const enregistrement = ref<string | null>(null)
async function basculer(cle: string, actif: boolean) {
  enregistrement.value = cle
  try {
    const reponse = await api<Ressource<EtatSms> & { message: string }>('/api/sms', { method: 'PUT', body: { [cle]: actif } })
    etat.value = reponse.data
    toast.success(actif ? 'SMS automatique activé.' : 'SMS automatique désactivé.')
  }
  catch (e) {
    toast.error(messageErreur(e))
  }
  finally {
    enregistrement.value = null
  }
}

const telephone = ref('')
watch(utilisateur, (u) => { if (!telephone.value && u?.telephone) telephone.value = u.telephone }, { immediate: true })
const envoi = ref(false)
const erreur = ref('')
async function essayer() {
  envoi.value = true
  erreur.value = ''
  try {
    toast.success((await api<{ message: string }>('/api/sms/essai', { method: 'POST', body: { telephone: telephone.value } })).message)
    refresh()
  }
  catch (e) {
    erreur.value = erreursDeValidation(e).telephone ?? messageErreur(e)
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <div class="grid gap-5 xl:grid-cols-2 xl:items-start">
    <div v-if="!etat && status === 'pending'" class="carte-app grid gap-3 p-5" aria-busy="true"><Skeleton class="h-6 w-40" /><Skeleton class="h-16 w-full" /></div>
    <p v-else-if="!etat" class="text-sm text-destructive">{{ error ? messageErreur(error) : 'Réglages indisponibles.' }}</p>

    <template v-else>
      <section class="carte-app grid gap-4 p-4 sm:p-5" aria-labelledby="sms-compte">
        <div class="flex items-center justify-between gap-3">
          <h2 id="sms-compte" class="font-semibold text-slate-800">Compte SMS (mAPI)</h2>
          <Button v-if="etat.disponible && !etat.simulation" variant="ghost" size="sm" class="text-slate-500" :disabled="status === 'pending'" @click="refresh()"><RefreshCw :class="status === 'pending' ? 'animate-spin' : ''" /> Actualiser</Button>
        </div>

        <div v-if="!etat.disponible" class="grid gap-2 rounded-md bg-sun-50 p-3 text-sm text-sun-800">
          <p class="flex items-start gap-2 font-medium"><TriangleAlert class="mt-0.5 size-4 flex-none" aria-hidden="true" /> Les SMS ne sont pas encore activés.</p>
          <ol class="ms-6 list-decimal space-y-1">
            <li>Créez un compte sur <a href="https://mapi.mg" target="_blank" rel="noopener" class="font-medium underline">mapi.mg</a> et achetez un pack de SMS.</li>
            <li>Dans votre profil mAPI, créez la clé d'API (elle commence par msk_).</li>
            <li>Ajoutez-la dans le fichier .env du serveur : SMS_PILOTE=mapi et MAPI_CLE=votre clé.</li>
          </ol>
          <p class="ms-6">La clé permet de dépenser vos SMS : ne l'envoyez à personne, elle ne s'affiche jamais ici.</p>
        </div>
        <p v-else-if="etat.simulation" class="rounded-md bg-gray-50 p-3 text-sm text-slate-600">Mode essai sur cet ordinateur : les SMS sont écrits dans le journal, rien n'est envoyé ni payé.</p>
        <template v-else>
          <div class="flex items-end gap-2">
            <p class="text-3xl font-bold tabular-nums" :class="etat.solde !== null && etat.solde < 50 ? 'text-destructive' : 'text-slate-800'">{{ etat.solde ?? '?' }}</p>
            <p class="pb-1 text-sm text-slate-500">SMS restants</p>
          </div>
          <p v-if="etat.solde === null" class="text-sm text-sun-800">Solde illisible : clé refusée, ou mAPI ne répond pas.</p>
          <p v-else-if="etat.solde < 50" class="text-sm text-destructive">Solde bas : rechargez sur mapi.mg.</p>
          <p v-else class="flex items-center gap-1.5 text-sm text-leaf-600"><CircleCheck class="size-4" aria-hidden="true" /> Compte relié.</p>
        </template>

        <form v-if="etat.disponible" class="grid gap-2 border-t border-gray-200 pt-4" novalidate @submit.prevent="essayer">
          <label for="sms-essai" class="text-sm font-medium">Envoyer un essai</label>
          <div class="flex flex-wrap gap-2">
            <Input id="sms-essai" v-model="telephone" type="tel" inputmode="tel" placeholder="034 12 345 67" class="min-w-0 flex-1" />
            <Button type="submit" variant="outline" class="bg-white" :disabled="envoi || !telephone.trim()"><Loader2 v-if="envoi" class="animate-spin" /><FlaskConical v-else /> Envoyer</Button>
          </div>
          <p v-if="erreur" class="text-sm text-destructive">{{ erreur }}</p>
          <p v-else-if="!etat.simulation" class="text-[0.8rem] text-slate-500">Un vrai SMS, décompté de votre solde.</p>
        </form>
      </section>

      <section class="carte-app overflow-hidden" aria-labelledby="sms-auto">
        <div class="border-b border-gray-200 p-4 sm:p-5">
          <h2 id="sms-auto" class="font-semibold text-slate-800">SMS automatiques</h2>
          <p class="mt-1 text-sm text-slate-500">En plus de l'e-mail et de la cloche. Chaque personne coûte un SMS, deux si le texte est long.</p>
        </div>
        <ul class="divide-y divide-gray-200">
          <li v-for="(type, cle) in etat.automatiques" :key="cle" class="flex items-start justify-between gap-4 px-4 py-3.5 sm:px-5">
            <label :for="`sms-${cle}`" class="min-w-0"><span class="block text-sm font-medium text-slate-800">{{ type.libelle }}</span><span class="block text-[0.8rem] text-slate-500">{{ type.aide }}</span></label>
            <Switch :id="`sms-${cle}`" class="mt-0.5" :model-value="type.actif" :disabled="enregistrement !== null || (!etat.disponible && !type.actif)" @update:model-value="v => basculer(String(cle), v === true)" />
          </li>
        </ul>
      </section>
    </template>
  </div>
</template>
