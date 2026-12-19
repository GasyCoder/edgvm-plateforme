<script setup lang="ts">
import { ArrowLeftRight, Loader2, X } from '@lucide/vue'
import { toast } from 'vue-sonner'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import type { MembreEquipe, PersonnaliteComite } from '~/types'

/**
 * Les deux personnalités extérieures du comité de suivi d'un doctorant, avec les champs du formulaire papier de l'École.
 * La proposition ne concerne que la D1 (`proposition`) : ensuite, le rapport ne demande que les deux noms et leur grade.
 * Le nom se choisit dans les membres d'équipe (coordonnées reprises) ou s'écrit : la personne rejoint alors le répertoire.
 */
const props = defineProps<{ doctorant: { id: string, nom_complet: string, equipe?: string | null }, comite: PersonnaliteComite[], proposition?: boolean }>()
const ouvert = defineModel<boolean>('open', { default: false })
const emit = defineEmits<{ enregistre: [] }>()

type Place = { id: number | null, equipe: string | null, nom: string, titre: string, etablissement: string, adresse: string, telephone: string, email: string }
const vide = (): Place => ({ id: null, equipe: null, nom: '', titre: '', etablissement: '', adresse: '', telephone: '', email: '' })
const TITRES = ['1re personnalité', '2e personnalité']

const api = useApi()
const places = ref<Place[]>([vide(), vide()])
const erreurs = ref<Record<string, string>>({})
const envoi = ref(false)

watch(ouvert, (estOuvert) => {
  if (!estOuvert) return
  erreurs.value = {}
  places.value = [0, 1].map((i) => {
    const p = props.comite[i]
    return p ? { id: p.id ?? null, equipe: p.equipe ?? null, nom: p.nom ?? '', titre: p.titre ?? '', etablissement: p.etablissement ?? '', adresse: p.adresse ?? '', telephone: p.telephone ?? '', email: p.email ?? '' } : vide()
  })
}, { immediate: true })

function choisir(i: number, p: MembreEquipe) {
  places.value[i] = { id: p.id, equipe: p.equipe?.sigle ?? null, nom: p.nom, titre: p.titre ?? '', etablissement: p.etablissement ?? '', adresse: p.adresse ?? '', telephone: p.telephone ?? '', email: p.email ?? '' }
  erreurs.value = {}
}
function retirer(i: number) {
  places.value[i] = vide()
  erreurs.value = {}
}
function inverser() {
  places.value = [places.value[1]!, places.value[0]!]
  erreurs.value = {}
}
const remplie = (p: Place) => [p.nom, p.titre, p.etablissement, p.adresse, p.telephone, p.email].some(v => v.trim())
/* Règle de l'École : l'une au moins est extérieure au laboratoire. Rappel seulement, l'équipe n'est pas toujours le laboratoire. */
const memeEquipe = computed(() => !!props.proposition && !!props.doctorant.equipe && places.value.every(p => p.id && p.equipe === props.doctorant.equipe))

async function enregistrer() {
  envoi.value = true
  erreurs.value = {}
  /* Une place laissée vide n'est pas envoyée : les erreurs reviennent dans l'ordre de l'envoi */
  const envoyees = [0, 1].filter(i => remplie(places.value[i]!))
  try {
    const reponse = await api<{ message: string }>(`/api/doctorants/${props.doctorant.id}/comite-suivi`, {
      method: 'PUT',
      body: { personnalites: envoyees.map((i) => { const { id, nom, titre, etablissement, adresse, telephone, email } = places.value[i]!; return props.proposition ? { id, nom, titre, etablissement, adresse, telephone, email } : { id, nom, titre } }) },
    })
    toast.success(reponse.message)
    ouvert.value = false
    emit('enregistre')
  }
  catch (e) {
    erreurs.value = Object.fromEntries(Object.entries(erreursDeValidation(e)).map(([champ, message]) =>
      [champ.replace(/^personnalites\.(\d)\./, (_, n) => `${envoyees[Number(n)]}.`), message]))
    if (!Object.keys(erreurs.value).length) toast.error(messageErreur(e))
  }
  finally {
    envoi.value = false
  }
}
</script>

