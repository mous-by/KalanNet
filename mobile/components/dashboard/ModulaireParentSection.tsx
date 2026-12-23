import { useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { Button, Text } from 'react-native-paper';

import { downloadAndShare } from '@/lib/downloadFile';
import { SURFACE } from '@/lib/themes';

export interface ModuleResultat {
  numero: number;
  intitule: string;
  note: number | null;
  observation: 'valide' | 'session' | 'non_evalue' | string;
  libelle: string;
  sessions: number;
}

export interface EnfantModulaire {
  id_eleve: number;
  nom: string;
  classe: string;
  modules_prevus: number;
  evalues: number;
  valides: number;
  en_session: number;
  moyenne: number | null;
  mention: string | null;
  modules: ModuleResultat[];
  releve_notes: string | null;
  releve_competences: string | null;
}

const OBS: Record<string, { bg: string; fg: string }> = {
  valide: { bg: '#dcfce7', fg: '#166534' },
  session: { bg: '#fef3c7', fg: '#92400e' },
};

const note = (n: number | null) => (n === null ? '—' : String(Math.round(n * 100) / 100).replace('.', ','));

/** Formation modulaire : pas de bulletin, les modules de l'enfant d'après les sessions arrêtées. */
export default function ModulaireParentSection({ enfants }: { enfants: EnfantModulaire[] }) {
  const [enCours, setEnCours] = useState<string | null>(null);

  const telecharger = async (chemin: string, fichier: string) => {
    setEnCours(chemin);
    try {
      await downloadAndShare(chemin, fichier);
    } catch {
      Alert.alert('Relevé', 'Téléchargement impossible pour le moment.');
    } finally {
      setEnCours(null);
    }
  };

  return (
    <View>
      <Text style={styles.sectionTitle}>Formation modulaire</Text>
      {enfants.map((e) => (
        <View key={e.id_eleve} style={styles.card}>
          <Text style={styles.nom}>{e.nom}</Text>
          <Text style={styles.meta}>{e.classe}</Text>
          <View style={styles.badges}>
            <Text style={[styles.badge, { backgroundColor: '#dcfce7', color: '#166534' }]}>{e.valides} validé(s)</Text>
            {e.en_session > 0 ? (
              <Text style={[styles.badge, { backgroundColor: '#fef3c7', color: '#92400e' }]}>{e.en_session} en session</Text>
            ) : null}
            <Text style={[styles.badge, { backgroundColor: '#e2e8f0', color: SURFACE.text }]}>
              {e.evalues}/{e.modules_prevus} évalué(s)
            </Text>
          </View>
          {e.modules.length === 0 ? (
            <Text style={styles.meta}>Aucun module évalué pour le moment.</Text>
          ) : (
            <>
              <Text style={styles.moyenne}>
                Moyenne : {e.moyenne === null ? '—' : `${note(e.moyenne)}/100`}
                {e.mention ? ` · Mention : ${e.mention}` : ''}
              </Text>
              {e.modules.map((m) => {
                const s = OBS[m.observation];
                return (
                  <View key={m.numero} style={styles.ligne}>
                    <Text style={styles.module} numberOfLines={2}>
                      {m.numero}. {m.intitule}
                    </Text>
                    <Text style={styles.note}>{note(m.note)}</Text>
                    <Text style={[styles.obs, { backgroundColor: s?.bg ?? '#f1f5f9', color: s?.fg ?? SURFACE.text }]}>{m.libelle}</Text>
                  </View>
                );
              })}
              <View style={styles.actions}>
                {e.releve_notes ? (
                  <Button compact mode="outlined" icon="file-pdf-box" loading={enCours === e.releve_notes}
                    onPress={() => telecharger(e.releve_notes!, `releve-notes-${e.id_eleve}.pdf`)}>
                    Relevé de notes
                  </Button>
                ) : null}
                {e.releve_competences ? (
                  <Button compact mode="outlined" icon="file-pdf-box" loading={enCours === e.releve_competences}
                    onPress={() => telecharger(e.releve_competences!, `releve-competences-${e.id_eleve}.pdf`)}>
                    Compétences
                  </Button>
                ) : null}
              </View>
            </>
          )}
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  sectionTitle: { fontSize: 16, fontWeight: '700', color: SURFACE.text, marginTop: 20, marginBottom: 10 },
  card: { backgroundColor: SURFACE.card, borderWidth: 1, borderColor: SURFACE.border, borderRadius: 12, padding: 14, marginBottom: 10 },
  nom: { fontWeight: '600', color: SURFACE.text },
  meta: { fontSize: 12, color: SURFACE.muted, marginTop: 2 },
  badges: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, marginTop: 8, marginBottom: 6 },
  badge: { fontSize: 11, fontWeight: '700', borderRadius: 20, paddingHorizontal: 10, paddingVertical: 3, overflow: 'hidden' },
  moyenne: { fontSize: 13, color: SURFACE.text, marginBottom: 6 },
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 6, borderTopWidth: 1, borderTopColor: SURFACE.border },
  module: { flex: 1, fontSize: 13, color: SURFACE.text },
  note: { width: 44, textAlign: 'right', fontWeight: '700', color: SURFACE.text },
  obs: { fontSize: 11, fontWeight: '700', borderRadius: 20, paddingHorizontal: 8, paddingVertical: 2, overflow: 'hidden' },
  actions: { flexDirection: 'row', gap: 8, marginTop: 10, flexWrap: 'wrap' },
});
