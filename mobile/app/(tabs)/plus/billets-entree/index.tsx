import { useMemo, useState } from 'react';
import { Alert, FlatList, StyleSheet, View } from 'react-native';
import { ActivityIndicator, Button, IconButton, Searchbar, SegmentedButtons, Text, TextInput } from 'react-native-paper';

import OfflineBanner from '@/components/OfflineBanner';
import SuccessSnackbar from '@/components/SuccessSnackbar';
import { useOffline } from '@/context/OfflineContext';
import { api, apiErrorMessage } from '@/lib/api';
import { downloadAndPrint } from '@/lib/downloadFile';
import { normaliserHeure } from '@/lib/heure';
import { useApiGet } from '@/lib/useApi';

/**
 * Billet d'entrée en classe (secondaire général), comme sur le web : le surveillant cherche l'élève arrivé en
 * retard, l'heure d'arrivée est déjà remplie, le billet s'imprime (A6 ou ticket thermique). Le retard compte comme
 * lors d'un appel de présence : note de conduite recalculée, parents avertis si le statut « Retard » le prévoit.
 */

interface EleveBillet {
  id_eleve: number;
  nom: string;
  matricule: string | null;
  classe: string;
}

interface Billet {
  id: number;
  heure: string;
  eleve: string;
  classe: string | null;
  motif: string;
}

interface Donnees {
  eleves: EleveBillet[];
  billets: Billet[];
  maintenant: string;
}

type Format = 'a6' | 'thermique';

