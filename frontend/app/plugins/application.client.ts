/**
 * Au démarrage : réglages publics (nom, logos, maintenance, apparence), puis thème et couleur appliqués
 * et tenus à jour (choix de l'administration, choix personnel, préférence du système).
 */
export default defineNuxtPlugin(async () => {
  const { application, demarrer, appliquer, estSombre } = useApplication()
  await demarrer()
  appliquer()
  /* Le compte ouvert est retenu pour que la prochaine ouverture s'affiche sans attendre (useAuth, « reprendre ») */
  watch(useAuth().utilisateur, (compte) => { if (compte) retenirCompte(compte) }, { deep: true })
  watch([estSombre, () => application.value.apparence], appliquer, { deep: true })

  useHead({
    titleTemplate: titre => titre ? `${titre}, ${application.value.nom}` : `Plateforme ${application.value.nom}`,
    link: [{ rel: 'icon', href: application.value.logos.edgvm }],
  })
})
