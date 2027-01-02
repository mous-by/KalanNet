import { useEffect, useMemo, useState } from 'react';
import { router, useLocalSearchParams } from 'expo-router';
import { Alert, ScrollView, StyleSheet, View } from 'react-native';
import { ActivityIndicator, Button, Text, TextInput } from 'react-native-paper';

import OfflineBanner from '@/components/OfflineBanner';
import SuccessSnackbar from '@/components/SuccessSnackbar';
import { useAuth } from '@/context/AuthContext';
import { useOffline } from '@/context/OfflineContext';
import { api, apiErrorMessage } from '@/lib/api';
import { downloadAndShare } from '@/lib/downloadFile';
import { hasPermission } from '@/lib/permissions';
import { useApiGet } from '@/lib/useApi';
import { Eleve, Matiere, Trimestre } from '@/types/api';

const MOIS_OPTIONS: Record<number, string> = {
  1: 'Janvier',
  2: 'Février',
  3: 'Mars',
  4: 'Avril',
  5: 'Mai',
  6: 'Juin',
  9: 'Septembre',
  10: 'Octobre',
  11: 'Novembre',
  12: 'Décembre',
};

interface EvaluationLine {
  id_ligneEvaluation: number;
  id_eleve: number;
  note: number | null;
  mois: number | null;
  eleve?: Eleve;
  note_type?: { typeNote: string; valeur: number } | null;
  trimestre?: Trimestre | null;
}

interface NoteClasse {
  mode: 'moyenne' | 'unique';
  ce_devoir: boolean;
  devoir_retenu: string | null;
  nb_devoirs: number;
}

interface EvaluationDetail {
  evaluation: { libeller: string; date_evaluation: string; heure_debut: string; heure_fin: string };
  // Devoir seulement : note de classe de la matière pour la période (moyenne des devoirs ou ce devoir).
  note_classe?: NoteClasse | null;
  details: EvaluationLine[];
  // Notes que ce compte ne peut plus modifier : validées (établissement privé) ou bulletin publié.
  verrouillees?: number[];
  message_verrou?: string | null;
  matiere?: Matiere;
  classe?: { nom_classe: string };
}

