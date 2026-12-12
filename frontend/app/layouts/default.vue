<script setup lang="ts">
import { ChevronLeft, ChevronsLeft, ChevronsRight, Menu, X } from '@lucide/vue'
import { useLocalStorage, usePreferredReducedMotion, useWindowScroll } from '@vueuse/core'

/*
 * Mise en page inspirée de DashWin : barre latérale blanche par sections (réductible sur grand écran),
 * en-tête fixe, contenu pleine largeur. Sur mobile : menu latéral par le hamburger et menu rapide en bas.
 */
const { liens, liensDuBas, estActif } = useNavigation()
const { anneeCourante } = useReferentiels()
const { application } = useApplication()
const { estSuperAdmin, estDoctorant } = useAuth()
/* Espace doctorant : pas de menu latéral, les cartes de l'accueil servent de menu (barre du bas sur mobile). */
const avecMenu = computed(() => !estDoctorant.value)
/* Maintenance : l'administration continue à travailler (avec un bandeau), les autres voient le message. */
const enMaintenance = computed(() => application.value.maintenance.active)
const route = useRoute()

const compact = useLocalStorage('edgvm-menu-compact', false)
const survol = ref(false)
const menuMobile = ref(false)
const replie = computed(() => compact.value && !survol.value)

/*
 * Menu réduit : il se déplie en survol, par-dessus le contenu. Juste après un clic sur « Réduire »,
 * la souris est encore sur le menu : on attend qu'elle en sorte avant de le redéplier au survol.
 */
const survolBloque = ref(false)
function basculerMenu() {
  compact.value = !compact.value
  survol.value = false
  survolBloque.value = compact.value
}
function entrer() {
  if (!survolBloque.value) survol.value = true
}
function sortir() {
  survol.value = false
  survolBloque.value = false
}
watch(() => route.fullPath, () => { menuMobile.value = false })

/*
 * Espace doctorant, comme une application de téléphone : barre du haut avec retour et titre (affiché quand
 * le grand titre de la page a défilé), barre flottante en bas, pages qui glissent. Habillage : espace-app.css.
 */
watchEffect(() => document.documentElement.classList.toggle('espace-app', !avecMenu.value))
onBeforeUnmount(() => document.documentElement.classList.remove('espace-app'))

const surAccueil = computed(() => route.path === '/')
const pageDuMenu = computed(() => liens.value.filter(l => l.vers !== '/' && (route.path === l.vers || route.path.startsWith(`${l.vers}/`))).sort((a, b) => b.vers.length - a.vers.length)[0])
const retour = computed(() => pageDuMenu.value && pageDuMenu.value.vers !== route.path
  ? { vers: pageDuMenu.value.vers, libelle: pageDuMenu.value.court ?? pageDuMenu.value.libelle }
  : { vers: '/', libelle: 'Accueil' })
const { y: defilement } = useWindowScroll()

const contenu = ref<HTMLElement | null>(null)
const mouvement = usePreferredReducedMotion()
const profondeur = (chemin: string) => chemin.split('/').filter(Boolean).length
watch(() => route.path, async (nouveau, ancien) => {
  if (avecMenu.value || mouvement.value === 'reduce') return
  await nextTick()
  const sens = profondeur(nouveau) < profondeur(ancien) ? -1 : 1
  contenu.value?.animate([{ opacity: 0, transform: `translateX(${sens * 18}px)` }, { opacity: 1, transform: 'none' }], { duration: 240, easing: 'cubic-bezier(0.32, 0.72, 0, 1)' })
})
</script>

