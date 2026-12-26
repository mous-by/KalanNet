import AsyncStorage from '@react-native-async-storage/async-storage';
import { ReactNode, useCallback, useEffect, useRef, useState } from 'react';
import { AppState, Linking, StyleSheet, Text, View } from 'react-native';
import { Button, Dialog, Portal } from 'react-native-paper';

import { useLocale } from '@/context/LocaleContext';
import { API_URL } from '@/lib/api';
import { comparerVersions, versionInstallee } from '@/lib/versionMobile';

/*
 * Mise à jour depuis le Play Store, annoncée par le serveur (/version-mobile) :
 * - version installée < version_min : écran bloquant, un seul bouton « Mettre à jour » ;
 * - version installée < version_derniere : fenêtre « Mettre à jour » / « Plus tard »
 *   (reproposée le lendemain).
 * Vérifié à l'ouverture et à chaque retour dans l'application (au plus toutes
 * les 30 minutes). Sans réseau ou si le serveur ne répond pas : rien ne bloque.
 */
const REPORT_CLE = 'kalannet_maj_reportee';
const REPORT_DUREE = 24 * 60 * 60 * 1000;
const INTERVALLE = 30 * 60 * 1000;

interface Versions {
  version_min: string;
  version_derniere: string;
  android?: { market?: string; web?: string };
}

type Etat = { type: 'ok' } | { type: 'conseillee' | 'obligatoire'; versions: Versions };

async function lireVersions(): Promise<Versions | null> {
  const controle = new AbortController();
  const minuterie = setTimeout(() => controle.abort(), 8000);
  try {
    const reponse = await fetch(`${API_URL}/version-mobile`, { headers: { Accept: 'application/json' }, signal: controle.signal });
    if (!reponse.ok) return null;
    const d = (await reponse.json()) as Versions;
    return d && typeof d.version_min === 'string' && typeof d.version_derniere === 'string' ? d : null;
  } catch {
    return null;
  } finally {
    clearTimeout(minuterie);
  }
}

async function ouvrirStore(versions: Versions) {
  const market = versions.android?.market ?? 'market://details?id=com.kalannet.mobile';
  const web = versions.android?.web ?? 'https://play.google.com/store/apps/details?id=com.kalannet.mobile';
  try {
    await Linking.openURL(market);
  } catch {
    await Linking.openURL(web).catch(() => {});
  }
}

export default function ControleVersion({ children }: { children: ReactNode }) {
  const { t } = useLocale();
  const [etat, setEtat] = useState<Etat>({ type: 'ok' });
  const derniereVerification = useRef(0);
  const installee = versionInstallee();

  const verifier = useCallback(async () => {
    if (Date.now() - derniereVerification.current < INTERVALLE) return;
    derniereVerification.current = Date.now();
    const versions = await lireVersions();
    if (!versions) {
      // Pas de réponse : on réessaiera au prochain retour dans l'application.
      derniereVerification.current = 0;
      return;
    }
    if (comparerVersions(installee, versions.version_min) < 0) {
      setEtat({ type: 'obligatoire', versions });
      return;
    }
    if (comparerVersions(installee, versions.version_derniere) < 0) {
      const report = await AsyncStorage.getItem(REPORT_CLE).catch(() => null);
      const [version, quand] = (report ?? '').split('|');
      if (version === versions.version_derniere && Date.now() - Number(quand) < REPORT_DUREE) return;
      setEtat({ type: 'conseillee', versions });
      return;
    }
    setEtat({ type: 'ok' });
  }, [installee]);

  useEffect(() => {
    verifier();
    const abonnement = AppState.addEventListener('change', (statut) => {
      if (statut === 'active') verifier();
    });
    return () => abonnement.remove();
  }, [verifier]);

  const plusTard = useCallback(async () => {
    if (etat.type === 'conseillee') {
      await AsyncStorage.setItem(REPORT_CLE, `${etat.versions.version_derniere}|${Date.now()}`).catch(() => {});
    }
    setEtat({ type: 'ok' });
  }, [etat]);

  const ligneVersion = (nouvelle: string) =>
    t('maj.version').replace(':actuelle', installee).replace(':nouvelle', nouvelle);

  if (etat.type === 'obligatoire') {
    return (
      <View style={styles.bloquant}>
        <View style={styles.carte}>
          <Text style={styles.icone}>⬆️</Text>
          <Text style={styles.titre}>{t('maj.obligatoire_titre')}</Text>
          <Text style={styles.message}>{t('maj.obligatoire_message')}</Text>
          <Text style={styles.version}>{ligneVersion(etat.versions.version_derniere)}</Text>
          <Button mode="contained" icon="google-play" style={styles.bouton} contentStyle={styles.boutonContenu} onPress={() => ouvrirStore(etat.versions)}>
            {t('maj.bouton')}
          </Button>
        </View>
      </View>
    );
  }

  return (
    <>
      {children}
      <Portal>
        <Dialog visible={etat.type === 'conseillee'} onDismiss={plusTard}>
          <Dialog.Icon icon="update" />
          <Dialog.Title style={styles.centre}>{t('maj.titre')}</Dialog.Title>
          <Dialog.Content>
            <Text style={styles.texteDialogue}>{t('maj.message')}</Text>
            {etat.type === 'conseillee' && <Text style={styles.versionDialogue}>{ligneVersion(etat.versions.version_derniere)}</Text>}
          </Dialog.Content>
          <Dialog.Actions style={styles.actions}>
            <Button onPress={plusTard}>{t('maj.plus_tard')}</Button>
            <Button mode="contained" icon="google-play" onPress={() => etat.type === 'conseillee' && ouvrirStore(etat.versions)}>
              {t('maj.bouton')}
            </Button>
          </Dialog.Actions>
        </Dialog>
      </Portal>
    </>
  );
}

const styles = StyleSheet.create({
  bloquant: { flex: 1, backgroundColor: '#0f172a', alignItems: 'center', justifyContent: 'center', padding: 24 },
  carte: { width: '100%', maxWidth: 360, backgroundColor: '#ffffff', borderRadius: 16, padding: 28, alignItems: 'center' },
  icone: { fontSize: 44, marginBottom: 8 },
  titre: { fontSize: 20, fontWeight: '800', color: '#0f172a', marginBottom: 10, textAlign: 'center' },
  message: { fontSize: 15, color: '#334155', textAlign: 'center', lineHeight: 22 },
  version: { fontSize: 13, color: '#64748b', marginTop: 12, textAlign: 'center' },
  bouton: { marginTop: 20, alignSelf: 'stretch' },
  boutonContenu: { paddingVertical: 6 },
  centre: { textAlign: 'center' },
  texteDialogue: { fontSize: 15, lineHeight: 22 },
  versionDialogue: { fontSize: 13, color: '#64748b', marginTop: 10 },
  actions: { justifyContent: 'space-between' },
});