export default function EvaluationDetailScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { user } = useAuth();
  const { isOnline, enqueueAction } = useOffline();
  const { data, isLoading, error, reload } = useApiGet<EvaluationDetail>(`/evaluations/${id}`, [id], {
    cacheKey: `evaluation-${id}`,
  });
  const [notes, setNotes] = useState<Record<number, string>>({});
  const [saveError, setSaveError] = useState<string | null>(null);
  const [isSaving, setIsSaving] = useState(false);
  const [successVisible, setSuccessVisible] = useState(false);
  const [successMessage, setSuccessMessage] = useState('');
  const [isDownloading, setIsDownloading] = useState(false);
  const [noteClasseEnCours, setNoteClasseEnCours] = useState(false);

  async function choisirNoteClasse(mode: 'moyenne' | 'unique') {
    setNoteClasseEnCours(true);
    try {
      const { data: reponse } = await api.post<{ message: string }>(`/evaluations/${id}/note-classe`, { mode });
      setSuccessMessage(reponse.message);
      setSuccessVisible(true);
      reload();
    } catch (err) {
      Alert.alert('Note de classe', apiErrorMessage(err, 'Impossible de modifier la note de classe.'));
    } finally {
      setNoteClasseEnCours(false);
    }
  }

  useEffect(() => {
    if (data?.details) {
      const initial: Record<number, string> = {};
      data.details.forEach((line) => {
        initial[line.id_ligneEvaluation] = line.note != null ? String(line.note) : '';
      });
      setNotes(initial);
    }
  }, [data]);

  const canManage = hasPermission(user, 'evaluation_modification');
  const canDelete = hasPermission(user, 'evaluation_supprimer');
  const canValidate = hasPermission(user, 'evaluation_validation_notes');

  const verrouillees = useMemo(() => new Set(data?.verrouillees ?? []), [data]);
  const firstLine = data?.details[0];
  const maxNote = firstLine?.note_type?.valeur && firstLine.note_type.valeur > 0 ? firstLine.note_type.valeur : 20;
  const periode = firstLine?.mois ? MOIS_OPTIONS[firstLine.mois] ?? String(firstLine.mois) : firstLine?.trimestre?.nom_trimestre ?? '—';

  const invalidLines = useMemo(() => {
    const invalid = new Set<number>();
    Object.entries(notes).forEach(([lineId, raw]) => {
      if (raw.trim() === '') return;
      const value = Number(raw.replace(',', '.'));
      if (Number.isNaN(value) || value < 0 || value > maxNote) invalid.add(Number(lineId));
    });
    return invalid;
  }, [notes, maxNote]);

  async function handleSaveNotes() {
    if (!data) return;
    if (invalidLines.size > 0) {
      setSaveError(`Certaines notes sont invalides (doivent être entre 0 et ${maxNote}).`);
      return;
    }
    // Seules les notes modifiées sur ce téléphone partent (comme sur le web) : une note
    // saisie ou corrigée ailleurs depuis l'ouverture de l'écran n'est pas écrasée.
    const enregistrees = new Map(data.details.map((l) => [l.id_ligneEvaluation, l.note != null ? Number(l.note) : null]));
    const lineIds = data.details
      .map((l) => l.id_ligneEvaluation)
      .filter((lineId) => {
        const saisie = (notes[lineId] ?? '').trim();
        return !verrouillees.has(lineId) && saisie !== '' && Number(saisie.replace(',', '.')) !== enregistrees.get(lineId);
      });
    if (lineIds.length === 0) {
      setSaveError(null);
      setSuccessMessage('Aucune note modifiée : tout est déjà enregistré.');
      setSuccessVisible(true);
      return;
    }
    setSaveError(null);
    setIsSaving(true);
    const payload = {
      id_ligneEvaluation: lineIds,
      note: lineIds.map((lineId) => Number(notes[lineId].replace(',', '.'))),
    };
    try {
      if (!isOnline) {
        await enqueueAction({
          kind: 'evaluation',
          label: `Notes · ${data.evaluation.libeller}`,
          endpoint: `/evaluations/${id}/notes`,
          method: 'put',
          payload,
        });
        setSuccessMessage('Notes mises en attente, seront synchronisées au retour du réseau.');
        setSuccessVisible(true);
        return;
      }
      await api.put(`/evaluations/${id}/notes`, payload);
      setSuccessMessage('Notes enregistrées avec succès.');
      setSuccessVisible(true);
      reload();
    } catch (err) {
      setSaveError(apiErrorMessage(err, 'Impossible d’enregistrer les notes.'));
    } finally {
      setIsSaving(false);
    }
  }

  function handleValidate() {
    Alert.alert('Valider ces notes ?', 'Valider ces notes pour les bulletins ?', [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Valider', onPress: confirmValidate },
    ]);
  }

  async function confirmValidate() {
    try {
      await api.post(`/evaluations/${id}/validate`);
      setSuccessMessage('Évaluation validée avec succès.');
      setSuccessVisible(true);
      reload();
    } catch {
      // no-op: the screen simply won't reflect a validated state if it fails
    }
  }

  function handleDelete() {
    Alert.alert('Supprimer cette évaluation ?', 'Cette action est irréversible.', [
      { text: 'Annuler', style: 'cancel' },
      { text: 'Supprimer', style: 'destructive', onPress: confirmDelete },
    ]);
  }

  async function confirmDelete() {
    try {
      await api.delete(`/evaluations/${id}`);
      setSuccessMessage('Évaluation supprimée avec succès.');
      setSuccessVisible(true);
      setTimeout(() => router.back(), 900);
    } catch (err) {
      setSaveError(apiErrorMessage(err, 'Impossible de supprimer cette évaluation.'));
    }
  }

  async function handleDownloadPdf() {
    if (!data) return;
    setIsDownloading(true);
    try {
      await downloadAndShare(`/evaluations/${id}/pdf`, `Notes_${data.evaluation.libeller}.pdf`);
    } catch (err) {
      setSaveError(apiErrorMessage(err, 'Impossible de télécharger le PDF.'));
    } finally {
      setIsDownloading(false);
    }
  }

  // Only block the whole screen on the very first load — a reload() after
  // saving/validating notes must not replace the tree (and unmount the
  // success snackbar) while data is already on screen.
  if (isLoading && !data) return <ActivityIndicator style={styles.spinner} size="large" />;
  if (error || !data) return <Text style={styles.error}>{error ?? 'Évaluation introuvable.'}</Text>;

  return (
    <ScrollView contentContainerStyle={styles.content}>
      <OfflineBanner />
      <Text style={styles.title}>{data.evaluation.libeller}</Text>

      <Text style={styles.sectionTitle}>Fiche de l'évaluation</Text>
      <View style={styles.infoCard}>
        <InfoRow label="Date" value={data.evaluation.date_evaluation} />
        <InfoRow label="Classe" value={data.classe?.nom_classe ?? '—'} />
        <InfoRow label="Matière" value={data.matiere?.nom_matiere ?? '—'} />
        <InfoRow label="Heure" value={`${(data.evaluation.heure_debut ?? '—').slice(0, 5)} - ${(data.evaluation.heure_fin ?? '—').slice(0, 5)}`} />
        <InfoRow label="Type note" value={firstLine?.note_type?.typeNote ?? '—'} />
        <InfoRow label="Période" value={periode} last />
      </View>

      {data.note_classe ? (
        <View style={styles.noteClasseCard}>
          <Text style={styles.noteClasseTitre}>Note de classe de {data.matiere?.nom_matiere ?? 'la matière'} pour cette période</Text>
          <Text style={styles.noteClasseTexte}>
            {data.note_classe.mode === 'moyenne'
              ? `Moyenne de tous les devoirs (${data.note_classe.nb_devoirs} devoir(s)).`
              : data.note_classe.ce_devoir
                ? 'Ce devoir seulement : les autres devoirs de la période ne comptent pas.'
                : `Un seul devoir : « ${data.note_classe.devoir_retenu ?? '—'} ».`}
          </Text>
          {canManage ? (
            <View style={styles.actions}>
              <Button
                mode={data.note_classe.mode === 'moyenne' ? 'contained' : 'outlined'}
                disabled={data.note_classe.mode === 'moyenne' || noteClasseEnCours}
                onPress={() => choisirNoteClasse('moyenne')}
                style={styles.actionButton}
                compact
              >
                Moyenne des devoirs
              </Button>
              <Button
                mode={data.note_classe.ce_devoir ? 'contained' : 'outlined'}
                disabled={data.note_classe.ce_devoir || noteClasseEnCours}
                onPress={() => choisirNoteClasse('unique')}
                style={styles.actionButton}
                compact
              >
                Ce devoir seulement
              </Button>
            </View>
          ) : null}
        </View>
      ) : null}

      <View style={styles.actions}>
        <Button mode="outlined" icon="printer" loading={isDownloading} onPress={handleDownloadPdf} style={styles.actionButton}>
          Fiche PDF
        </Button>
        {canManage ? (
          <Button mode="outlined" icon="calendar-edit" onPress={() => router.push(`/plus/evaluations/${id}/programme`)} style={styles.actionButton}>
            Modifier la fiche
          </Button>
        ) : null}
        {canValidate ? (
          <Button mode="outlined" onPress={handleValidate} style={styles.actionButton}>
            Valider
          </Button>
        ) : null}
        {canDelete ? (
          <Button mode="outlined" textColor="#d33" onPress={handleDelete} style={styles.actionButton}>
            Supprimer
          </Button>
        ) : null}
      </View>

      <Text style={styles.sectionTitle}>Saisie des notes (/ {maxNote})</Text>
      {data.message_verrou ? <Text style={styles.verrou}>🔒 {data.message_verrou}</Text> : null}
      {data.details.map((line) => {
        const isInvalid = invalidLines.has(line.id_ligneEvaluation);
        return (
          <View key={line.id_ligneEvaluation} style={styles.studentRow}>
            <View style={styles.studentInfo}>
              <Text style={styles.studentName}>
                {line.eleve?.prenom_eleve} {line.eleve?.nom_eleve}
              </Text>
              <Text style={styles.studentMatricule}>{line.eleve?.matricule ?? '—'}</Text>
            </View>
            <View style={styles.noteInputWrap}>
              <TextInput
                mode="outlined"
                dense
                keyboardType="numeric"
                value={notes[line.id_ligneEvaluation] ?? ''}
                onChangeText={(v) => setNotes((prev) => ({ ...prev, [line.id_ligneEvaluation]: v }))}
                editable={canManage && !verrouillees.has(line.id_ligneEvaluation)}
                error={isInvalid}
                style={styles.noteInput}
              />
              {verrouillees.has(line.id_ligneEvaluation) ? <Text style={styles.noteVerrou}>🔒 Verrouillée</Text> : null}
              {isInvalid ? <Text style={styles.noteError}>0 à {maxNote}</Text> : null}
            </View>
          </View>
        );
      })}

      {saveError ? <Text style={styles.error}>{saveError}</Text> : null}

      {canManage ? (
        <Button mode="contained" onPress={handleSaveNotes} loading={isSaving} disabled={invalidLines.size > 0} style={styles.saveButton}>
          Enregistrer les notes
        </Button>
      ) : null}

      <SuccessSnackbar visible={successVisible} message={successMessage} onDismiss={() => setSuccessVisible(false)} />
    </ScrollView>
  );
}

