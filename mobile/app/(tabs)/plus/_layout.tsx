import { Stack } from 'expo-router';

import { useAppTheme } from '@/context/ThemeContext';
import { useLocale } from '@/context/LocaleContext';

export default function PlusLayout() {
  const { theme } = useAppTheme();
  const { t } = useLocale();

  return (
    <Stack screenOptions={{ headerStyle: { backgroundColor: theme.chrome }, headerTintColor: theme.onChrome }}>
      <Stack.Screen name="index" options={{ title: 'Plus' }} />
      <Stack.Screen name="synchronisation" options={{ title: 'Synchronisation' }} />

      <Stack.Screen name="enseignants/index" options={{ title: 'Enseignants' }} />
      <Stack.Screen name="enseignants/new" options={{ title: 'Nouvel enseignant' }} />
      <Stack.Screen name="enseignants/[id]/index" options={{ title: 'Enseignant' }} />
      <Stack.Screen name="enseignants/[id]/edit" options={{ title: 'Modifier' }} />

      <Stack.Screen name="timetable/index" options={{ title: 'Emploi du temps' }} />
      <Stack.Screen name="cartes/index" options={{ title: t('plus.cartes') }} />

      <Stack.Screen name="parents/index" options={{ title: "Parents d'élèves" }} />
      <Stack.Screen name="parents/new" options={{ title: 'Nouveau parent' }} />
      <Stack.Screen name="parents/[id]/edit" options={{ title: 'Modifier' }} />

      <Stack.Screen name="matieres/index" options={{ title: t('matieres.title') }} />

      <Stack.Screen name="evaluations/index" options={{ title: 'Évaluations' }} />
      <Stack.Screen name="evaluations/new" options={{ title: 'Nouvelle évaluation' }} />
      <Stack.Screen name="evaluations/saisie-rapide" options={{ title: 'Saisie rapide des notes' }} />
      <Stack.Screen name="evaluations/[id]/index" options={{ title: 'Notes' }} />
      <Stack.Screen name="evaluations/[id]/programme" options={{ title: 'Modifier la fiche' }} />

      <Stack.Screen name="emargements/index" options={{ title: 'Émargements' }} />
      <Stack.Screen name="emargements/new" options={{ title: 'Nouvel émargement' }} />

      <Stack.Screen name="presences/index" options={{ title: 'Présences' }} />
      <Stack.Screen name="presences/new" options={{ title: 'Nouvelle présence' }} />

      <Stack.Screen name="bulletins/index" options={{ title: t('bulletins.title') }} />
      <Stack.Screen name="bulletins/[idClasse]" options={{ title: t('eleves.title') }} />

      <Stack.Screen name="finances/index" options={{ title: t('finances.title') }} />
      <Stack.Screen name="finances/new" options={{ title: t('finances.nouveau_paiement') }} />
      <Stack.Screen name="finances/classe" options={{ title: t('finances.paiement_par_classe') }} />
      <Stack.Screen name="finances/caisse" options={{ title: t('finances.caisse_title') }} />
      <Stack.Screen name="finances/formules" options={{ title: 'Formules de paiement' }} />
      <Stack.Screen name="finances/formule-nouvelle" options={{ title: 'Nouvelle formule' }} />

      <Stack.Screen name="salaires/index" options={{ title: 'Salaires' }} />

      <Stack.Screen name="annonces/index" options={{ title: 'Annonces' }} />
      <Stack.Screen name="territoire/effectifs" options={{ title: 'Effectifs' }} />
      <Stack.Screen name="evaluations-communes/index" options={{ title: 'Évaluations communes' }} />
      <Stack.Screen name="evaluations-communes/territoire/index" options={{ title: 'Évaluations communes' }} />
      <Stack.Screen name="evaluations-communes/territoire/new" options={{ title: 'Nouvelle évaluation commune' }} />
      <Stack.Screen name="evaluations-communes/territoire/[id]" options={{ title: 'Évaluation commune' }} />
      <Stack.Screen name="territoire/annonces" options={{ title: 'Annonces du territoire' }} />
      <Stack.Screen name="annonces/new" options={{ title: 'Nouvelle annonce' }} />

      <Stack.Screen name="resultats-nationaux/index" options={{ title: 'Résultats nationaux' }} />

      <Stack.Screen name="appels-epreuves/new" options={{ title: "Nouvel appel d'épreuve" }} />
      <Stack.Screen name="billets-entree/index" options={{ title: "Billet d'entrée (retards)" }} />

      <Stack.Screen name="abonnement/index" options={{ title: 'Abonnement' }} />
      <Stack.Screen name="abonnement/offres" options={{ title: "Offres d'abonnement" }} />

      <Stack.Screen name="configuration/utilisateurs/index" options={{ title: 'Utilisateurs' }} />
      <Stack.Screen name="configuration/utilisateurs/new" options={{ title: 'Nouvel utilisateur' }} />
      <Stack.Screen name="configuration/utilisateurs/[id]/permissions" options={{ title: 'Permissions' }} />
      <Stack.Screen name="configuration/ecoles" options={{ title: 'Écoles' }} />
      <Stack.Screen name="configuration/annees" options={{ title: 'Années scolaires' }} />
      <Stack.Screen name="configuration/permissions" options={{ title: 'Permissions' }} />
      <Stack.Screen name="configuration/academies" options={{ title: 'Académies' }} />
      <Stack.Screen name="configuration/caps" options={{ title: 'CAP' }} />
      <Stack.Screen name="configuration/types-notes" options={{ title: 'Types de notes' }} />
      <Stack.Screen name="configuration/classes-officielles" options={{ title: 'Classes officielles' }} />
      <Stack.Screen name="configuration/filieres" options={{ title: 'Filières' }} />
      <Stack.Screen name="configuration/status-controles" options={{ title: 'Statuts de contrôle' }} />
    </Stack>
  );
}
