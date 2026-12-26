import Constants from 'expo-constants';
import * as Notifications from 'expo-notifications';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { api } from './api';
import { deviceName } from './device';

const JETON_KEY = 'kalannet_jeton_push';

// Application ouverte : la notification s'affiche quand même en bannière.
Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowBanner: true,
    shouldShowList: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
});

/**
 * Inscrit ce téléphone pour recevoir les notifications de KalanNet, même
 * application fermée. Ne fait jamais échouer la connexion : sans
 * autorisation ou sans réseau, on réessaiera à la prochaine ouverture.
 */
export async function enregistrerAppareil(): Promise<void> {
  if (Platform.OS === 'web') return;
  try {
    if (Platform.OS === 'android') {
      // Doit précéder la demande d'autorisation sur Android 13 et plus.
      await Notifications.setNotificationChannelAsync('default', {
        name: 'KalanNet',
        importance: Notifications.AndroidImportance.HIGH,
        vibrationPattern: [0, 250, 250, 250],
      });
    }

    let { status } = await Notifications.getPermissionsAsync();
    if (status !== 'granted') {
      ({ status } = await Notifications.requestPermissionsAsync());
    }
    if (status !== 'granted') return;

    const projectId = Constants?.expoConfig?.extra?.eas?.projectId ?? Constants?.easConfig?.projectId;
    if (!projectId) return;
    const jeton = (await Notifications.getExpoPushTokenAsync({ projectId })).data;

    await api.post('/push/jeton', { jeton, appareil: deviceName() });
    await SecureStore.setItemAsync(JETON_KEY, jeton);
  } catch {
    // Silencieux : les notifications restent visibles dans l'application.
  }
}

/** Jeton de ce téléphone, envoyé à la déconnexion pour qu'il ne reçoive plus rien. */
export async function jetonDeLAppareil(): Promise<string | null> {
  if (Platform.OS === 'web') return null;
  try {
    return await SecureStore.getItemAsync(JETON_KEY);
  } catch {
    return null;
  }
}

export async function oublierJeton(): Promise<void> {
  if (Platform.OS === 'web') return;
  try {
    await SecureStore.deleteItemAsync(JETON_KEY);
  } catch {
    // rien à faire
  }
}
