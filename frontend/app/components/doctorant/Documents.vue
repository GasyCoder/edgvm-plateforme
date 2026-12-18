<script setup lang="ts">
import { CalendarClock, CalendarDays, ClipboardList, Download, FolderDown, PenLine, Square, UsersRound } from '@lucide/vue'
import { Button } from '@/components/ui/button'
import type { DocumentEcole, DocumentsNiveau } from '~/types'

/**
 * « Documents » : sa fiche d'inscription en premier (la sienne, à son niveau), les pièces à fournir à côté, puis ce qui se télécharge,
 * les programmes des séances et la liste de son niveau.
 */
const props = defineProps<{ documents: DocumentEcole[], niveaux?: string[], niveau?: DocumentsNiveau }>()

const fiche = computed(() => props.niveau?.fiche ?? null)
const ouverte = computed(() => !!fiche.value?.url)

/* Les pièces de son niveau d'abord, puis les documents pour tous */
const groupes = computed(() => [
  { titre: `Pour votre inscription${props.niveaux?.length ? ` en ${props.niveaux.join(' et ')}` : ''}`, documents: props.documents.filter(d => d.niveaux.length) },
  { titre: 'Pour tous les doctorants', documents: props.documents.filter(d => !d.niveaux.length) },
].filter(g => g.documents.length))

const programmes = computed(() => {
  const tous = props.niveau?.programmes ?? []
  /* Les prochains d'abord, du plus proche au plus lointain ; puis les passés, du plus récent au plus ancien */
  return [...tous.filter(p => !p.passee), ...tous.filter(p => p.passee).reverse()]
})
const extension = (d: DocumentEcole) => d.nom_original.includes('.') ? d.nom_original.split('.').pop()!.toUpperCase() : ''
const format = (d: DocumentEcole) => ['DOC', 'DOCX'].includes(extension(d)) ? 'Word' : extension(d)
const vide = computed(() => !fiche.value && !props.documents.length && !programmes.value.length && !props.niveau?.liste)
</script>