function InfoRow({ label, value, last }: { label: string; value: string; last?: boolean }) {
  return (
    <View style={[styles.infoRow, last ? styles.infoRowLast : null]}>
      <Text style={styles.infoLabel}>{label}</Text>
      <Text style={styles.infoValue}>{value}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  content: { padding: 20 },
  spinner: { marginTop: 40 },
  error: { color: '#d33', textAlign: 'center', marginTop: 12 },
  title: { fontSize: 20, fontWeight: 'bold' },
  sectionTitle: { fontSize: 15, fontWeight: '700', marginTop: 20, marginBottom: 10 },
  infoCard: {
    borderWidth: 1,
    borderColor: 'rgba(128,128,128,0.25)',
    borderRadius: 12,
    paddingHorizontal: 14,
  },
  infoRow: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    paddingVertical: 10,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderColor: 'rgba(128,128,128,0.25)',
  },
  infoRowLast: { borderBottomWidth: 0 },
  infoLabel: { opacity: 0.6 },
  infoValue: { fontWeight: '600' },
  actions: { flexDirection: 'row', gap: 10, marginTop: 20 },
  noteClasseCard: { borderWidth: 1, borderColor: 'rgba(128,128,128,0.25)', borderLeftWidth: 4, borderRadius: 12, padding: 14, marginTop: 16 },
  noteClasseTitre: { fontWeight: '700', marginBottom: 4 },
  noteClasseTexte: { opacity: 0.75 },
  actionButton: { flex: 1 },
  studentRow: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    paddingVertical: 8,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderColor: 'rgba(128,128,128,0.3)',
    gap: 10,
  },
  studentInfo: { flex: 1 },
  studentName: { fontWeight: '600' },
  studentMatricule: { opacity: 0.6, fontSize: 12, marginTop: 2 },
  noteInputWrap: { alignItems: 'flex-end' },
  noteInput: { width: 90 },
  noteError: { color: '#d33', fontSize: 11, marginTop: 2 },
  noteVerrou: { fontSize: 11, opacity: 0.6, marginTop: 2 },
  verrou: { backgroundColor: 'rgba(128,128,128,0.12)', borderRadius: 8, padding: 10, marginBottom: 10, fontSize: 13 },
  saveButton: { marginTop: 16 },
});
