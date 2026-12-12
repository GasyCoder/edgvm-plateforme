<script setup lang="ts">
import { CircleHelp, FolderOpen, KeyRound, Loader2, LogOut, Mail, Monitor, Moon, Phone, RotateCcw, ShieldCheck, Sun } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import type { Theme } from '~/composables/useApplication'

/** « Mon compte » du doctorant, présenté comme les réglages d'un téléphone. */
const api = useApi()
const { utilisateur, deconnecter } = useAuth()
const { themePersonnel, theme } = useApplication()

const apparence = computed<Theme>({ get: () => theme.value, set: (v) => { themePersonnel.value = v } })
const APPARENCES: Array<{ valeur: Theme, libelle: string }> = [{ valeur: 'clair', libelle: 'Clair' }, { valeur: 'sombre', libelle: 'Sombre' }, { valeur: 'systeme', libelle: 'Système' }]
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
</script>

<template>
  <div v-if="utilisateur">
    <AppTitre icone="compte" titre="Mon compte" texte="Vos informations, la sécurité et l'affichage." />

    <div class="grid gap-6 lg:grid-cols-2 lg:items-start lg:gap-7 xl:grid-cols-3">
      <div class="grid gap-6">
        <section class="carte-app p-5">
          <h2 class="mb-4 text-lg font-extrabold leading-snug text-slate-800">{{ utilisateur.name }}</h2>
          <ChampAvatar :nom="utilisateur.name" :photo-url="utilisateur.photo_url" adresse="/api/moi/photo" @change="url => { if (utilisateur) utilisateur.photo_url = url }" />
        </section>

        <AppGroupe titre="Informations" note="Pour corriger ces informations, contactez la scolarité de l'École.">
          <AppLigne :icone="Mail" teinte="bleu"><span class="block text-xs text-slate-500">E-mail (identifiant de connexion)</span><span class="block break-all text-[0.95rem] font-semibold text-slate-800">{{ utilisateur.email }}</span></AppLigne>
          <AppLigne :icone="Phone" teinte="vert" fiche titre="Téléphone" :detail="utilisateur.telephone || 'Non renseigné'" />
          <AppLigne v-if="utilisateur.doctorant_id" vers="/mon-dossier" :icone="FolderOpen" teinte="orange" titre="Mon dossier" detail="Thèse, inscriptions, identité" />
        </AppGroupe>
      </div>

      <div class="grid gap-6 lg:gap-7 xl:contents">
        <div class="grid gap-6">
          <AppGroupe titre="Sécurité">
            <AppLigne bouton :icone="KeyRound" teinte="gris" titre="Mot de passe" detail="En choisir un nouveau" @click="ouvrirMotDePasse" />
            <AppLigne bouton :icone="ShieldCheck" teinte="vert" titre="Double authentification" :detail="utilisateur.deux_facteurs ? 'Activée : un code est demandé à chaque connexion' : 'Désactivée : ajoutez un code sur votre téléphone'" @click="feuille = 'deux-facteurs'" />
          </AppGroupe>

        </div>
        <div class="grid gap-6">
          <AppGroupe titre="Affichage" note="Pour vous seulement, sur cet appareil.">
            <div class="grid gap-3 p-4">
              <p class="flex items-center gap-3 text-[0.95rem] font-semibold text-slate-800"><AppPastille :icone="iconeApparence" teinte="jaune" /> Apparence</p>
              <AppSegments v-model="apparence" :options="APPARENCES" libelle="Apparence" />
            </div>
            <AppLigne v-if="themePersonnel" bouton :icone="RotateCcw" teinte="gris" titre="Revenir au réglage de l'École" @click="themePersonnel = ''" />
          </AppGroupe>

          <AppGroupe titre="Aide">
            <AppLigne vers="/?guide=1" :icone="CircleHelp" teinte="turquoise" titre="Revoir le guide" detail="Les points importants de votre espace" />
          </AppGroupe>

          <button type="button" class="carte-app flex min-h-14 items-center justify-center gap-2 text-[0.95rem] font-semibold text-destructive transition active:scale-[0.985]" @click="deconnecter()">
            <LogOut class="size-5" aria-hidden="true" /> Se déconnecter
          </button>
        </div>
      </div>
    </div>

    <Dialog :open="feuille !== null" @update:open="o => { if (!o) feuille = null }">
      <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-lg">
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
            <div class="rounded-2xl bg-gray-50 px-4 py-3"><ReglesMotDePasse :mot-de-passe="formulaire.password" :confirmation="formulaire.password_confirmation" /></div>
            <Button type="submit" class="h-12 text-base" :disabled="envoi || !pret"><Loader2 v-if="envoi" class="animate-spin" /> Changer le mot de passe</Button>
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
