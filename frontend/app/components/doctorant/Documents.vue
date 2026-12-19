<script setup lang="ts">
import { Archive, CalendarClock, CalendarDays, ClipboardList, ClipboardPen, Download, FilePen, FolderDown, FolderOpen, PenLine, Square, UsersRound } from '@lucide/vue'
import type { Component } from 'vue'
import { Button } from '@/components/ui/button'
import type { DocumentEcole, DocumentsNiveau } from '~/types'

/**
 * « Documents », en deux onglets. « En cours » : sa fiche d'inscription en premier (la sienne, à son niveau), les pièces à fournir à
 * côté, puis sa demande de dérogation, son formulaire du comité de suivi, ce qui se télécharge, les programmes des séances à venir et la liste de son niveau. « Archives » (« ?onglet=archives ») :
 * séances terminées et documents archivés par l'École.
 */
const props = defineProps<{ documents: DocumentEcole[], niveaux?: string[], niveau?: DocumentsNiveau }>()

const fiche = computed(() => props.niveau?.fiche ?? null)
const ouverte = computed(() => !!fiche.value?.url)

/* Les pièces de son niveau d'abord, puis les documents pour tous */
const enCours = computed(() => props.documents.filter(d => !d.archive_le))
const groupes = computed(() => [
  { titre: `Pour votre inscription${props.niveaux?.length ? ` en ${props.niveaux.join(' et ')}` : ''}`, documents: enCours.value.filter(d => d.niveaux.length) },
  { titre: 'Pour tous les doctorants', documents: enCours.value.filter(d => !d.niveaux.length) },
].filter(g => g.documents.length))

/* Séances à venir, de la plus proche à la plus lointaine ; terminées, de la plus récente à la plus ancienne */
const aVenir = computed(() => (props.niveau?.programmes ?? []).filter(p => !p.passee))
const terminees = computed(() => (props.niveau?.programmes ?? []).filter(p => p.passee).reverse())
const archives = computed(() => props.documents.filter(d => d.archive_le).sort((a, b) => b.archive_le!.localeCompare(a.archive_le!)))
const nombreArchives = computed(() => terminees.value.length + archives.value.length)
const vide = computed(() => !fiche.value && !enCours.value.length && !aVenir.value.length && !props.niveau?.liste && !props.niveau?.comite && !props.niveau?.derogation)

type Onglet = 'en_cours' | 'archives'
const route = useRoute()
const onglet = computed<Onglet>({
  get: () => route.query.onglet === 'archives' ? 'archives' : 'en_cours',
  set: valeur => navigateTo({ query: valeur === 'archives' ? { onglet: valeur } : {} }, { replace: true }),
})
const onglets = computed<Array<{ valeur: Onglet, libelle: string, icone: Component }>>(() => [
  { valeur: 'en_cours', libelle: 'En cours', icone: FolderOpen },
  { valeur: 'archives', libelle: nombreArchives.value ? `Archives (${nombreArchives.value})` : 'Archives', icone: Archive },
])
</script>