<template>
  <AppVide v-if="vide" icone="documents" titre="Aucun document" texte="Votre fiche d'inscription et les documents de l'École s'afficheront ici." />
  <div v-else class="grid items-start gap-x-7 gap-y-7" :class="ouverte ? '@5xl/page:grid-cols-[minmax(0,1fr)_minmax(0,23rem)] @5xl/page:grid-rows-[auto_1fr]' : ''">
    <section v-if="fiche" class="carte-app @container overflow-hidden" aria-labelledby="titre-fiche">
      <div class="flex gap-4 p-4 @lg:gap-5 @lg:p-6">
        <AppFichier nom="fiche.pdf" :pale="!ouverte" class="@lg:h-16 @lg:w-14" />
        <div class="min-w-0 flex-1">
          <h2 id="titre-fiche" class="text-lg font-semibold leading-tight text-slate-900 @lg:text-xl">Ma fiche d'inscription</h2>
          <template v-if="ouverte">
            <p class="mt-1 text-[0.95rem] text-slate-700">{{ fiche.niveau_libelle }}, {{ fiche.annee }}</p>
            <p class="mt-1 text-[0.85rem] leading-snug text-slate-600">Déjà remplie avec votre dossier, prête à imprimer.</p>
          </template>
          <p v-else class="mt-1 text-[0.9rem] leading-snug text-slate-600">Elle s'affichera ici dès que l'École aura ouvert votre inscription{{ fiche.annee ? ` ${fiche.annee}` : '' }}.</p>
        </div>
      </div>
      <template v-if="ouverte">
        <div class="flex gap-2.5 px-4 pb-4 @lg:px-6 @lg:pb-6">
          <Button class="h-11 px-5 @max-lg:flex-1" as-child><a :href="fiche.url!" target="_blank" rel="noopener">Ouvrir ma fiche</a></Button>
          <Button variant="outline" class="h-11 bg-white px-5 @max-lg:flex-1" as-child><a :href="`${fiche.url}?telecharger=1`"><Download /> Télécharger</a></Button>
        </div>
        <div class="grid border-t border-gray-200 @2xl:grid-cols-2">
          <div class="flex gap-3 px-4 py-3.5 @lg:px-6">
            <PenLine class="mt-0.5 size-5 flex-none text-slate-500" :stroke-width="1.8" aria-hidden="true" />
            <div class="min-w-0">
              <p class="text-[0.85rem] text-slate-600">À compléter à la main</p>
              <p class="mt-0.5 text-[0.95rem] font-semibold leading-snug text-slate-900">{{ [...fiche.manques, 'Encadrement', 'Financement', 'Signatures'].join(', ') }}</p>
            </div>
          </div>
          <div class="flex gap-3 border-gray-200 px-4 py-3.5 @max-2xl:border-t @lg:px-6 @2xl:border-s">
            <CalendarClock class="mt-0.5 size-5 flex-none text-slate-500" :stroke-width="1.8" aria-hidden="true" />
            <div class="min-w-0">
              <p class="text-[0.85rem] text-slate-600">À déposer à la scolarité</p>
              <p class="mt-0.5 text-[0.95rem] font-semibold leading-snug text-slate-900">{{ fiche.date_limite ? `Avant le ${formaterDate(fiche.date_limite)}` : 'Avec les pièces à fournir' }}</p>
            </div>
          </div>
        </div>
      </template>
    </section>

    <aside v-if="ouverte" class="min-w-0 @5xl/page:row-span-2" aria-labelledby="titre-a-fournir">
      <h2 id="titre-a-fournir" class="titre-section"><ClipboardList aria-hidden="true" />Pièces à fournir <span class="font-normal text-slate-500">({{ fiche!.pieces.length }})</span></h2>
      <ul class="carte-app divide-y divide-gray-200 overflow-hidden">
        <li v-for="piece in fiche!.pieces" :key="piece" class="flex gap-3 px-4 py-2.5 text-[0.9rem] leading-snug text-slate-800">
          <Square class="mt-px size-[1.1rem] flex-none text-slate-400" :stroke-width="1.8" aria-hidden="true" />{{ piece }}
        </li>
      </ul>
    </aside>

    <div class="grid min-w-0 gap-7">
      <section v-if="groupes.length" aria-labelledby="titre-telecharger">
        <h2 id="titre-telecharger" class="titre-section"><FolderDown aria-hidden="true" />Documents à télécharger</h2>
        <div class="carte-app @container overflow-hidden">
          <template v-for="(groupe, g) in groupes" :key="groupe.titre">
            <h3 v-if="groupes.length > 1 || groupe.documents[0]!.niveaux.length" class="bandeau-app" :class="g ? 'border-t border-gray-200' : ''">{{ groupe.titre }}</h3>
            <ul class="divide-y divide-gray-200">
              <DoctorantDocumentLigne v-for="d in groupe.documents" :key="d.id" :titre="d.titre" :url="d.url" :affichable="d.affichable" telechargeable>
                <template #icone><AppFichier :nom="d.nom_original" :type="d.type_mime" /></template>
                <p v-if="d.description" class="mt-0.5">{{ d.description }}</p>
                <template #premiere><p>{{ format(d) }}, {{ formaterTaille(d.taille) }}</p></template>
              </DoctorantDocumentLigne>
            </ul>
          </template>
        </div>
      </section>

      <section v-if="programmes.length" aria-labelledby="titre-programmes">
        <h2 id="titre-programmes" class="titre-section"><CalendarDays aria-hidden="true" />Programmes des séances</h2>
        <ul class="carte-app @container divide-y divide-gray-200 overflow-hidden">
          <DoctorantDocumentLigne v-for="p in programmes" :key="p.id" :titre="p.titre" :url="p.url" affichable>
            <template #icone><AppIcone nom="seances" :date="p.date" class="size-11" :class="p.passee ? 'opacity-60' : ''" /></template>
            <p v-if="p.mon_heure" class="mt-0.5 font-semibold text-brand-800">Votre passage : {{ p.mon_heure }}</p>
            <p v-else-if="p.passee" class="mt-0.5">Séance passée</p>
            <template #premiere><p>{{ formaterJour(p.date) }}, <span class="tabular-nums">{{ p.heure_debut }} à {{ p.heure_fin }}</span></p><p>{{ p.lieu || 'Lieu à préciser' }}</p></template>
          </DoctorantDocumentLigne>
        </ul>
      </section>

      <section v-if="niveau?.liste" aria-labelledby="titre-liste">
        <h2 id="titre-liste" class="titre-section"><UsersRound aria-hidden="true" />Doctorants de mon niveau</h2>
        <ul class="carte-app @container overflow-hidden">
          <DoctorantDocumentLigne :titre="niveau.liste.titre" :url="niveau.liste.url" affichable>
            <template #icone><AppFichier nom="liste.pdf" /></template>
            <p class="mt-0.5">Équipe, thème et encadrants</p>
            <template #premiere><p>{{ niveau.liste.nombre }} {{ niveau.liste.nombre > 1 ? 'doctorants' : 'doctorant' }}</p></template>
          </DoctorantDocumentLigne>
        </ul>
      </section>
    </div>
  </div>
</template>
