import { useEffect, useState } from 'react';
import { router } from 'expo-router';
import { ScrollView, StyleSheet } from 'react-native';
import { ActivityIndicator, Text, TextInput } from 'react-native-paper';

import DateField from '@/components/DateField';
import OfflineBanner from '@/components/OfflineBanner';
import requiredLabel from '@/components/RequiredLabel';
import SelectField from '@/components/SelectField';
import SubmitButton from '@/components/SubmitButton';
import SuccessSnackbar from '@/components/SuccessSnackbar';
import { useOffline } from '@/context/OfflineContext';
import { api, apiErrorMessage } from '@/lib/api';
import { getCached, setCached } from '@/lib/offlineCache';
import { useApiGet } from '@/lib/useApi';
import { AnneeScolaire, Classe, Trimestre } from '@/types/api';
import { normaliserHeure } from '@/lib/heure';

interface Note {
  id_note: number;
  typeNote: string;
  codeNote: string;
}

interface EvaluationContext {
  classes: Classe[];
  annees: AnneeScolaire[];
  notes: Note[];
  trimestres: Trimestre[];
  // Administrateur / gestionnaire : l'évaluation est programmée au nom d'un enseignant.
  choisirEnseignant?: boolean;
  enseignants?: { id_enseignant: number; nom_prenom_enseignant: string }[];
}

interface MatiereClasse {
  id_matiere: number;
  nom_matiere: string;
  id_enseignant?: number | null;
}