<template>
  <Dialog v-model:open="ouvert">
    <DialogContent class="max-h-[92dvh] overflow-y-auto sm:max-w-4xl">
      <DialogHeader>
        <DialogTitle>Comité de suivi de {{ doctorant.nom_complet }}</DialogTitle>
        <DialogDescription>{{ proposition ? 'Les deux personnalités extérieures de la proposition (première année).' : 'Les deux personnalités extérieures, nommées sur le rapport du comité.' }}</DialogDescription>
      </DialogHeader>
      <form id="form-comite" class="grid gap-6 md:grid-cols-2 md:gap-0 md:divide-x md:divide-gray-200" :class="proposition ? '' : 'md:min-h-84'" novalidate @submit.prevent="enregistrer">
        <fieldset v-for="(p, i) in places" :key="i" class="grid min-w-0 content-start gap-4 md:first:pe-6 md:last:ps-6">
          <div class="flex min-h-8 items-center justify-between gap-2">
            <legend class="font-semibold text-slate-800">{{ TITRES[i] }}</legend>
            <Button v-if="remplie(p)" type="button" variant="ghost" size="sm" :aria-label="`Retirer la ${TITRES[i]}`" @click="retirer(i)"><X /> Retirer</Button>
          </div>
          <ChampFormulaire libelle="Nom et prénoms" :pour="`comite-nom-${i}`" :erreur="erreurs[`${i}.nom`] ?? erreurs[`${i}.id`]" :aide="p.id ? `Membres d'équipe, ${p.equipe ?? 'extérieur'}.${proposition ? ' Ses coordonnées y seront mises à jour.' : ''}` : undefined">
            <Input v-if="p.id" :id="`comite-nom-${i}`" :model-value="p.nom" readonly class="bg-gray-50" />
            <ChampMembre v-else :id="`comite-nom-${i}`" v-model="p.nom" sans-titre @choisi="personne => choisir(i, personne)" />
          </ChampFormulaire>
          <ChampFormulaire libelle="Grade" :pour="`comite-titre-${i}`" :erreur="erreurs[`${i}.titre`]">
            <Input :id="`comite-titre-${i}`" v-model="p.titre" placeholder="Pr, Dr..." list="titres-comite" maxlength="120" />
          </ChampFormulaire>
          <template v-if="proposition">
            <ChampFormulaire libelle="Établissement d'affectation" :pour="`comite-etablissement-${i}`" :erreur="erreurs[`${i}.etablissement`]">
              <Input :id="`comite-etablissement-${i}`" v-model="p.etablissement" maxlength="255" />
            </ChampFormulaire>
            <ChampFormulaire libelle="Adresse complète" :pour="`comite-adresse-${i}`" :erreur="erreurs[`${i}.adresse`]">
              <Input :id="`comite-adresse-${i}`" v-model="p.adresse" maxlength="255" />
            </ChampFormulaire>
            <div class="grid gap-4 sm:grid-cols-2">
              <ChampFormulaire libelle="Téléphone" :pour="`comite-telephone-${i}`" :erreur="erreurs[`${i}.telephone`]">
                <Input :id="`comite-telephone-${i}`" v-model="p.telephone" type="tel" placeholder="034 12 345 67" />
              </ChampFormulaire>
              <ChampFormulaire libelle="E-mail" :pour="`comite-email-${i}`" :erreur="erreurs[`${i}.email`]">
                <Input :id="`comite-email-${i}`" v-model="p.email" type="email" maxlength="190" />
              </ChampFormulaire>
            </div>
          </template>
        </fieldset>
      </form>
      <datalist id="titres-comite">
        <option value="Pr" /><option value="Dr" /><option value="Professeur Titulaire" /><option value="Maître de conférences" /><option value="Professeur" />
      </datalist>
      <p v-if="memeEquipe" class="text-sm text-sun-800">Toutes deux sont de l'équipe {{ doctorant.equipe }} : l'une au moins doit être extérieure au laboratoire du doctorant.</p>
      <DialogFooter>
        <Button v-if="places.every(remplie)" type="button" variant="ghost" class="sm:me-auto" @click="inverser"><ArrowLeftRight /> Inverser l'ordre</Button>
        <Button variant="outline" @click="ouvert = false">Annuler</Button>
        <Button type="submit" form="form-comite" :disabled="envoi"><Loader2 v-if="envoi" class="animate-spin" /> Enregistrer</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
