import { useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { ActivityIndicator, Button, Dialog, FAB, IconButton, Portal, Text, TextInput } from 'react-native-paper';

import requiredLabel from '@/components/RequiredLabel';
import SelectField from '@/components/SelectField';
import SuccessSnackbar from '@/components/SuccessSnackbar';
import { useAuth } from '@/context/AuthContext';
import { api, apiErrorMessage } from '@/lib/api';
import { downloadAndPrint, downloadAndShare } from '@/lib/downloadFile';
import { hasPermission } from '@/lib/permissions';
import { useApiGet } from '@/lib/useApi';
import { AnneeScolaire, Classe, Enseignant, LigneClasse, Matiere } from '@/types/api';

const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];

/** À partir d'1 h, la pause est celle de la mi-journée : le soir reprend après (comme sur le site). */
const PAUSE_SOIR_MINUTES = 60;

interface Course {
  id: number;
  id_matiere: number | string;
  id_enseignant: number | null;
  heure_debut: string;
  heure_fin: string;
  matiere?: Matiere;
  enseignant?: Enseignant;
}

interface TimetableData {
  classes: Classe[];
  annees: AnneeScolaire[];
  lignes_classe: LigneClasse[];
  timetable: Record<string, Course[]>;
  // Horaires des lignes et récréations de la classe (serveur ≥ octobre 2026).
  grille?: { horaires: Record<string, { debut: string; fin: string }>; recreations: Record<string, number> } | null;
}

interface Recreation {
  debut: string;
  fin: string;
  minutes: number;
}

function ajouterMinutes(heure: string, minutes: number): string {
  const [h, m] = heure.split(':').map(Number);
  const total = (h || 0) * 60 + (m || 0) + minutes;
  return `${String(Math.floor(total / 60) % 24).padStart(2, '0')}:${String(total % 60).padStart(2, '0')}`;
}

interface SlotForm {
  jour: string;
  id_matiere: number | string | null;
  id_enseignant: number | null;
  heure_debut: string;
  heure_fin: string;
}

const EMPTY_SLOT: SlotForm = { jour: JOURS[0], id_matiere: null, id_enseignant: null, heure_debut: '', heure_fin: '' };