export default function NewEvaluationScreen() {
  const { isOnline, enqueueAction } = useOffline();
  const { data: context, error: contextError } = useApiGet<EvaluationContext>('/evaluations', [], { cacheKey: 'evaluations-context' });

  const [idClasse, setIdClasse] = useState<number | null>(null);
  const [idMatiere, setIdMatiere] = useState<number | null>(null);
  const [matieres, setMatieres] = useState<MatiereClasse[]>([]);
  const [idEnseignant, setIdEnseignant] = useState<number | null>(null);
  const [idAnnee, setIdAnnee] = useState<number | null>(null);
  const [idTrimestre, setIdTrimestre] = useState<number | null>(null);
  const [mois, setMois] = useState<number | null>(null);
  const [idNote, setIdNote] = useState<number | null>(null);
  const [libeller, setLibeller] = useState('');
  const [dateEvaluation, setDateEvaluation] = useState<string | null>(null);
  const [heureDebut, setHeureDebut] = useState('');
  const [heureFin, setHeureFin] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [successVisible, setSuccessVisible] = useState(false);
  const [successMessage, setSuccessMessage] = useState('Évaluation créée avec succès.');

  useEffect(() => {
    if (!idClasse) {
      setMatieres([]);
      return;
    }
    const cacheKey = `evaluations-matieres-${idClasse}`;
    api
      .get<{ matiere: MatiereClasse[] }>(`/evaluations/classes/${idClasse}/matieres`)
      .then(({ data }) => {
        setMatieres(data.matiere);
        setCached(cacheKey, data.matiere);
      })
      .catch(async () => {
        const cached = await getCached<MatiereClasse[]>(cacheKey);
        setMatieres(cached ?? []);
      });
  }, [idClasse]);

  // L'enseignant de la matière dans la classe est proposé ; il reste modifiable.
  useEffect(() => {
    const matiere = matieres.find((m) => m.id_matiere === idMatiere);
    setIdEnseignant(matiere?.id_enseignant ?? null);
  }, [idMatiere, matieres]);

  const isValid = idClasse && idMatiere && idAnnee && idNote && libeller.trim() && dateEvaluation && heureDebut && heureFin;

  async function handleSubmit() {
    if (!isValid) {
      setError('Veuillez remplir tous les champs obligatoires.');
      return;
    }
    setError(null);
    setIsSubmitting(true);
    const payload = {
      id_classe: idClasse,
      id_matiere: idMatiere,
      id_annee_scolaire: idAnnee,
      id_trimestre: idTrimestre,
      mois,
      id_note: idNote,
      libeller: libeller.trim(),
      date_evaluation: dateEvaluation,
      heure_debut: normaliserHeure(heureDebut),
      heure_fin: normaliserHeure(heureFin),
      ...(context?.choisirEnseignant && idEnseignant ? { id_enseignant: idEnseignant } : {}),
    };
    try {
      if (!isOnline) {
        const classeLabel = context?.classes.find((c) => c.id_classe === idClasse)?.nom_classe ?? '';
        await enqueueAction({
          kind: 'evaluation',
          label: `${libeller.trim()} · ${classeLabel}`,
          endpoint: '/evaluations',
          method: 'post',
          payload,
        });
        setSuccessMessage('Évaluation mise en attente, sera synchronisée au retour du réseau.');
        setSuccessVisible(true);
        setTimeout(() => router.back(), 900);
        return;
      }
      await api.post('/evaluations', payload);
      setSuccessMessage('Évaluation créée avec succès.');
      setSuccessVisible(true);
      setTimeout(() => router.back(), 900);
    } catch (err) {
      setError(apiErrorMessage(err, 'Impossible de créer cette évaluation.'));
    } finally {
      setIsSubmitting(false);
    }
  }

  if (!context) {
    return contextError ? (
      <Text style={styles.error}>{contextError}</Text>
    ) : (
      <ActivityIndicator style={styles.spinner} size="large" />
    );
  }

  const classeOptions = context.classes.map((c) => ({ value: c.id_classe, label: c.nom_classe }));
  const matiereOptions = matieres.map((m) => ({ value: m.id_matiere, label: m.nom_matiere }));
  const anneeOptions = context.annees.map((a) => ({ value: a.id_anneeScolaire, label: a.annee }));
  const trimestreOptions = context.trimestres.map((t) => ({ value: t.id_trimestre, label: `Trimestre ${t.id_trimestre}` }));
  const noteOptions = context.notes.map((n) => ({ value: n.id_note, label: `${n.typeNote} (${n.codeNote})` }));

  return (
    <ScrollView contentContainerStyle={styles.content}>
      <OfflineBanner />
      <SelectField label={requiredLabel('Classe')} value={idClasse} options={classeOptions} onChange={(v) => setIdClasse(v as number)} />
      <SelectField label={requiredLabel('Matière')} value={idMatiere} options={matiereOptions} onChange={(v) => setIdMatiere(v as number)} disabled={!idClasse} />
      {context.choisirEnseignant ? (
        <SelectField
          label="Enseignant (proposé d'après la matière)"
          value={idEnseignant}
          options={(context.enseignants ?? []).map((e) => ({ value: e.id_enseignant, label: e.nom_prenom_enseignant }))}
          onChange={(v) => setIdEnseignant(v as number)}
        />
      ) : null}
      <SelectField label={requiredLabel('Année scolaire')} value={idAnnee} options={anneeOptions} onChange={(v) => setIdAnnee(v as number)} />
      <SelectField label="Trimestre (ou mois ci-dessous)" value={idTrimestre} options={trimestreOptions} onChange={(v) => setIdTrimestre(v as number)} />
      <TextInput
        mode="outlined"
        label="Mois (1-12)"
        keyboardType="numeric"
        value={mois != null ? String(mois) : ''}
        onChangeText={(v) => setMois(v ? Number(v) : null)}
        style={styles.input}
      />
      <SelectField label={requiredLabel('Type de note')} value={idNote} options={noteOptions} onChange={(v) => setIdNote(v as number)} />
      <TextInput mode="outlined" label={requiredLabel('Libellé')} value={libeller} onChangeText={setLibeller} style={styles.input} />
      <DateField label={requiredLabel("Date de l'évaluation")} value={dateEvaluation} onChange={setDateEvaluation} />
      <TextInput mode="outlined" label={requiredLabel('Heure de début (HH:MM)')} value={heureDebut} onChangeText={setHeureDebut} onBlur={() => setHeureDebut(normaliserHeure(heureDebut))} keyboardType="numbers-and-punctuation" placeholder="08:00" style={styles.input} />
      <TextInput mode="outlined" label={requiredLabel('Heure de fin (HH:MM)')} value={heureFin} onChangeText={setHeureFin} onBlur={() => setHeureFin(normaliserHeure(heureFin))} keyboardType="numbers-and-punctuation" placeholder="09:00" style={styles.input} />

      {error ? <Text style={styles.error}>{error}</Text> : null}

      <SubmitButton label="Créer l'évaluation" onPress={handleSubmit} loading={isSubmitting} />

      <SuccessSnackbar visible={successVisible} message={successMessage} onDismiss={() => setSuccessVisible(false)} />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  content: { padding: 20 },
  input: { marginBottom: 12 },
  spinner: { marginTop: 40 },
  error: { color: '#d33', marginBottom: 12 },
});
