<script setup lang="ts">
import { CircleHelp, FolderOpen, KeyRound, Link2, Loader2, LogOut, Mail, Monitor, Moon, Network, Palette, Phone, RotateCcw, ShieldCheck, Sun } from '@lucide/vue'
import { toast } from 'vue-sonner'
import type { Component } from 'vue'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { Theme } from '~/composables/useApplication'

/**
 * « Mon compte », le même pour tous les rôles : identité et coordonnées dans une carte en haut,
 * puis les réglages par groupe (sécurité, affichage, session). Mot de passe et double authentification s'ouvrent en feuille.
 */
const api = useApi()
const { utilisateur, estDoctorant, estSuperAdmin, deconnecter } = useAuth()
const { themePersonnel, theme } = useApplication()

const TEXTE = "Vos informations, la sécurité et l'affichage."

const apparence = computed<Theme>({ get: () => theme.value, set: (v) => { themePersonnel.value = v } })
const APPARENCES: Array<{ valeur: Theme, libelle: string, icone: Component }> = [{ valeur: 'clair', libelle: 'Clair', icone: Sun }, { valeur: 'sombre', libelle: 'Sombre', icone: Moon }, { valeur: 'systeme', libelle: 'Système', icone: Monitor }]
const iconeApparence = computed(() => ({ clair: Sun, sombre: Moon, systeme: Monitor })[theme.value])

/* Mot de passe : règles cochées en direct */
const feuille = ref<'mot-de-passe' | 'deux-facteurs' | null>(null)
const vide = () => ({ mot_de_passe_actuel: '', password: '', password_confirmation: '' })
const formulaire = reactive(vide())
const erreurs = ref<Record<string, string>>({})
const envoi = ref(false)
const pret = computed(() => formulaire.mot_de_passe_actuel.length > 0
  && formulaire.password.length >= 10 && /\p{L}/u.test(formulaire.password) && /\d/.test(formulaire.password)
  && formulaire.password === formulaire.password_confirmation)