export default function TimetableScreen() {
  const { user } = useAuth();
  const [idClasse, setIdClasse] = useState<number | null>(null);
  const [idAnnee, setIdAnnee] = useState<number | null>(null);
  const [dialogVisible, setDialogVisible] = useState(false);
  const [editingId, setEditingId] = useState<number | null>(null);
  const [slot, setSlot] = useState<SlotForm>(EMPTY_SLOT);
  const [error, setError] = useState<string | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [successVisible, setSuccessVisible] = useState(false);
  const [successMessage, setSuccessMessage] = useState('Créneau ajouté avec succès.');

  const endpoint = useMemo(() => {
    if (idClasse && idAnnee) return `/timetable?id_classe=${idClasse}&id_annee=${idAnnee}`;
    return '/timetable';
  }, [idClasse, idAnnee]);

  const { data, isLoading, error: loadError, reload } = useApiGet<TimetableData>(endpoint, [endpoint]);
  const [pdfEnCours, setPdfEnCours] = useState<'imprimer' | 'partager' | null>(null);

  // Récréations de la classe : après la ligne indiquée, pendant la durée enregistrée.
  const recreations = useMemo<Recreation[]>(() => {
    const grille = data?.grille;
    if (!grille) return [];
    return Object.entries(grille.recreations ?? {})
      .map(([cle, minutes]) => {
        const debut = grille.horaires?.[cle]?.fin;
        return debut && minutes > 0 ? { debut, fin: ajouterMinutes(debut, minutes), minutes } : null;
      })
      .filter((r): r is Recreation => r !== null)
      .sort((a, b) => a.debut.localeCompare(b.debut));
  }, [data?.grille]);

  async function handlePdf(action: 'imprimer' | 'partager') {
    if (!idClasse || !idAnnee) return;
    const nom = (data?.classes ?? []).find((c) => c.id_classe === idClasse)?.nom_classe ?? 'classe';
    const chemin = `/timetable/download-pdf?id_classe=${idClasse}&id_annee=${idAnnee}`;
    const fichier = `Emploi_du_temps_${nom.replace(/[^\p{L}\p{N}]+/gu, '_')}.pdf`;
    setPdfEnCours(action);
    try {
      await (action === 'imprimer' ? downloadAndPrint(chemin, fichier) : downloadAndShare(chemin, fichier));
    } catch (err) {
      setSuccessMessage(apiErrorMessage(err, 'Impossible de préparer le PDF de l’emploi du temps.'));
      setSuccessVisible(true);
    } finally {
      setPdfEnCours(null);
    }
  }
  const canManage = user?.droit !== 'enseignant' && hasPermission(user, 'planning_creation');

  async function handleDeleteSlot(id: number) {
    try {
      await api.delete(`/timetable/${id}`);
      reload();
    } catch {
      // reload will simply show the slot still present if deletion failed
    }
  }

  function openNewSlotDialog() {
    setEditingId(null);
    setSlot(EMPTY_SLOT);
    setError(null);
    setDialogVisible(true);
  }

  function openEditSlotDialog(course: Course, jour: string) {
    setEditingId(course.id);
    setSlot({
      jour,
      id_matiere: course.id_matiere,
      id_enseignant: course.id_enseignant,
      heure_debut: course.heure_debut.slice(0, 5),
      heure_fin: course.heure_fin.slice(0, 5),
    });
    setError(null);
    setDialogVisible(true);
  }

  async function handleSaveSlot() {
    if (!idClasse || !idAnnee || !slot.id_matiere || !slot.heure_debut || !slot.heure_fin) {
      setError('Tous les champs sont requis.');
      return;
    }
    setIsSubmitting(true);
    setError(null);
    const payload = {
      id_classe: idClasse,
      id_annee_scolaire: idAnnee,
      id_matiere: slot.id_matiere,
      id_enseignant: slot.id_enseignant,
      jour: slot.jour,
      heure_debut: slot.heure_debut,
      heure_fin: slot.heure_fin,
    };
    try {
      if (editingId) {
        await api.put(`/timetable/${editingId}`, payload);
        setSuccessMessage('Créneau modifié avec succès.');
      } else {
        await api.post('/timetable', payload);
        setSuccessMessage('Créneau ajouté avec succès.');
      }
      setDialogVisible(false);
      setSuccessVisible(true);
      reload();
    } catch (err) {
      setError(apiErrorMessage(err, editingId ? 'Impossible de modifier ce créneau.' : 'Impossible d’ajouter ce créneau.'));
    } finally {
      setIsSubmitting(false);
    }
  }

  const classeOptions = (data?.classes ?? []).map((c) => ({ value: c.id_classe, label: c.nom_classe }));
  const anneeOptions = (data?.annees ?? []).map((a) => ({ value: a.id_anneeScolaire, label: a.annee }));
  const matiereOptions = (data?.lignes_classe ?? []).map((l) => ({ value: l.id_matiere, label: l.matiere?.nom_matiere ?? `Matière ${l.id_matiere}` }));
  const enseignantOptions = (data?.lignes_classe ?? [])
    .filter((l) => l.enseignant)
    .map((l) => ({ value: l.enseignant!.id_enseignant, label: l.enseignant!.nom_prenom_enseignant }));

  return (
    <>
      <ScrollView contentContainerStyle={styles.content}>
        <SelectField label="Classe" value={idClasse} options={classeOptions} onChange={(v) => setIdClasse(v as number)} />
        <SelectField label="Année scolaire" value={idAnnee} options={anneeOptions} onChange={(v) => setIdAnnee(v as number)} />

        {isLoading ? (
          <ActivityIndicator style={styles.spinner} size="large" />
        ) : loadError ? (
          <Text style={styles.error}>{loadError}</Text>
        ) : !idClasse || !idAnnee ? (
          <Text style={styles.empty}>Choisissez une classe et une année pour voir l'emploi du temps.</Text>
        ) : (
          <>
          <View style={styles.pdfActions}>
            <Button mode="contained" icon="printer" onPress={() => handlePdf('imprimer')} loading={pdfEnCours === 'imprimer'} disabled={pdfEnCours !== null} style={styles.pdfButton}>
              Imprimer
            </Button>
            <Button mode="outlined" icon="share-variant" onPress={() => handlePdf('partager')} loading={pdfEnCours === 'partager'} disabled={pdfEnCours !== null} style={styles.pdfButton}>
              Partager le PDF
            </Button>
          </View>
          {JOURS.map((jour) => {
            const courses = (data?.timetable?.[jour] ?? []).slice().sort((a, b) => a.heure_debut.localeCompare(b.heure_debut));
            // Récréations comprises entre le premier et le dernier cours de la journée.
            const debutJour = courses[0]?.heure_debut.slice(0, 5);
            const finJour = courses.length ? courses.map((c) => c.heure_fin.slice(0, 5)).sort().slice(-1)[0] : undefined;
            const pauses = debutJour && finJour ? recreations.filter((r) => r.debut >= debutJour && r.fin <= finJour) : [];
            const elements = [
              ...courses.map((course) => ({ type: 'cours' as const, debut: course.heure_debut.slice(0, 5), course })),
              ...pauses.map((pause) => ({ type: 'pause' as const, debut: pause.debut, pause })),
            ].sort((a, b) => a.debut.localeCompare(b.debut) || (a.type === 'pause' ? 1 : -1));
            return (
              <View key={jour} style={styles.dayBlock}>
                <Text style={styles.dayTitle}>{jour}</Text>
                {courses.length === 0 ? (
                  <Text style={styles.emptyDay}>Aucun cours</Text>
                ) : (
                  elements.map((element) => element.type === 'pause' ? (
                    <View key={`pause-${element.pause.debut}`} style={[styles.recessRow, element.pause.minutes >= PAUSE_SOIR_MINUTES && styles.pauseSoirRow]}>
                      <Text style={[styles.recessText, element.pause.minutes >= PAUSE_SOIR_MINUTES && styles.pauseSoirText]}>
                        {element.pause.minutes >= PAUSE_SOIR_MINUTES
                          ? `Pause · ${element.pause.debut} – ${element.pause.fin} · le soir reprend à ${element.pause.fin}`
                          : `Récréation · ${element.pause.debut} – ${element.pause.fin} (${element.pause.minutes} min)`}
                      </Text>
                    </View>
                  ) : ((course) => (
                    <View key={course.id} style={styles.courseRow}>
                      <View style={styles.courseInfo}>
                        <Text style={styles.courseTime}>
                          {course.heure_debut} – {course.heure_fin}
                        </Text>
                        <Text style={styles.courseSubject}>{course.matiere?.nom_matiere ?? '—'}</Text>
                        <Text style={styles.meta}>{course.enseignant?.nom_prenom_enseignant ?? 'Sans enseignant'}</Text>
                      </View>
                      {canManage ? (
                        <View style={styles.courseActions}>
                          <IconButton icon="pencil-outline" onPress={() => openEditSlotDialog(course, jour)} />
                          <IconButton icon="delete-outline" onPress={() => handleDeleteSlot(course.id)} />
                        </View>
                      ) : null}
                    </View>
                  ))(element.course))
                )}
              </View>
            );
          })}
          </>
        )}
      </ScrollView>

      {canManage && idClasse && idAnnee ? <FAB icon="plus" style={styles.fab} onPress={openNewSlotDialog} /> : null}

      <Portal>
        <Dialog visible={dialogVisible} onDismiss={() => setDialogVisible(false)}>
          <Dialog.Title>{editingId ? 'Modifier le créneau' : 'Nouveau créneau'}</Dialog.Title>
          <Dialog.Content>
            <SelectField
              label={requiredLabel('Jour')}
              value={slot.jour}
              options={JOURS.map((j) => ({ value: j, label: j }))}
              onChange={(v) => setSlot((prev) => ({ ...prev, jour: v as string }))}
            />
            <SelectField
              label={requiredLabel('Matière')}
              value={slot.id_matiere}
              options={matiereOptions}
              onChange={(v) => setSlot((prev) => ({ ...prev, id_matiere: v }))}
            />
            <SelectField
              label="Enseignant (optionnel)"
              value={slot.id_enseignant}
              options={enseignantOptions}
              onChange={(v) => setSlot((prev) => ({ ...prev, id_enseignant: v as number }))}
            />
            <TextInput
              mode="outlined"
              label={requiredLabel('Heure de début (HH:MM)')}
              value={slot.heure_debut}
              onChangeText={(v) => setSlot((prev) => ({ ...prev, heure_debut: v }))}
              placeholder="08:00"
              style={styles.input}
            />
            <TextInput
              mode="outlined"
              label={requiredLabel('Heure de fin (HH:MM)')}
              value={slot.heure_fin}
              onChangeText={(v) => setSlot((prev) => ({ ...prev, heure_fin: v }))}
              placeholder="09:00"
              style={styles.input}
            />
            {error ? <Text style={styles.error}>{error}</Text> : null}
          </Dialog.Content>
          <Dialog.Actions>
            <Button onPress={() => setDialogVisible(false)}>Annuler</Button>
            <Button loading={isSubmitting} onPress={handleSaveSlot}>
              {editingId ? 'Enregistrer' : 'Ajouter'}
            </Button>
          </Dialog.Actions>
        </Dialog>
      </Portal>

      <SuccessSnackbar visible={successVisible} message={successMessage} onDismiss={() => setSuccessVisible(false)} />
    </>
  );
}

