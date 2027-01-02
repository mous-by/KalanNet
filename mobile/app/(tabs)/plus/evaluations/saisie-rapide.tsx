import { useEffect, useMemo, useRef, useState } from 'react';
import { router } from 'expo-router';
import { Alert, ScrollView, StyleSheet, TextInput as NativeTextInput, View } from 'react-native';
import { ActivityIndicator, Button, Chip, ProgressBar, SegmentedButtons, Text, TextInput } from 'react-native-paper';

import DateField from '@/components/DateField';
import OfflineBanner from '@/components/OfflineBanner';
import SelectField from '@/components/SelectField';
import SuccessSnackbar from '@/components/SuccessSnackbar';
import { useOffline } from '@/context/OfflineContext';
import { api, apiErrorMessage } from '@/lib/api';
import { useApiGet } from '@/lib/useApi';

/**
 * Saisie rapide des notes, comme sur le web : une fois les fiches remplies au bic, toutes les matières d'une classe
 * se saisissent à la suite (élèves dans l'ordre de la fiche), pour un devoir ou une composition d'une période.
 * L'enseignant ne voit que ses classes et ses matières ; une matière laissée vide n'est pas touchée.
 */

interface Periode {
  value: string;
  label: string;
}

interface Options {
  classes: { id_classe: number; nom_classe: string; periodes: Periode[] }[];
  annees: { id_annee_scolaire: number; annee: string }[];
  annee_en_cours: number | null;
  types: { id_note: number; libelle: string; sur: number; devoir: boolean }[];
  peut_creer: boolean;
}

interface EleveSaisie {
  id_eleve: number;
  nom: string;
  matricule: string | null;
  note: string;
  // Validée (établissement privé) ou bulletin publié : plus modifiable par ce compte.
  verrouillee?: boolean;
}

interface MatiereSaisie {
  id_matiere: number;
  nom: string;
  enseignant: string | null;
  coef_trimestre: number | null;
  id_evaluation: number | null;
  eleves: EleveSaisie[];
}

interface Chargement {
  classe: string;
  sur: number;
  matieres: MatiereSaisie[];
  a_valider: boolean;
  message_verrou?: string | null;
}

const NOTE_VALIDE = /^\s*\d{1,3}([.,]\d{1,2})?\s*$/;

