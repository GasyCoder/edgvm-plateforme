<script setup lang="ts">
import { CalendarCheck, Check, FolderOpen, Gavel, Mail, MoreHorizontal, Pencil, Phone, Presentation, Trash2, UserCheck } from '@lucide/vue'
import type { Component } from 'vue'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import type { Doctorant } from '~/types'

/**
 * Fiche d'un candidat (administration et membres d'équipe) : résumé avec les quatre étapes de la candidature,
 * présentations du projet et prochaine action (CarteCandidature), projet de thèse, identité et contact.
 */
const props = defineProps<{ doctorant: Doctorant }>()
const emit = defineEmits<{ change: [] }>()
const { estSuperAdmin } = useAuth()
const suppression = ref(false)

const candidature = computed(() => props.doctorant.candidature)
/* Présentation la plus récente (l'API les donne de la plus récente à la plus ancienne) */
const derniere = computed(() => candidature.value?.presentations?.[0] ?? null)
const passee = (date: string) => new Date(date).getTime() <= Date.now()

/* État en une pastille, à côté du nom */
const etat = computed(() => {
  const decision = derniere.value?.decision ?? candidature.value?.decision
  return ({
    admis: { libelle: 'Admis par le jury', classe: 'bg-leaf-50 text-leaf-600' },
    ajourne: { libelle: 'Ajourné', classe: 'bg-sun-100 text-sun-800' },
    non_admis: { libelle: 'Non admis', classe: 'bg-red-50 text-destructive' },
  } as Record<string, { libelle: string, classe: string }>)[decision ?? '']
    ?? (derniere.value ? { libelle: 'Présentation programmée', classe: 'bg-brand-50 text-brand-700' } : { libelle: 'À programmer', classe: 'bg-sun-100 text-sun-800' })
})

/* Les quatre étapes : faite, en cours (la première non faite) ou à venir */
interface Etape { titre: string, valeur: string, icone: Component, faite: boolean, ton?: 'attention' | 'alerte' }
const etapes = computed<Etape[]>(() => {
  const c = candidature.value
  const p = derniere.value
  const decision = p?.decision ?? null
  return [
    { titre: 'Candidature', valeur: c?.depose_le ? `Reçue le ${formaterDate(c.depose_le)}` : 'Enregistrée', icone: FolderOpen, faite: true },
    { titre: 'Présentation du projet', valeur: p ? formaterDateHeure(p.date) : 'À programmer', icone: Presentation, faite: !!p && (passee(p.date) || !!decision) },
    { titre: 'Décision du jury', valeur: p?.decision_libelle ?? 'Après la présentation', icone: Gavel, faite: !!decision, ton: decision === 'ajourne' ? 'attention' : decision === 'non_admis' ? 'alerte' : undefined },
    { titre: 'Admission en D1', valeur: decision === 'admis' ? 'À prononcer' : decision === 'non_admis' ? 'Non' : decision === 'ajourne' ? 'Après une nouvelle présentation' : 'Si le jury l\'admet', icone: UserCheck, faite: false },
  ]
})
const enCours = computed(() => etapes.value.findIndex(e => !e.faite))

const identite = computed(() => {
  const d = props.doctorant
  return [
    ['Genre', d.genre === 'F' ? 'Féminin' : d.genre === 'M' ? 'Masculin' : ''],
    ['Naissance', [formaterDate(d.date_naissance), d.lieu_naissance].filter(Boolean).join(' à ')],
    ['Nationalité', d.nationalite],
    ["Pièce d'identité", d.numero_piece],
    ['Baccalauréat', [d.bac_serie && `Série ${d.bac_serie}`, d.bac_annee && String(d.bac_annee)].filter(Boolean).join(', ')],
    ['Diplôme', d.diplome],
    ['Université de délivrance', d.universite_diplome],
    ['Adresse', d.adresse],
  ].filter(([, valeur]) => valeur) as [string, string][]
})
const encadrement = computed(() => ([
  ['Directeur de thèse', props.doctorant.directeur_these || 'Non renseigné'],
  ['Co-directeur', props.doctorant.co_directeur],
  ['Co-encadrant', props.doctorant.co_encadrant],
] as [string, string | null][]).filter(([, v]) => v) as [string, string][])
</script>