const styles = StyleSheet.create({
  content: { padding: 20, paddingBottom: 80 },
  input: { marginBottom: 8 },
  spinner: { marginTop: 40 },
  empty: { textAlign: 'center', opacity: 0.6, marginTop: 24 },
  emptyDay: { opacity: 0.5, fontStyle: 'italic' },
  error: { color: '#d33', marginBottom: 8 },
  dayBlock: { marginBottom: 20 },
  dayTitle: { fontWeight: '700', fontSize: 16, marginBottom: 8 },
  courseRow: {
    flexDirection: 'row',
    alignItems: 'center',
    borderWidth: 1,
    borderColor: 'rgba(128,128,128,0.25)',
    borderRadius: 10,
    padding: 10,
    marginBottom: 8,
  },
  courseInfo: { flex: 1 },
  courseActions: { flexDirection: 'row' },
  courseTime: { fontWeight: '600' },
  courseSubject: { marginTop: 2 },
  meta: { opacity: 0.6, marginTop: 2 },
  fab: { position: 'absolute', right: 16, bottom: 16 },
  pdfActions: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 16 },
  pdfButton: { flexGrow: 1 },
  recessRow: {
    borderRadius: 10,
    paddingVertical: 8,
    paddingHorizontal: 10,
    marginBottom: 8,
    backgroundColor: 'rgba(245,158,11,0.15)',
    borderWidth: 1,
    borderColor: 'rgba(245,158,11,0.45)',
  },
  recessText: { fontWeight: '600', textAlign: 'center' },
  pauseSoirRow: { backgroundColor: 'rgba(59,130,246,0.12)', borderColor: 'rgba(59,130,246,0.45)' },
  pauseSoirText: { color: '#1e40af' },
});