function aujourdhui(): string {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

export default function SaisieRapideScreen() {
  const { isOnline, enqueueAction } = useOffline();
  const { data: options, error: optionsError } = useApiGet<Options>('/evaluations/saisie-rapide/options', [], {
    cacheKey: 'saisie-rapide-options',
  });

  const [idClasse, setIdClasse] = useState<number | null>(null);
  const [idAnnee, setIdAnnee] = useState<number | null>(null);
  const [idNote, setIdNote] = useState<number | null>(null);
  const [rang, setRang] = useState(1);
  const [periode, setPeriode] = useState<string | null>(null);
  const [dateEvaluation, setDateEvaluation] = useState<string | null>(aujourdhui());

  const [saisie, setSaisie] = useState<Chargement | null>(null);
  const [notes, setNotes] = useState<Record<number, Record<number, string>>>({});
  const [initiales, setInitiales] = useState<Record<number, Record<number, string>>>({});
  const [indexMatiere, setIndexMatiere] = useState(0);
  const [chargement, setChargement] = useState(false);
  const [enregistrement, setEnregistrement] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [message, setMessage] = useState('');
  const [messageVisible, setMessageVisible] = useState(false);
  const champs = useRef<(NativeTextInput | null)[]>([]);
  const defilement = useRef<ScrollView>(null);

  useEffect(() => {
    if (!options) return;
    if (idAnnee === null) setIdAnnee(options.annee_en_cours ?? options.annees[0]?.id_annee_scolaire ?? null);
    if (idNote === null && options.types[0]) setIdNote(options.types[0].id_note);
    if (idClasse === null && options.classes.length === 1) setIdClasse(options.classes[0].id_classe);
  }, [options]);

  const classe = options?.classes.find((c) => c.id_classe === idClasse);
  const type = options?.types.find((t) => t.id_note === idNote);

  // Une période qui ne convient pas à la classe choisie (mois d'une classe sans mois…) est retirée.
  useEffect(() => {
    if (periode && classe && !classe.periodes.some((p) => p.value === periode)) setPeriode(null);
  }, [idClasse]);

  function choixRequete() {
    return {
      id_classe: idClasse,
      id_annee_scolaire: idAnnee,
      id_note: idNote,
      periode,
      rang: type?.devoir ? rang : 1,
    };
  }

  async function charger() {
    if (!idClasse || !idAnnee || !idNote || !periode) {
      setErreur('Choisissez la classe, l’année, le type de note et la période.');
      return;
    }
    setErreur(null);
    setChargement(true);
    try {
      const { data } = await api.get<Chargement>('/evaluations/saisie-rapide/charger', { params: choixRequete() });
      if (data.matieres.length === 0) {
        setErreur('Aucune matière à saisir pour cette classe (ou aucun élève).');
        return;
      }
      const depart: Record<number, Record<number, string>> = {};
      data.matieres.forEach((m) => {
        depart[m.id_matiere] = {};
        m.eleves.forEach((e) => {
          depart[m.id_matiere][e.id_eleve] = e.note ?? '';
        });
      });
      setNotes(depart);
      setInitiales(JSON.parse(JSON.stringify(depart)));
      setIndexMatiere(0);
      setSaisie(data);
    } catch (err) {
      setErreur(apiErrorMessage(err, 'Impossible de charger les matières.'));
    } finally {
      setChargement(false);
    }
  }

  const sur = saisie?.sur ?? type?.sur ?? 20;

  function noteInvalide(valeur: string): boolean {
    if (valeur.trim() === '') return false;
    if (!NOTE_VALIDE.test(valeur)) return true;
    return Number(valeur.replace(',', '.')) > sur;
  }

  // Avancement de chaque matière : complète, en cours, à saisir, avec des erreurs.
  const etats = useMemo(() => {
    const resultat: Record<number, { saisies: number; total: number; erreurs: number; modifiees: number }> = {};
    saisie?.matieres.forEach((m) => {
      const valeurs = notes[m.id_matiere] ?? {};
      let saisies = 0;
      let erreurs = 0;
      let modifiees = 0;
      m.eleves.forEach((e) => {
        const v = valeurs[e.id_eleve] ?? '';
        if (v.trim() !== '') saisies++;
        if (noteInvalide(v)) erreurs++;
        if (v.trim() !== '' && v.trim() !== (initiales[m.id_matiere]?.[e.id_eleve] ?? '').trim()) modifiees++;
      });
      resultat[m.id_matiere] = { saisies, total: m.eleves.length, erreurs, modifiees };
    });
    return resultat;
  }, [saisie, notes, initiales, sur]);

  const totalModifiees = Object.values(etats).reduce((s, e) => s + e.modifiees, 0);
  const totalErreurs = Object.values(etats).reduce((s, e) => s + e.erreurs, 0);
  const totalSaisies = Object.values(etats).reduce((s, e) => s + e.saisies, 0);
  const totalEleves = Object.values(etats).reduce((s, e) => s + e.total, 0);

  const matiere = saisie?.matieres[indexMatiere];

  function changerMatiere(index: number) {
    setIndexMatiere(index);
    champs.current = [];
    defilement.current?.scrollTo({ y: 0, animated: false });
  }

  function matiereSuivanteASaisir() {
    if (!saisie) return;
    const n = saisie.matieres.length;
    for (let pas = 1; pas <= n; pas++) {
      const i = (indexMatiere + pas) % n;
      const e = etats[saisie.matieres[i].id_matiere];
      if (e && e.saisies < e.total) {
        changerMatiere(i);
        return;
      }
    }
    setMessage('Toutes les matières sont complètes.');
    setMessageVisible(true);
  }

  async function enregistrer() {
    if (!saisie) return;
    if (totalErreurs > 0) {
      setErreur(`${totalErreurs} note(s) à corriger (entre 0 et ${sur}, ex. 12 ou 12,5).`);
      return;
    }
    // Seules les notes saisies ou corrigées sur ce téléphone partent : une note inchangée reste comme elle est
    // (validée le cas échéant), une case vide n'efface rien.
    const envoi: Record<number, Record<number, string>> = {};
    saisie.matieres.forEach((m) => {
      m.eleves.forEach((e) => {
        const v = (notes[m.id_matiere]?.[e.id_eleve] ?? '').trim();
        if (!e.verrouillee && v !== '' && v !== (initiales[m.id_matiere]?.[e.id_eleve] ?? '').trim()) {
          envoi[m.id_matiere] = { ...(envoi[m.id_matiere] ?? {}), [e.id_eleve]: v };
        }
      });
    });
    if (Object.keys(envoi).length === 0) {
      setErreur(null);
      setMessage('Aucune note modifiée : tout est déjà enregistré.');
      setMessageVisible(true);
      return;
    }
    const payload = { ...choixRequete(), notes: envoi, date_evaluation: dateEvaluation ?? aujourdhui() };
    setErreur(null);
    setEnregistrement(true);
    try {
      if (!isOnline) {
        await enqueueAction({
          kind: 'evaluation',
          label: `Saisie rapide · ${saisie.classe} · ${type?.libelle ?? ''} · ${classe?.periodes.find((p) => p.value === periode)?.label ?? ''}`,
          endpoint: '/evaluations/saisie-rapide',
          method: 'post',
          payload,
        });
        setInitiales(JSON.parse(JSON.stringify(notes)));
        setMessage('Notes mises en attente, elles seront envoyées au retour du réseau.');
        setMessageVisible(true);
        return;
      }
      const { data } = await api.post<{ message: string }>('/evaluations/saisie-rapide', payload);
      setInitiales(JSON.parse(JSON.stringify(notes)));
      setMessage(data.message);
      setMessageVisible(true);
    } catch (err) {
      setErreur(apiErrorMessage(err, 'Impossible d’enregistrer les notes.'));
    } finally {
      setEnregistrement(false);
    }
  }

  function revenirAuChoix() {
    const quitter = () => {
      setSaisie(null);
      setErreur(null);
    };
    if (totalModifiees > 0) {
      Alert.alert('Notes non enregistrées', `${totalModifiees} note(s) ne sont pas encore enregistrées.`, [
        { text: 'Rester', style: 'cancel' },
        { text: 'Quitter sans enregistrer', style: 'destructive', onPress: quitter },
      ]);
      return;
    }
    quitter();
  }

  if (!options) {
    return optionsError ? <Text style={styles.erreur}>{optionsError}</Text> : <ActivityIndicator style={styles.spinner} size="large" />;
  }

  // Étape 1 : classe, année, devoir ou composition, période.
  if (!saisie) {
    return (
      <ScrollView contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        <OfflineBanner />
        <Text style={styles.intro}>Recopiez les fiches de notes remplies : toutes les matières de la classe à la suite.</Text>
        {options.classes.length === 0 ? <Text style={styles.erreur}>Aucune classe avec des notes à saisir.</Text> : null}
        <SelectField
          label="Classe"
          value={idClasse}
          options={options.classes.map((c) => ({ value: c.id_classe, label: c.nom_classe }))}
          onChange={(v) => setIdClasse(v as number)}
        />
        <SelectField
          label="Année scolaire"
          value={idAnnee}
          options={options.annees.map((a) => ({ value: a.id_annee_scolaire, label: a.annee }))}
          onChange={(v) => setIdAnnee(v as number)}
        />
        <Text style={styles.label}>Que saisissez-vous ?</Text>
        <View style={styles.chips}>
          {options.types.map((t) => (
            <Chip key={t.id_note} selected={t.id_note === idNote} showSelectedCheck onPress={() => setIdNote(t.id_note)} style={styles.chip}>
              {`${t.libelle} / ${String(t.sur).replace('.', ',')}`}
            </Chip>
          ))}
        </View>
        {type?.devoir ? (
          <>
            <Text style={styles.label}>Quel devoir ? (comme les colonnes de la fiche)</Text>
            <SegmentedButtons
              value={String(rang)}
              onValueChange={(v) => setRang(Number(v))}
              buttons={[1, 2, 3, 4, 5].map((r) => ({ value: String(r), label: String(r) }))}
              style={styles.segments}
            />
          </>
        ) : null}
        <SelectField
          label="Période"
          value={periode}
          options={(classe?.periodes ?? []).map((p) => ({ value: p.value, label: p.label }))}
          onChange={(v) => setPeriode(v as string)}
          disabled={!classe}
        />
        <DateField label="Date (si l’évaluation est créée)" value={dateEvaluation} onChange={setDateEvaluation} />
        <Text style={styles.aide}>
          Si ce devoir (ou cette composition) existe déjà pour une matière, ses notes s’affichent et peuvent être complétées ou corrigées.
          Sinon, l’évaluation est créée à l’enregistrement{options.peut_creer ? '' : ' (il faut le droit de créer une évaluation)'}.
        </Text>
        {erreur ? <Text style={styles.erreur}>{erreur}</Text> : null}
        <Button mode="contained" icon="lightning-bolt" onPress={charger} loading={chargement} disabled={chargement} style={styles.bouton}>
          Commencer la saisie
        </Button>
      </ScrollView>
    );
  }

  // Étape 2 : les notes, matière après matière.
  const etat = matiere ? etats[matiere.id_matiere] : undefined;
  return (
    <View style={styles.page}>
      <OfflineBanner />
      <View style={styles.bandeau}>
        <Text style={styles.bandeauTitre}>
          {saisie.classe} · {type?.libelle}
          {type?.devoir ? ` ${rang}` : ''} · {classe?.periodes.find((p) => p.value === periode)?.label} · sur {String(sur).replace('.', ',')}
        </Text>
        <ProgressBar progress={totalEleves ? totalSaisies / totalEleves : 0} style={styles.progression} />
        <Text style={styles.bandeauInfo}>
          {totalSaisies} / {totalEleves} note(s) · {totalModifiees} à enregistrer
          {totalErreurs ? ` · ${totalErreurs} à corriger` : ''}
        </Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.sommaire}>
          {saisie.matieres.map((m, i) => {
            const e = etats[m.id_matiere];
            const icone = e?.erreurs ? 'alert' : e && e.saisies === e.total ? 'check-circle' : e?.saisies ? 'progress-clock' : 'circle-outline';
            return (
              <Chip key={m.id_matiere} selected={i === indexMatiere} icon={icone} onPress={() => changerMatiere(i)} style={styles.chip} compact>
                {`${m.nom} ${e?.saisies ?? 0}/${e?.total ?? 0}`}
              </Chip>
            );
          })}
        </ScrollView>
      </View>

      <ScrollView ref={defilement} contentContainerStyle={styles.content} keyboardShouldPersistTaps="handled">
        {matiere ? (
          <>
            <Text style={styles.matiereTitre}>{matiere.nom}</Text>
            <Text style={styles.aide}>
              {matiere.enseignant ? `${matiere.enseignant} · ` : ''}
              {matiere.id_evaluation ? 'Évaluation existante : notes reprises' : 'Nouvelle évaluation à l’enregistrement'}
              {matiere.coef_trimestre != null ? ` · coefficient ${String(matiere.coef_trimestre).replace('.', ',')}` : ''}
            </Text>
            {saisie.message_verrou ? <Text style={styles.verrou}>🔒 {saisie.message_verrou}</Text> : null}
            {matiere.eleves.some((e) => e.verrouillee) && !saisie.message_verrou ? (
              <Text style={styles.aide}>🔒 Les notes validées sont verrouillées : demandez à l’administration de les corriger.</Text>
            ) : null}
            {matiere.eleves.map((e, i) => {
              const valeur = notes[matiere.id_matiere]?.[e.id_eleve] ?? '';
              const invalide = noteInvalide(valeur);
              return (
                <View key={e.id_eleve} style={styles.ligne}>
                  <Text style={styles.rang}>{i + 1}</Text>
                  <View style={styles.eleve}>
                    <Text style={styles.nom}>{e.nom}</Text>
                    {e.matricule ? <Text style={styles.matricule}>{e.matricule}</Text> : null}
                  </View>
                  <View style={styles.noteBloc}>
                    <TextInput
                      ref={(r: NativeTextInput | null) => {
                        champs.current[i] = r;
                      }}
                      mode="outlined"
                      dense
                      keyboardType="decimal-pad"
                      returnKeyType={i === matiere.eleves.length - 1 ? 'done' : 'next'}
                      blurOnSubmit={i === matiere.eleves.length - 1}
                      onSubmitEditing={() => champs.current[i + 1]?.focus()}
                      value={valeur}
                      onChangeText={(v) =>
                        setNotes((prev) => ({ ...prev, [matiere.id_matiere]: { ...(prev[matiere.id_matiere] ?? {}), [e.id_eleve]: v } }))
                      }
                      error={invalide}
                      editable={!e.verrouillee}
                      style={styles.note}
                    />
                    {e.verrouillee ? <Text style={styles.verrouNote}>🔒 Verrouillée</Text> : null}
                    {invalide ? <Text style={styles.noteErreur}>0 à {String(sur).replace('.', ',')}</Text> : null}
                  </View>
                </View>
              );
            })}
          </>
        ) : null}

        {saisie.a_valider ? <Text style={styles.aide}>Les notes enregistrées attendent la validation avant le bulletin.</Text> : null}
        {erreur ? <Text style={styles.erreur}>{erreur}</Text> : null}

        <View style={styles.actions}>
          <Button mode="outlined" icon="skip-next" onPress={matiereSuivanteASaisir} style={styles.action}>
            Matière suivante
          </Button>
          <Button
            mode="contained"
            icon="content-save"
            onPress={enregistrer}
            loading={enregistrement}
            disabled={enregistrement || totalErreurs > 0}
            style={styles.action}
          >
            {`Enregistrer${totalModifiees ? ` (${totalModifiees})` : ''}`}
          </Button>
        </View>
        <Button onPress={revenirAuChoix} style={styles.bouton}>
          Changer de classe ou de période
        </Button>
        <Button onPress={() => router.back()} textColor="#888">
          Fermer
        </Button>
        {etat && etat.saisies === etat.total && indexMatiere < saisie.matieres.length - 1 ? (
          <Text style={styles.aide}>Cette matière est complète.</Text>
        ) : null}
      </ScrollView>

      <SuccessSnackbar visible={messageVisible} message={message} onDismiss={() => setMessageVisible(false)} />
    </View>
  );
}

