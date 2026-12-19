<script setup lang="ts">
import { Loader2 } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import type { Equipe, FonctionMembre, MembreEquipe } from '~/types'

/**
 * Ajout ou modification d'un membre d'équipe : responsable, encadrant ou membre d'une équipe,
 * ou personne extérieure (aucune équipe). Depuis la fiche d'une équipe, celle-ci est proposée par défaut.
 */
const props = defineProps<{ equipe?: Equipe | null, membre?: MembreEquipe | null }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

const FONCTIONS: [FonctionMembre, string, string][] = [
  ['responsable', "Responsable de l'équipe", 'Dirige l\'équipe ; affiché en premier'],
  ['encadrant', 'Encadrant', 'Peut diriger ou co-diriger des thèses'],
  ['membre', 'Membre', 'Enseignant-chercheur ou chercheur de l\'équipe'],
]

const api = useApi()
const { equipes } = useReferentiels()
const AUCUNE = 'aucune'
const vide = () => ({ equipe: props.equipe ? String(props.equipe.id) : AUCUNE, nom: '', titre: '', fonction: (props.equipe ? 'encadrant' : 'membre') as FonctionMembre, specialite: '', etablissement: 'Université de Mahajanga', adresse: '', email: '', telephone: '' })
const formulaire = reactive(vide())
const erreurs = ref<Record<string, string>>({})
const envoi = ref(false)

watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  const m = props.membre
  Object.assign(formulaire, m
    ? { equipe: m.equipe_accueil_id ? String(m.equipe_accueil_id) : AUCUNE, nom: m.nom, titre: m.titre ?? '', fonction: m.fonction, specialite: m.specialite ?? '', etablissement: m.etablissement ?? '', adresse: m.adresse ?? '', email: m.email ?? '', telephone: m.telephone ?? '' }
    : vide())
  erreurs.value = {}
}, { immediate: true })

async function enregistrer() {
  envoi.value = true
  erreurs.value = {}
  const { equipe, ...champs } = formulaire
  const corps = { ...champs, equipe_accueil_id: equipe === AUCUNE ? null : Number(equipe) }
  try {
    await (props.membre
      ? api(`/api/membres-equipe/${props.membre.id}`, { method: 'PUT', body: corps })
      : api('/api/membres-equipe', { method: 'POST', body: corps }))
    toast.success(props.membre ? 'Membre d\'équipe modifié.' : 'Membre d\'équipe ajouté.')
    ouvert.value = false
    emit('enregistre')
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
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[90dvh] overflow-y-auto sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>{{ membre ? `Modifier ${membre.nom_avec_titre}` : 'Ajouter un membre d\'équipe' }}</DialogTitle>
        <DialogDescription>Sans compte sur la plateforme. Réutilisable comme modérateur ou membre du jury.</DialogDescription>
      </DialogHeader>
      <form id="form-membre" class="grid gap-5" novalidate @submit.prevent="enregistrer">
        <div class="grid gap-5 sm:grid-cols-[10rem_minmax(0,1fr)]">
          <ChampFormulaire libelle="Grade" pour="membre-titre" :erreur="erreurs.titre">
            <Input id="membre-titre" v-model="formulaire.titre" placeholder="Pr, Dr..." list="titres-membre" maxlength="120" />
            <datalist id="titres-membre">
              <option value="Pr" /><option value="Dr" /><option value="Professeur Titulaire" /><option value="Maître de conférences" /><option value="Professeur" />
            </datalist>
          </ChampFormulaire>
          <ChampFormulaire libelle="Nom et prénoms" pour="membre-nom" :erreur="erreurs.nom" requis>
            <Input id="membre-nom" v-model="formulaire.nom" placeholder="RAKOTO Jean" maxlength="255" />
          </ChampFormulaire>
        </div>
        <ChampFormulaire libelle="Équipe d'accueil" pour="membre-equipe" :erreur="erreurs.equipe_accueil_id" aide="« Aucune » pour une personne extérieure (jury d'une autre université).">
          <Select v-model="formulaire.equipe">
            <SelectTrigger id="membre-equipe" class="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem :value="AUCUNE">Aucune (personne extérieure)</SelectItem>
              <SelectItem v-for="e in equipes" :key="e.id" :value="String(e.id)">{{ e.sigle }}<span v-if="e.nom" class="ms-1 text-xs text-muted-foreground">{{ e.nom }}</span></SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>
        <ChampFormulaire libelle="Fonction dans l'équipe" pour="membre-fonction" :erreur="erreurs.fonction" requis>
          <Select v-model="formulaire.fonction">
            <SelectTrigger id="membre-fonction" class="w-full"><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="[valeur, libelle, aide] in FONCTIONS" :key="valeur" :value="valeur">
                <span>{{ libelle }} <span class="text-xs text-muted-foreground">{{ aide }}</span></span>
              </SelectItem>
            </SelectContent>
          </Select>
        </ChampFormulaire>
        <div class="grid gap-5 sm:grid-cols-2">
          <ChampFormulaire libelle="Spécialité" pour="membre-specialite" :erreur="erreurs.specialite">
            <Input id="membre-specialite" v-model="formulaire.specialite" placeholder="Chimie analytique" maxlength="255" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Établissement" pour="membre-etablissement" :erreur="erreurs.etablissement">
            <Input id="membre-etablissement" v-model="formulaire.etablissement" maxlength="255" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Adresse" pour="membre-adresse" :erreur="erreurs.adresse" class="sm:col-span-2">
            <Input id="membre-adresse" v-model="formulaire.adresse" placeholder="BP 652, Mahajanga 401" maxlength="255" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Adresse e-mail" pour="membre-email" :erreur="erreurs.email">
            <Input id="membre-email" v-model="formulaire.email" type="email" maxlength="190" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Téléphone" pour="membre-telephone" :erreur="erreurs.telephone">
            <Input id="membre-telephone" v-model="formulaire.telephone" type="tel" placeholder="034 12 345 67" />
          </ChampFormulaire>
        </div>
      </form>
      <DialogFooter>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-membre" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