<template>
  <div class="@container/fiche grid gap-6">
    <!-- Résumé : identité, état, actions, puis les étapes -->
    <section class="carte-app overflow-hidden">
      <div class="flex flex-col gap-4 p-5 @3xl/fiche:flex-row @3xl/fiche:items-center @3xl/fiche:px-6">
        <div class="flex min-w-0 flex-1 items-center gap-4">
          <img v-if="doctorant.photo_url" :src="doctorant.photo_url" :alt="`Photo de ${doctorant.nom_complet}`" class="size-16 flex-none rounded-full border border-gray-200 object-cover object-top">
          <span v-else class="flex size-16 flex-none items-center justify-center rounded-full text-lg font-semibold text-white" :class="couleurAvatar(doctorant.nom_complet)">{{ initiales(doctorant.nom_complet) }}</span>
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
              <h1 class="text-xl font-bold leading-tight text-brand-900 @3xl/fiche:text-2xl">{{ doctorant.nom_complet }}</h1>
              <span class="rounded px-2 py-0.5 text-xs font-semibold" :class="etat.classe" role="status">{{ etat.libelle }}</span>
            </div>
            <p class="mt-1 text-sm text-slate-500">
              Candidat<template v-if="doctorant.matricule">, n° {{ doctorant.matricule }}</template><template v-if="doctorant.reference_dossier">, dossier {{ doctorant.reference_dossier }}</template><template v-if="doctorant.equipe">, {{ doctorant.equipe.sigle }}</template>
            </p>
          </div>
        </div>
        <div v-if="doctorant.peut.modifier" class="flex flex-wrap gap-2">
          <Button variant="outline" as-child>
            <NuxtLink :to="cheminDossier(doctorant, '/modifier')"><Pencil /> Modifier</NuxtLink>
          </Button>
          <Button v-if="estSuperAdmin && doctorant.email" variant="outline" as-child>
            <NuxtLink :to="{ path: '/messages/ecrire', query: { doctorant: doctorant.id } }"><Mail /> E-mail</NuxtLink>
          </Button>
          <DropdownMenu v-if="estSuperAdmin">
            <DropdownMenuTrigger as-child><Button variant="outline" size="icon" aria-label="Autres actions"><MoreHorizontal /></Button></DropdownMenuTrigger>
            <DropdownMenuContent align="end">
              <DropdownMenuItem class="text-destructive" @select="suppression = true"><Trash2 /> Supprimer le candidat</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </div>

      <ol class="grid border-t border-gray-200 bg-gray-50/60 @max-3xl/fiche:divide-y @3xl/fiche:grid-cols-4 @3xl/fiche:divide-x divide-gray-200" aria-label="Étapes de la candidature">
        <li v-for="(e, i) in etapes" :key="e.titre" class="flex min-w-0 items-start gap-3 px-5 py-3.5" :class="[i === enCours ? 'bg-white' : '', e.ton ? `bord-gauche etat-${e.ton}` : '']" :aria-current="i === enCours ? 'step' : undefined">
          <span
            class="flex size-7 flex-none items-center justify-center rounded-full text-[0.8rem] font-semibold"
            :class="e.faite ? 'bg-brand-700 text-white' : i === enCours ? 'border-2 border-brand-600 bg-white text-brand-700' : 'border border-gray-300 bg-white text-slate-400'"
            aria-hidden="true"
          >
            <Check v-if="e.faite" class="size-4" :stroke-width="3" /><template v-else>{{ i + 1 }}</template>
          </span>
          <div class="min-w-0">
            <p class="text-[0.8rem]" :class="i === enCours ? 'font-semibold text-brand-800' : 'text-slate-500'">{{ e.titre }}</p>
            <p class="text-sm font-semibold leading-snug" :class="e.faite || i === enCours ? 'text-slate-800' : 'text-slate-400'">{{ e.valeur }}</p>
          </div>
        </li>
      </ol>
    </section>

    <AnomaliesDossier v-if="estSuperAdmin" :doctorant-id="doctorant.id" @change="emit('change')" />

    <div class="grid gap-6 @4xl/fiche:grid-cols-3">
      <div class="grid content-start gap-6 @4xl/fiche:col-span-2">
        <CarteCandidature :doctorant="doctorant" @admis="emit('change')" @change="emit('change')" />

        <section class="carte-app overflow-hidden" aria-labelledby="titre-projet">
          <h2 id="titre-projet" class="border-b border-gray-200 px-5 py-3.5 font-bold text-slate-700">Projet de thèse</h2>
          <div class="grid gap-4 p-5">
            <p class="text-base font-semibold leading-snug text-slate-900" :class="doctorant.sujet_these ? '' : 'font-normal text-slate-400'">{{ doctorant.sujet_these || 'Sujet non renseigné' }}</p>
            <dl class="grid gap-x-6 gap-y-3 text-sm @2xl/fiche:grid-cols-2">
              <div class="@2xl/fiche:col-span-2">
                <dt class="text-slate-500">Équipe d'accueil</dt>
                <dd class="font-medium text-slate-800">{{ doctorant.equipe ? `${doctorant.equipe.sigle}, ${doctorant.equipe.nom}` : 'Non renseignée' }}</dd>
              </div>
              <div v-for="[libelle, valeur] in encadrement" :key="libelle">
                <dt class="text-slate-500">{{ libelle }}</dt>
                <dd class="font-medium text-slate-800">{{ valeur }}</dd>
              </div>
            </dl>
          </div>
        </section>

        <PiecesJointes :doctorant-id="doctorant.id" :peut-ajouter="estSuperAdmin" />
      </div>

      <div class="grid content-start gap-6">
        <section class="carte-app overflow-hidden" aria-labelledby="titre-identite">
          <h2 id="titre-identite" class="border-b border-gray-200 px-5 py-3.5 font-bold text-slate-700">Identité et contact</h2>
          <div class="grid gap-2 border-b border-gray-200 px-5 py-4 text-sm">
            <a v-if="doctorant.email" :href="`mailto:${doctorant.email}`" class="flex items-center gap-2 break-all text-slate-800 hover:text-brand-700 hover:underline"><Mail class="size-4 flex-none text-slate-400" />{{ doctorant.email }}</a>
            <a v-if="doctorant.telephone" :href="`tel:${doctorant.telephone}`" class="flex items-center gap-2 text-slate-800 hover:text-brand-700 hover:underline"><Phone class="size-4 flex-none text-slate-400" />{{ doctorant.telephone }}</a>
            <p v-if="!doctorant.email && !doctorant.telephone" class="text-sun-700">Ni e-mail ni téléphone : il ne pourra pas recevoir la décision.</p>
          </div>
          <dl v-if="identite.length" class="divide-y divide-gray-100 text-sm">
            <div v-for="[libelle, valeur] in identite" :key="libelle" class="grid grid-cols-[8.5rem_minmax(0,1fr)] gap-3 px-5 py-2.5">
              <dt class="text-slate-500">{{ libelle }}</dt>
              <dd class="font-medium text-slate-800">{{ valeur }}</dd>
            </div>
          </dl>
        </section>

        <section v-if="doctorant.observation && estSuperAdmin" class="carte-app px-5 py-4 text-sm" aria-label="Observation">
          <p class="mb-1 font-semibold text-slate-700">Observation</p>
          <p class="whitespace-pre-line text-slate-600">{{ doctorant.observation }}</p>
        </section>

        <p v-if="estSuperAdmin" class="flex gap-2 px-1 text-xs text-slate-500">
          <CalendarCheck class="size-4 flex-none" aria-hidden="true" />
          Pas d'accès à la plateforme avant l'admission : le lien d'accès part avec l'e-mail d'admission.
        </p>
      </div>
    </div>

    <DialogueSuppressionCandidats v-if="estSuperAdmin" v-model:open="suppression" :candidats="[{ id: doctorant.id, nom_complet: doctorant.nom_complet }]" @supprime="navigateTo('/candidats')" />
  </div>
</template>