const styles = StyleSheet.create({
  page: { flex: 1 },
  content: { padding: 16, paddingBottom: 40 },
  spinner: { marginTop: 40 },
  intro: { marginBottom: 12, opacity: 0.8 },
  label: { fontWeight: '700', marginTop: 8, marginBottom: 6 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginBottom: 8 },
  chip: { marginRight: 6 },
  segments: { marginBottom: 12 },
  aide: { fontSize: 12, opacity: 0.65, marginTop: 6, marginBottom: 8 },
  erreur: { color: '#d33', marginVertical: 10, textAlign: 'center' },
  bouton: { marginTop: 12 },
  bandeau: {
    paddingHorizontal: 12,
    paddingTop: 10,
    paddingBottom: 6,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderColor: 'rgba(128,128,128,0.35)',
  },
  bandeauTitre: { fontWeight: '700' },
  bandeauInfo: { fontSize: 12, opacity: 0.7, marginTop: 4 },
  progression: { marginTop: 6, height: 6, borderRadius: 3 },
  sommaire: { paddingVertical: 8 },
  matiereTitre: { fontSize: 18, fontWeight: '700' },
  ligne: {
    flexDirection: 'row',
    alignItems: 'center',
    paddingVertical: 6,
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderColor: 'rgba(128,128,128,0.3)',
    gap: 8,
  },
  rang: { width: 24, opacity: 0.5, textAlign: 'right' },
  eleve: { flex: 1 },
  nom: { fontWeight: '600' },
  matricule: { fontSize: 11, opacity: 0.55 },
  noteBloc: { alignItems: 'flex-end' },
  note: { width: 86 },
  noteErreur: { color: '#d33', fontSize: 11, marginTop: 2 },
  verrouNote: { fontSize: 11, opacity: 0.6, marginTop: 2 },
  verrou: { backgroundColor: 'rgba(128,128,128,0.12)', borderRadius: 8, padding: 10, marginVertical: 8, fontSize: 13 },
  actions: { flexDirection: 'row', gap: 10, marginTop: 16 },
  action: { flex: 1 },
});