function ouvrirMotDePasse() {
  Object.assign(formulaire, vide())
  erreurs.value = {}
  feuille.value = 'mot-de-passe'
}
async function changer() {
  envoi.value = true
  erreurs.value = {}
  try {
    const reponse = await api<{ message: string }>('/api/moi/mot-de-passe', { method: 'PUT', body: formulaire })
    toast.success(reponse.message)
    feuille.value = null
  }
  catch (e) {
    erreurs.value = erreursDeValidation(e)
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}

/* Un clic à côté ne ferme pas la double authentification : les codes de secours ne sont montrés qu'une fois. */
function clicDehors(evenement: Event) {
  if (feuille.value === 'deux-facteurs') evenement.preventDefault()
}
</script>

<template>
  <div v-if="utilisateur" class="@container/page">
    <AppTitre v-if="estDoctorant" icone="compte" titre="Mon compte" :texte="TEXTE" />
    <EnTetePage v-else icone="compte" titre="Mon compte" :description="TEXTE" />

    <!-- Identité et coordonnées -->
    <section class="carte-app grid overflow-hidden @4xl/page:grid-cols-2" aria-labelledby="titre-identite">
      <div class="flex items-center p-5">
        <ChampAvatar :nom="utilisateur.name" :photo-url="utilisateur.photo_url" adresse="/api/moi/photo" @change="url => { if (utilisateur) utilisateur.photo_url = url }">
          <div class="mb-1">
            <h2 id="titre-identite" class="text-lg font-semibold leading-snug text-slate-800">{{ utilisateur.name }}</h2>
            <p class="mt-0.5 text-sm text-brand-700">{{ utilisateur.role_libelle }}</p>
          </div>
        </ChampAvatar>
      </div>
      <dl class="grid auto-rows-fr divide-y divide-gray-200 border-gray-200 @max-4xl/page:border-t @4xl/page:border-s">
        <div class="flex items-center gap-4 px-5 py-3">
          <AppPastille :icone="Mail" />
          <div class="min-w-0"><dt class="text-xs text-slate-500">E-mail (identifiant de connexion)</dt><dd class="break-all text-[0.95rem] font-medium text-slate-800">{{ utilisateur.email }}</dd></div>
        </div>
        <div class="flex items-center gap-4 px-5 py-3">
          <AppPastille :icone="Phone" />
          <div><dt class="text-xs text-slate-500">Téléphone</dt><dd class="text-[0.95rem] font-medium" :class="utilisateur.telephone ? 'text-slate-800' : 'text-slate-500'">{{ utilisateur.telephone || 'Non renseigné' }}</dd></div>
        </div>
        <div v-if="utilisateur.equipes.length" class="flex items-center gap-4 px-5 py-3">
          <AppPastille :icone="Network" />
          <div><dt class="text-xs text-slate-500">Équipe{{ utilisateur.equipes.length > 1 ? 's' : '' }} d'accueil</dt><dd class="text-[0.95rem] font-medium text-slate-800">{{ utilisateur.equipes.map(e => e.sigle).join(', ') }}</dd></div>
        </div>
      </dl>
      <p class="border-t border-gray-200 bg-gray-50 px-5 py-2.5 text-[0.8rem] text-slate-500 @4xl/page:col-span-2">
        <template v-if="estSuperAdmin">Nom, e-mail et téléphone se modifient dans <NuxtLink to="/utilisateurs" class="font-medium text-brand-700 hover:underline">Utilisateurs</NuxtLink>.</template>
        <template v-else>Pour corriger ces informations, contactez la scolarité de l'École.</template>
      </p>
    </section>

    <div class="mt-7 grid gap-7 @4xl/page:grid-cols-2 @4xl/page:items-start">
      <div class="grid gap-7">
        <AppGroupe titre="Sécurité" :icone="ShieldCheck">
          <AppLigne bouton :icone="KeyRound" titre="Mot de passe" detail="En choisir un nouveau" @click="ouvrirMotDePasse" />
          <AppLigne bouton :icone="ShieldCheck" :teinte="utilisateur.deux_facteurs ? 'positif' : 'attention'" titre="Double authentification" :detail="utilisateur.deux_facteurs ? 'Un code est demandé à chaque connexion' : 'Ajoutez un code sur votre téléphone'" :valeur="utilisateur.deux_facteurs ? 'Activée' : 'Désactivée'" @click="feuille = 'deux-facteurs'" />
        </AppGroupe>

        <AppGroupe titre="Session" :icone="LogOut">
          <AppLigne bouton @click="deconnecter()">
            <template #avant><AppPastille :icone="LogOut" teinte="alerte" /></template>
            <span class="block text-[0.95rem] font-medium leading-snug text-destructive">Se déconnecter</span>
            <span class="mt-0.5 block text-[0.8rem] leading-snug text-slate-500">Sur cet appareil</span>
          </AppLigne>
        </AppGroupe>
      </div>

      <div class="grid gap-7">
        <AppGroupe titre="Affichage" :icone="Palette" note="Pour vous seulement, sur cet appareil.">
          <div class="grid gap-3 p-4">
            <p class="flex items-center gap-4 text-[0.95rem] font-medium text-slate-800"><AppPastille :icone="iconeApparence" /> Apparence</p>
            <AppSegments v-model="apparence" :options="APPARENCES" libelle="Apparence" boutons />
          </div>
          <AppLigne v-if="themePersonnel" bouton class="border-t border-gray-200" :icone="RotateCcw" titre="Revenir au réglage de l'École" @click="themePersonnel = ''" />
        </AppGroupe>

        <AppGroupe v-if="estDoctorant" titre="Raccourcis" :icone="Link2">
          <AppLigne v-if="utilisateur.doctorant_id" vers="/mon-dossier" :icone="FolderOpen" titre="Mon dossier" detail="Thèse, inscriptions, identité" />
          <AppLigne vers="/?guide=1" :icone="CircleHelp" titre="Revoir le guide" detail="Les points importants de votre espace" />
        </AppGroupe>
      </div>
    </div>

    <Dialog :open="feuille !== null" @update:open="o => { if (!o) feuille = null }">
      <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-lg" @interact-outside="clicDehors">
        <template v-if="feuille === 'mot-de-passe'">
          <DialogHeader>
            <DialogTitle>Changer de mot de passe</DialogTitle>
            <DialogDescription>Choisissez un mot de passe que vous n'utilisez nulle part ailleurs. Vous restez connecté sur cet appareil.</DialogDescription>
          </DialogHeader>
          <form class="grid gap-4" novalidate @submit.prevent="changer">
            <ChampFormulaire libelle="Mot de passe actuel" pour="actuel" :erreur="erreurs.mot_de_passe_actuel">
              <ChampMotDePasse id="actuel" v-model="formulaire.mot_de_passe_actuel" autocomplete="current-password" :invalide="!!erreurs.mot_de_passe_actuel" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Nouveau mot de passe" pour="nouveau" :erreur="erreurs.password">
              <ChampMotDePasse id="nouveau" v-model="formulaire.password" autocomplete="new-password" :invalide="!!erreurs.password" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Confirmer le nouveau mot de passe" pour="confirmation">
              <ChampMotDePasse id="confirmation" v-model="formulaire.password_confirmation" autocomplete="new-password" />
            </ChampFormulaire>
            <div class="rounded-xl bg-gray-50 px-4 py-3"><ReglesMotDePasse :mot-de-passe="formulaire.password" :confirmation="formulaire.password_confirmation" /></div>
            <Button type="submit" class="h-11 text-base" :disabled="envoi || !pret"><Loader2 v-if="envoi" class="animate-spin" /> Changer le mot de passe</Button>
          </form>
        </template>
        <template v-else>
          <DialogHeader class="sr-only"><DialogTitle>Double authentification</DialogTitle><DialogDescription>Un code à 6 chiffres en plus du mot de passe.</DialogDescription></DialogHeader>
          <CarteDeuxFacteurs class="sans-cadre" />
        </template>
      </DialogContent>
    </Dialog>
  </div>
</template>
