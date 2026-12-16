/** Attente après la dernière frappe, pour ce qui est tapé sans quitter le champ */
const REPOS = 2500
/** En quittant la page, on n'attend pas sans fin une liaison figée */
const ATTENTE_DEPART = 8000

const texte = (valeur: unknown) => String(valeur ?? '')

/**
 * Enregistrement automatique d'un formulaire de modification : seuls les champs changés sont envoyés, un envoi à la fois.
 * Une valeur refusée garde son message sous le champ et n'empêche pas d'enregistrer les autres ; un envoi en échec
 * (liaison coupée) est refait au retour de la connexion ou au champ suivant.
 * « delicats » : champs enregistrés seulement quand on les quitte, jamais à moitié tapés (e-mail, numéro).
 */
export function useEnregistrementAuto(options: {
  actif: () => boolean
  valeurs: () => Record<string, unknown>
  envoyer: (champs: Record<string, unknown>) => Promise<unknown>
  delicats?: string[]
}) {
  const initiales = { ...options.valeurs() }
  const enregistrees = ref<Record<string, unknown>>({ ...initiales })
  const refusees = ref<Record<string, { valeur: string, message: string }>>({})
  const enCours = ref(false)
  const echec = ref('')
  const dejaEnregistre = ref(false)

  const changes = (valeurs: Record<string, unknown>) => Object.keys(valeurs).filter(champ => texte(valeurs[champ]) !== texte(enregistrees.value[champ]))
  const nonEnregistre = computed(() => options.actif() && changes(options.valeurs()).length > 0)
  const different = computed(() => Object.keys(initiales).some(champ => texte(initiales[champ]) !== texte(enregistrees.value[champ])))
  const erreurs = computed<Record<string, string>>(() => Object.fromEntries(Object.entries(refusees.value).map(([champ, refus]) => [champ, refus.message])))

  let attente: Record<string, unknown> | null = null
  let travail: Promise<void> | null = null

  async function vider() {
    enCours.value = true
    while (attente) {
      const valeurs: Record<string, unknown> = attente
      attente = null
      const champs = Object.fromEntries(changes(valeurs).filter(champ => refusees.value[champ]?.valeur !== texte(valeurs[champ])).map(champ => [champ, valeurs[champ]]))
      if (!Object.keys(champs).length) continue
      try {
        await options.envoyer(champs)
        Object.assign(enregistrees.value, champs)
        echec.value = ''
        dejaEnregistre.value = true
      }
      catch (e) {
        const refus = Object.entries(erreursDeValidation(e)).filter(([champ]) => champ in champs)
        if (refus.length) {
          for (const [champ, message] of refus) refusees.value[champ] = { valeur: texte(champs[champ]), message }
          /* Les autres champs repartent sans ceux qui sont refusés */
          attente ??= valeurs
        }
        else {
          echec.value = messageErreur(e)
          attente = null
        }
      }
    }
    enCours.value = false
  }

  /** Enregistre ce qui a changé ; pendant un envoi, la demande suivante attend son tour. */
  function enregistrer(sauf: string[] = []): Promise<void> {
    if (!options.actif()) return Promise.resolve()
    attente = Object.fromEntries(Object.entries(options.valeurs()).filter(([champ]) => !sauf.includes(champ)))
    travail ??= vider().finally(() => { travail = null })
    return travail
  }

  let minuterie: ReturnType<typeof setTimeout> | undefined
  watch(options.valeurs, (valeurs) => {
    if (!options.actif()) return
    /* Le message d'un refus disparaît dès que la valeur change */
    for (const [champ, refus] of Object.entries(refusees.value)) {
      if (texte(valeurs[champ]) !== refus.valeur) Reflect.deleteProperty(refusees.value, champ)
    }
    clearTimeout(minuterie)
    minuterie = setTimeout(() => enregistrer(options.delicats), REPOS)
  }, { deep: true })

  const cache = () => { if (document.visibilityState === 'hidden') enregistrer() }
  const retourLiaison = () => { if (echec.value) enregistrer() }
  const fermeture = (evenement: BeforeUnloadEvent) => {
    if (!nonEnregistre.value) return
    enregistrer()
    evenement.preventDefault()
  }
  onMounted(() => {
    document.addEventListener('visibilitychange', cache)
    window.addEventListener('online', retourLiaison)
    window.addEventListener('beforeunload', fermeture)
  })
  onBeforeUnmount(() => {
    clearTimeout(minuterie)
    document.removeEventListener('visibilitychange', cache)
    window.removeEventListener('online', retourLiaison)
    window.removeEventListener('beforeunload', fermeture)
  })

  /** Avant de changer de page : enregistre le reste, et prévient si quelque chose n'a pas pu l'être. */
  onBeforeRouteLeave(async (vers) => {
    if (!options.actif() || vers.path === '/connexion' || !nonEnregistre.value) return true
    await Promise.race([enregistrer(), new Promise(resolve => setTimeout(resolve, ATTENTE_DEPART))])
    return !nonEnregistre.value || window.confirm("Une modification n'a pas pu être enregistrée. Quitter quand même ?")
  })

  return { enregistrer, erreurs, enCours: readonly(enCours), echec: readonly(echec), dejaEnregistre: readonly(dejaEnregistre), nonEnregistre, different }
}