<template>
  <div>
    <AppSegments v-model="onglet" :options="onglets" libelle="Documents en cours ou archives" class="mb-5" />
    <DoctorantDocumentsArchives v-if="onglet === 'archives'" :programmes="terminees" :documents="archives" />
    <AppVide v-else-if="vide" icone="documents" titre="Aucun document en cours" texte="Les documents de l'École et les prochaines séances s'afficheront ici." />
    <div v-else class="grid items-start gap-x-7 gap-y-7" :class="ouverte ? '@5xl/page:grid-cols-[minmax(0,1fr)_minmax(0,23rem)] @5xl/page:grid-rows-[auto_1fr]' : ''">
      <section v-if="fiche" class="carte-app @container overflow-hidden" aria-labelledby="titre-fiche">
        <div class="flex gap-4 p-4 @lg:gap-5 @lg:p-6">
          <AppFichier nom="fiche.pdf" :pale="!ouverte" class="@lg:h-16 @lg:w-14" />
          <div class="min-w-0 flex-1">
            <h2 id="titre-fiche" class="text-lg font-semibold leading-tight text-slate-900 @lg:text-xl">Ma fiche d'inscription</h2>
            <template v-if="ouverte">
              <p class="mt-1 text-[0.95rem] text-slate-700">{{ fiche.niveau_libelle }}, {{ fiche.annee }}</p>
              <p class="mt-1 text-[0.85rem] leading-snug text-slate-600">{{ fiche.vierge ? 'Fiche vierge, à remplir dans Word ou à la main.' : 'Déjà remplie avec votre dossier, prête à imprimer.' }}</p>
            </template>
            <p v-else class="mt-1 text-[0.9rem] leading-snug text-slate-600">Elle s'affichera ici dès que l'École aura ouvert votre inscription{{ fiche.annee ? ` ${fiche.annee}` : '' }}.</p>
          </div>
        </div>
        <template v-if="ouverte">
          <div class="flex flex-wrap gap-2.5 px-4 pb-4 @lg:px-6 @lg:pb-6">
            <Button class="h-11 px-5 @max-lg:w-full" as-child><a :href="fiche.url!" target="_blank" rel="noopener">Ouvrir ma fiche</a></Button>
            <Button variant="outline" class="h-11 bg-white px-5 @max-lg:flex-1" as-child><a :href="`${fiche.url}?telecharger=1`"><Download /> PDF</a></Button>
            <Button variant="outline" class="h-11 bg-white px-5 @max-lg:flex-1" as-child><a :href="versionWord(fiche.url!)"><Download /> Word</a></Button>
          </div>
          <div class="grid border-t border-gray-200 @2xl:grid-cols-2">
            <div class="flex gap-3 px-4 py-3.5 @lg:px-6">
              <PenLine class="mt-0.5 size-5 flex-none text-slate-500" :stroke-width="1.8" aria-hidden="true" />
              <div class="min-w-0">
                <p class="text-[0.85rem] text-slate-600">À compléter</p>
                <p class="mt-0.5 text-[0.95rem] font-semibold leading-snug text-slate-900">{{ fiche.vierge ? 'Toute la fiche, puis les signatures' : [...fiche.manques, 'Encadrement', 'Financement', 'Signatures'].join(', ') }}</p>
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
        <section v-if="niveau?.derogation" aria-labelledby="titre-derogation">
          <h2 id="titre-derogation" class="titre-section"><FilePen aria-hidden="true" />Demande de dérogation</h2>
          <ul class="carte-app @container overflow-hidden">
            <DoctorantDocumentLigne titre="Ma demande de dérogation" :url="niveau.derogation.url" affichable>
              <template #icone><AppFichier nom="demande.pdf" /></template>
              <p class="mt-0.5">Motifs et durée à écrire, puis à signer avec votre directeur de thèse.</p>
              <Button variant="outline" size="sm" class="relative z-10 mt-2 bg-white" as-child><a :href="versionWord(niveau.derogation.url)"><AppFichier nom="demande.docx" class="!h-5 !w-4" /> Télécharger en Word</a></Button>
              <template #premiere><p>Année {{ niveau.derogation.annee }}</p><p>À déposer à la scolarité</p></template>
            </DoctorantDocumentLigne>
          </ul>
        </section>

        <section v-if="niveau?.comite" aria-labelledby="titre-comite">
          <h2 id="titre-comite" class="titre-section"><ClipboardPen aria-hidden="true" />Comité de suivi de thèse</h2>
          <ul class="carte-app @container overflow-hidden">
            <DoctorantDocumentLigne :titre="niveau.comite.titre" :url="niveau.comite.url" affichable>
              <template #icone><AppFichier nom="comite.pdf" /></template>
              <p class="mt-0.5">Rempli avec votre dossier. Avis, remarques et signatures à la main.</p>
              <Button variant="outline" size="sm" class="relative z-10 mt-2 bg-white" as-child><a :href="versionWord(niveau.comite.url)"><AppFichier nom="comite.docx" class="!h-5 !w-4" /> Télécharger en Word</a></Button>
              <template #premiere><p>{{ niveau.comite.moment }}</p><p>{{ niveau.comite.pages }} pages</p></template>
            </DoctorantDocumentLigne>
          </ul>
        </section>

        <section v-if="groupes.length" aria-labelledby="titre-telecharger">
          <h2 id="titre-telecharger" class="titre-section"><FolderDown aria-hidden="true" />Documents à télécharger</h2>
          <div class="carte-app @container overflow-hidden">
            <template v-for="(groupe, g) in groupes" :key="groupe.titre">
              <h3 v-if="groupes.length > 1 || groupe.documents[0]!.niveaux.length" class="bandeau-app" :class="g ? 'border-t border-gray-200' : ''">{{ groupe.titre }}</h3>
              <ul class="divide-y divide-gray-200">
                <DoctorantFichierLigne v-for="d in groupe.documents" :key="d.id" :document="d" />
              </ul>
            </template>
          </div>
        </section>

        <section v-if="aVenir.length" aria-labelledby="titre-programmes">
          <h2 id="titre-programmes" class="titre-section"><CalendarDays aria-hidden="true" />Séances à venir</h2>
          <ul class="carte-app @container divide-y divide-gray-200 overflow-hidden">
            <DoctorantProgrammeLigne v-for="p in aVenir" :key="p.id" :programme="p" />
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
  </div>
</template>