<template>
  <div class="min-h-dvh bg-page">
    <!-- Fond assombri derrière le menu mobile -->
    <div v-if="avecMenu && menuMobile" class="fixed inset-0 z-40 bg-slate-900/40 xl:hidden" aria-hidden="true" @click="menuMobile = false" />

    <aside
      v-if="avecMenu"
      class="fixed inset-y-0 start-0 z-50 flex flex-col overflow-hidden border-e pt-[var(--haut-securise)] border-gray-200 bg-white transition-[transform,width] duration-300 xl:translate-x-0"
      :class="[menuMobile ? 'translate-x-0 shadow-xl' : '-translate-x-full', replie ? 'xl:w-[74px]' : 'w-72', compact && survol ? 'xl:shadow-xl' : '']"
      @mouseenter="entrer"
      @mouseleave="sortir"
    >
      <div class="flex h-16 flex-none items-center gap-3 border-b border-gray-200 px-5">
        <NuxtLink to="/" class="flex min-w-0 items-center gap-3">
          <img :src="application.logos.edgvm" alt="" class="size-9 flex-none object-contain">
          <span class="whitespace-nowrap leading-tight transition-opacity" :class="replie ? 'opacity-0' : ''">
            <span class="block text-lg font-extrabold tracking-tight text-brand-800">{{ application.nom }}</span>
            <span class="block text-[11px] text-slate-400">{{ application.sous_titre }}</span>
          </span>
        </NuxtLink>
        <button type="button" class="ms-auto rounded-full p-1.5 text-slate-500 hover:bg-gray-100 xl:hidden" aria-label="Fermer le menu" @click="menuMobile = false">
          <X class="size-5" />
        </button>
      </div>
      <div class="sans-barre flex-1 overflow-y-auto overflow-x-hidden">
        <NavigationLiens :compact="replie" @choisi="menuMobile = false" />
      </div>
      <button
        type="button"
        class="hidden h-12 flex-none items-center gap-3 border-t border-gray-200 px-6 text-sm text-slate-400 hover:text-brand-700 xl:flex"
        :aria-label="compact ? 'Garder le menu ouvert' : 'Réduire le menu'"
        :aria-pressed="compact"
        @click="basculerMenu"
      >
        <ChevronsRight v-if="compact" class="size-5 flex-none" />
        <ChevronsLeft v-else class="size-5 flex-none" />
        <span class="whitespace-nowrap transition-opacity" :class="replie ? 'opacity-0' : ''">{{ compact ? 'Garder le menu ouvert' : 'Réduire le menu' }}</span>
      </button>
    </aside>

    <div class="flex min-h-dvh flex-col transition-[padding] duration-300" :class="!avecMenu ? '' : compact ? 'xl:ps-[74px]' : 'xl:ps-72'">
      <header
        v-if="avecMenu"
        class="fixed inset-x-0 top-0 z-30 h-[calc(4rem+var(--haut-securise))] border-b border-gray-200 bg-white pt-[var(--haut-securise)] transition-[left] duration-300"
        :class="compact ? 'xl:left-[74px]' : 'xl:left-72'"
      >
        <div class="flex h-full items-center gap-3 px-3 sm:px-6">
          <button type="button" class="rounded-full p-2 text-slate-600 hover:bg-gray-100 xl:hidden" aria-label="Ouvrir le menu" @click="menuMobile = true">
            <Menu class="size-6" />
          </button>
          <NuxtLink to="/" class="flex items-center gap-2 xl:hidden">
            <img :src="application.logos.edgvm" alt="" class="size-8 object-contain">
            <span class="font-extrabold text-brand-800">{{ application.nom }}</span>
          </NuxtLink>
          <p v-if="anneeCourante" class="hidden items-center gap-2 text-sm text-slate-500 xl:flex">
            <span class="size-2 rounded-full bg-leaf-400" />
            Année universitaire <span class="font-semibold text-slate-700">{{ anneeCourante.libelle }}</span>
          </p>
          <div class="ms-auto flex items-center gap-1 sm:gap-3">
            <ClocheNotifications />
            <MenuUtilisateur />
          </div>
        </div>
      </header>

      <!-- Barre du haut de l'application (doctorant) -->
      <header
        v-else
        class="fixed inset-x-0 top-0 z-30 h-[calc(3.5rem+var(--haut-securise))] pt-[var(--haut-securise)] backdrop-blur-xl transition-[background-color,box-shadow] duration-200"
        :class="defilement > 8 ? 'bg-page/80 shadow-[0_1px_0_rgb(15_23_42/0.08)]' : 'bg-page/60'"
      >
        <div class="relative mx-auto flex h-full max-w-[90rem] items-center gap-2 px-3 sm:px-6">
          <NuxtLink v-if="surAccueil" to="/" data-guide="logo" class="flex items-center gap-2.5">
            <img :src="application.logos.edgvm" alt="" class="size-9 object-contain">
            <span class="text-lg font-extrabold tracking-tight text-brand-800">{{ application.nom }}</span>
          </NuxtLink>
          <NuxtLink v-else :to="retour.vers" class="-ms-1.5 inline-flex h-10 items-center rounded-full pe-3.5 ps-1 text-base font-semibold text-brand-700 transition-colors hover:bg-brand-50 active:bg-brand-100">
            <ChevronLeft class="size-6" :stroke-width="2.4" aria-hidden="true" /> {{ retour.libelle }}
          </NuxtLink>
          <p
            v-if="!surAccueil && pageDuMenu"
            class="pointer-events-none absolute left-1/2 max-w-[38%] -translate-x-1/2 truncate text-base font-bold text-slate-800 transition-opacity duration-200"
            :class="defilement > 56 ? 'opacity-100' : 'opacity-0'"
            aria-hidden="true"
          >{{ pageDuMenu.vers === route.path ? pageDuMenu.libelle : 'Séance' }}</p>
          <div class="ms-auto flex items-center gap-1.5 sm:gap-3">
            <span data-guide="notifications" class="rounded-full"><ClocheNotifications /></span>
            <MenuUtilisateur />
          </div>
        </div>
      </header>

      <main
        ref="contenu"
        class="flex-1 sm:px-6"
        :class="avecMenu
          ? 'px-3 pb-[calc(5.5rem+var(--bas-securise))] pt-[calc(5.5rem+var(--haut-securise))] sm:pt-[calc(6rem+var(--haut-securise))] xl:pb-8'
          : ['mx-auto w-full px-4 pb-[calc(7.5rem+var(--bas-securise))] pt-[calc(4.5rem+var(--haut-securise))] sm:pt-[calc(5.5rem+var(--haut-securise))] xl:pb-12', surAccueil ? 'max-w-[90rem]' : 'max-w-5xl']"
      >
        <EcranMaintenance v-if="enMaintenance && !estSuperAdmin" />
        <template v-else>
          <div v-if="enMaintenance" class="mb-5 flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border border-sun-300 bg-sun-50 px-4 py-3 text-sm text-sun-700" role="status">
            <span class="font-semibold">Maintenance en cours :</span> seule l'administration a accès à la plateforme.
            <NuxtLink to="/parametres?onglet=application" class="font-semibold underline underline-offset-2">Désactiver</NuxtLink>
          </div>
          <slot />
        </template>
      </main>

      <footer v-if="avecMenu" class="hidden border-t border-gray-200 bg-white text-sm text-slate-400 xl:block">
        <div class="flex justify-between px-6 py-4">
          <p>© {{ new Date().getFullYear() }} {{ application.nom }}, {{ application.universite }}</p>
          <p>{{ application.ecole }}</p>
        </div>
      </footer>
    </div>

    <!-- Menu rapide en bas (mobile et tablette) -->
    <nav v-if="avecMenu" class="fixed inset-x-0 bottom-0 z-30 border-t border-gray-200 bg-white pb-[var(--bas-securise)] xl:hidden" aria-label="Menu rapide">
      <ul class="grid" :style="{ gridTemplateColumns: `repeat(${liensDuBas.length}, minmax(0, 1fr))` }">
        <li v-for="lien in liensDuBas" :key="lien.libelle">
          <NuxtLink
            :to="lien.vers"
            class="flex h-16 flex-col items-center justify-center gap-1 text-xs font-semibold"
            :class="estActif(lien.vers) ? 'text-brand-700' : 'text-slate-400'"
          >
            <span class="flex h-7 w-12 items-center justify-center rounded-full" :class="estActif(lien.vers) ? 'bg-brand-50' : ''">
              <component :is="lien.icone" class="size-5" />
            </span>
            {{ lien.court ?? lien.libelle }}
          </NuxtLink>
        </li>
      </ul>
    </nav>

    <!-- Barre flottante de l'application (doctorant, mobile et tablette) -->
    <nav v-else class="pointer-events-none fixed inset-x-0 bottom-0 z-30 px-3 pb-[calc(0.75rem+var(--bas-securise))] xl:hidden" aria-label="Menu rapide">
      <ul data-guide="menu-bas" class="pointer-events-auto mx-auto grid max-w-lg rounded-full bg-white/95 p-1.5 shadow-[0_0_0_1px_rgb(15_23_42/0.06),0_14px_34px_-10px_rgb(15_23_42/0.38)] backdrop-blur-xl dark:bg-[#222a27] dark:shadow-[0_0_0_1px_rgb(255_255_255/0.1),0_14px_34px_-10px_rgb(0_0_0/0.8)]" :style="{ gridTemplateColumns: `repeat(${liensDuBas.length}, minmax(0, 1fr))` }">
        <li v-for="lien in liensDuBas" :key="lien.libelle">
          <NuxtLink
            :to="lien.vers"
            :aria-current="estActif(lien.vers) ? 'page' : undefined"
            class="flex h-13 flex-col items-center justify-center gap-0.5 rounded-full text-[0.68rem] font-semibold transition active:scale-95"
            :class="estActif(lien.vers) ? 'bg-brand-100/80 text-brand-800' : 'text-slate-500'"
          >
            <component :is="lien.icone" class="size-[1.35rem]" :class="estActif(lien.vers) ? 'fill-brand-300/60' : ''" :stroke-width="estActif(lien.vers) ? 2.2 : 1.9" aria-hidden="true" />
            {{ lien.court ?? lien.libelle }}
          </NuxtLink>
        </li>
      </ul>
    </nav>
  </div>
</template>