function heureActuelle(): string {
  const d = new Date();
  return `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
}

export default function BilletsEntreeScreen() {
  const { isOnline } = useOffline();
  const { data, isLoading, error, reload } = useApiGet<Donnees>('/billets-entree', [], { cacheKey: 'billets-entree' });
  const [recherche, setRecherche] = useState('');
  const [eleve, setEleve] = useState<EleveBillet | null>(null);
  const [heure, setHeure] = useState(heureActuelle());
  const [motif, setMotif] = useState('');
  const [format, setFormat] = useState<Format>('a6');
  const [enCours, setEnCours] = useState(false);
  const [erreur, setErreur] = useState<string | null>(null);
  const [message, setMessage] = useState('');
  const [messageVisible, setMessageVisible] = useState(false);

  const trouves = useMemo(() => {
    const q = recherche.trim().toLowerCase();
    if (!data || q.length < 2) return [];
    return data.eleves
      .filter((e) => `${e.nom} ${e.matricule ?? ''} ${e.classe}`.toLowerCase().includes(q))
      .slice(0, 30);
  }, [data, recherche]);

  async function imprimer(id: number, choix: Format = format) {
    try {
      await downloadAndPrint(`/billets-entree/${id}${choix === 'thermique' ? '?format=thermique' : ''}`, `Billet_entree_${id}.pdf`);
    } catch (err) {
      setErreur(apiErrorMessage(err, 'Impossible d’ouvrir le billet.'));
    }
  }

  async function enregistrer() {
    if (!eleve) {
      setErreur('Choisissez l’élève.');
      return;
    }
    if (!isOnline) {
      setErreur('Le billet demande le réseau : le retard doit être enregistré avant d’imprimer.');
      return;
    }
    setErreur(null);
    setEnCours(true);
    try {
      const { data: reponse } = await api.post<{ message: string; id: number }>('/billets-entree', {
        id_eleve: eleve.id_eleve,
        heure: normaliserHeure(heure),
        motif: motif.trim() || null,
      });
      setMessage(`${reponse.message} Le billet s’ouvre pour impression.`);
      setMessageVisible(true);
      setEleve(null);
      setRecherche('');
      setMotif('');
      setHeure(heureActuelle());
      reload();
      await imprimer(reponse.id);
    } catch (err) {
      setErreur(apiErrorMessage(err, 'Impossible d’enregistrer le retard.'));
    } finally {
      setEnCours(false);
    }
  }

  function supprimer(billet: Billet) {
    Alert.alert('Supprimer ce billet ?', `Le retard de ${billet.eleve} sera retiré de ses contrôles (billet fait par erreur).`, [
      { text: 'Annuler', style: 'cancel' },
      {
        text: 'Supprimer',
        style: 'destructive',
        onPress: async () => {
          try {
            const { data: reponse } = await api.delete<{ message: string }>(`/billets-entree/${billet.id}`);
            setMessage(reponse.message);
            setMessageVisible(true);
            reload();
          } catch (err) {
            setErreur(apiErrorMessage(err, 'Impossible de supprimer ce billet.'));
          }
        },
      },
    ]);
  }

  if (isLoading && !data) return <ActivityIndicator style={styles.spinner} size="large" />;
  if (!data) return <Text style={styles.erreur}>{error ?? 'Billet d’entrée indisponible.'}</Text>;

  const entete = (
    <View>
      <OfflineBanner />
      <Text style={styles.intro}>Élève arrivé en retard : cherchez-le, vérifiez l’heure, le billet s’imprime.</Text>

      {eleve ? (
        <View style={styles.choisi}>
          <View style={styles.flex}>
            <Text style={styles.nom}>{eleve.nom}</Text>
            <Text style={styles.meta}>
              {eleve.classe}
              {eleve.matricule ? ` · ${eleve.matricule}` : ''}
            </Text>
          </View>
          <IconButton icon="close" onPress={() => setEleve(null)} accessibilityLabel="Changer d’élève" />
        </View>
      ) : (
        <>
          <Searchbar placeholder="Nom, matricule ou classe" value={recherche} onChangeText={setRecherche} style={styles.recherche} />
          {recherche.trim().length >= 2 && trouves.length === 0 ? <Text style={styles.meta}>Aucun élève trouvé.</Text> : null}
          {trouves.map((e) => (
            <Button key={e.id_eleve} mode="text" onPress={() => setEleve(e)} contentStyle={styles.resultat} style={styles.resultatBouton}>
              {`${e.nom} · ${e.classe}${e.matricule ? ` · ${e.matricule}` : ''}`}
            </Button>
          ))}
        </>
      )}

      <View style={styles.ligne}>
        <TextInput
          mode="outlined"
          label="Heure d’arrivée"
          value={heure}
          onChangeText={setHeure}
          onBlur={() => setHeure(normaliserHeure(heure))}
          keyboardType="numbers-and-punctuation"
          style={styles.heure}
        />
        <TextInput mode="outlined" label="Motif (facultatif)" value={motif} onChangeText={setMotif} maxLength={150} style={styles.flex} />
      </View>
      <SegmentedButtons
        value={format}
        onValueChange={(v) => setFormat(v as Format)}
        buttons={[
          { value: 'a6', label: 'Billet A6', icon: 'file-document-outline' },
          { value: 'thermique', label: 'Ticket thermique', icon: 'receipt' },
        ]}
        style={styles.format}
      />
      {erreur ? <Text style={styles.erreur}>{erreur}</Text> : null}
      <Button mode="contained" icon="printer" onPress={enregistrer} loading={enCours} disabled={enCours || !eleve} style={styles.bouton}>
        Enregistrer le retard et imprimer
      </Button>

      <Text style={styles.titre}>Billets du jour ({data.billets.length})</Text>
      {data.billets.length === 0 ? <Text style={styles.meta}>Aucun billet aujourd’hui.</Text> : null}
    </View>
  );

  return (
    <>
      <FlatList
        data={data.billets}
        keyExtractor={(b) => String(b.id)}
        ListHeaderComponent={entete}
        keyboardShouldPersistTaps="handled"
        contentContainerStyle={styles.content}
        onRefresh={reload}
        refreshing={isLoading}
        renderItem={({ item }) => (
          <View style={styles.billet}>
            <Text style={styles.billetHeure}>{item.heure}</Text>
            <View style={styles.flex}>
              <Text style={styles.nom}>{item.eleve}</Text>
              <Text style={styles.meta}>
                {item.classe ?? '—'}
                {item.motif ? ` · ${item.motif}` : ''}
              </Text>
            </View>
            <IconButton icon="printer" onPress={() => imprimer(item.id)} accessibilityLabel="Réimprimer le billet" />
            <IconButton icon="delete-outline" iconColor="#d33" onPress={() => supprimer(item)} accessibilityLabel="Supprimer le billet" />
          </View>
        )}
      />
      <SuccessSnackbar visible={messageVisible} message={message} onDismiss={() => setMessageVisible(false)} />
    </>
  );
}

const styles = StyleSheet.create({
  content: { padding: 16, paddingBottom: 40 },
  spinner: { marginTop: 40 },
  intro: { marginBottom: 12, opacity: 0.8 },
  recherche: { marginBottom: 6 },
  resultat: { justifyContent: 'flex-start' },
  resultatBouton: { alignItems: 'flex-start' },
  choisi: {
    flexDirection: 'row',
    alignItems: 'center',
    borderWidth: 1,
    borderColor: 'rgba(128,128,128,0.35)',
    borderRadius: 12,
    paddingLeft: 12,
    marginBottom: 8,
  },
  flex: { flex: 1 },
  nom: { fontWeight: '700' },
  meta: { opacity: 0.65, fontSize: 12, marginTop: 2 },
  ligne: { flexDirection: 'row', gap: 10, marginTop: 10 },
  heure: { width: 120 },
  format: { marginTop: 12 },
  erreur: { color: '#d33', marginTop: 10, textAlign: 'center' },
  bouton: { marginTop: 14 },
  titre: { fontSize: 15, fontWeight: '700', marginTop: 24, marginBottom: 8 },
  billet: {
    flexDirection: 'row',
    alignItems: 'center',
    borderBottomWidth: StyleSheet.hairlineWidth,
    borderColor: 'rgba(128,128,128,0.35)',
    paddingVertical: 4,
    gap: 8,
  },
  billetHeure: { fontWeight: '700', width: 52 },
});
