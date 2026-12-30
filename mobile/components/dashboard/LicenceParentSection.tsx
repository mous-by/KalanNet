import { useState } from 'react';
import { Alert, StyleSheet, View } from 'react-native';
import { Button, Text } from 'react-native-paper';

import { downloadAndShare } from '@/lib/downloadFile';
import { SURFACE } from '@/lib/themes';

export interface UeResultat {
  code: string;
  intitule: string;
  credits: number;
  moyenne: number | null;
  statut: 'A' | 'AC' | 'NA' | null;
  libelle: string;
  capitalisee: boolean;
}

export interface SemestreResultat {
  semestre: string;
  moyenne: number | null;
  credits: number;
  credits_acquis: number;
  valide: boolean | null;
  mention: string | null;
  ues: UeResultat[];
}

export interface EnfantLicence {
  id_eleve: number;
  nom: string;
  classe: string;
  annee: string | null;
  publie: boolean;
  semestres: SemestreResultat[];
  dettes: UeResultat[];
  decision: string | null;
  code_decision?: string;
  moyenne: number | null;
  mention: string | null;
  credits: number | null;
  credits_acquis: number | null;
  releves: { libelle: string; url: string }[];
}

const DECISION: Record<string, { bg: string; fg: string }> = {
  admis: { bg: '#dcfce7', fg: '#166534' },
  admis_dettes: { bg: '#e0f2fe', fg: '#075985' },
};

const note = (n: number | null) => (n === null ? '—' : n.toFixed(2).replace('.', ','));

/** Licence (LMD) : résultats de l'enfant publiés après la délibération du jury, semestre par semestre. */
export default function LicenceParentSection({ enfants }: { enfants: EnfantLicence[] }) {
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
      <Text style={styles.sectionTitle}>Résultats de licence</Text>
      {enfants.map((e) => {
        const d = DECISION[e.code_decision ?? ''] ?? { bg: '#fef3c7', fg: '#92400e' };
        return (
          <View key={e.id_eleve} style={styles.card}>
            <Text style={styles.nom}>{e.nom}</Text>
            <Text style={styles.meta}>
              {e.classe}
              {e.annee ? ` · ${e.annee}` : ''}
            </Text>
            {!e.publie ? (
              <Text style={[styles.meta, { marginTop: 8 }]}>Les résultats seront publiés après la délibération du jury.</Text>
            ) : (
              <>
                <View style={styles.badges}>
                  {e.decision ? <Text style={[styles.badge, { backgroundColor: d.bg, color: d.fg }]}>{e.decision}</Text> : null}
                  <Text style={[styles.badge, { backgroundColor: '#e2e8f0', color: SURFACE.text }]}>
                    {e.credits_acquis}/{e.credits} crédits
                  </Text>
                </View>
                <Text style={styles.moyenne}>
                  Moyenne de l'année : {note(e.moyenne)}/20
                  {e.mention ? ` · Mention : ${e.mention}` : ''}
                </Text>
                {e.semestres.map((s) => (
                  <View key={s.semestre} style={styles.semestre}>
                    <Text style={styles.semestreTitre}>
                      {s.semestre} — {note(s.moyenne)}/20 · {s.credits_acquis}/{s.credits} crédits
                      {s.valide === true ? ' · Validé' : s.valide === false ? ' · Non validé' : ''}
                    </Text>
                    {s.ues.map((u) => (
                      <View key={`${s.semestre}-${u.code}`} style={styles.ligne}>
                        <Text style={styles.ue} numberOfLines={2}>
                          {u.code} {u.intitule}
                          {u.capitalisee ? ' (acquise avant)' : ''}
                        </Text>
                        <Text style={styles.note}>{note(u.moyenne)}</Text>
                        <Text
                          style={[
                            styles.obs,
                            u.statut === 'NA' ? { backgroundColor: '#fef3c7', color: '#92400e' } : { backgroundColor: '#dcfce7', color: '#166534' },
                          ]}>
                          {u.statut === 'NA' ? 'Non acquise' : u.statut === 'AC' ? 'Compensée' : 'Acquise'}
                        </Text>
                      </View>
                    ))}
                  </View>
                ))}
                {e.dettes.length > 0 ? (
                  <View style={styles.semestre}>
                    <Text style={styles.semestreTitre}>UE à rattraper (dettes)</Text>
                    {e.dettes.map((u) => (
                      <Text key={`dette-${u.code}`} style={styles.meta}>
                        {u.code} {u.intitule} : {note(u.moyenne)}/20 — {u.libelle}
                      </Text>
                    ))}
                  </View>
                ) : null}
                <View style={styles.actions}>
                  {e.releves.map((r) => (
                    <Button key={r.url} compact mode="outlined" icon="file-pdf-box" loading={enCours === r.url}
                      onPress={() => telecharger(r.url, `${r.libelle.toLowerCase().replace(/\s+/g, '-')}-${e.id_eleve}.pdf`)}>
                      {r.libelle}
                    </Button>
                  ))}
                </View>
              </>
            )}
          </View>
        );
      })}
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
  moyenne: { fontSize: 13, color: SURFACE.text, marginBottom: 4 },
  semestre: { marginTop: 8 },
  semestreTitre: { fontSize: 13, fontWeight: '700', color: SURFACE.text, marginBottom: 2 },
  ligne: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingVertical: 6, borderTopWidth: 1, borderTopColor: SURFACE.border },
  ue: { flex: 1, fontSize: 13, color: SURFACE.text },
  note: { width: 44, textAlign: 'right', fontWeight: '700', color: SURFACE.text },
  obs: { fontSize: 11, fontWeight: '700', borderRadius: 20, paddingHorizontal: 8, paddingVertical: 2, overflow: 'hidden' },
  actions: { flexDirection: 'row', gap: 8, marginTop: 10, flexWrap: 'wrap' },
});
