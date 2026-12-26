import * as Notifications from 'expo-notifications';
import { useRouter } from 'expo-router';
import { useEffect } from 'react';
import { Platform } from 'react-native';

import { useAuth } from '@/context/AuthContext';

/**
 * Appui sur une notification (application ouverte, en arrière-plan ou
 * fermée) : ouvre l'écran Notifications une fois l'utilisateur connecté.
 */
export default function OuvertureNotification() {
  if (Platform.OS === 'web') return null;
  return <Ecouteur />;
}

function Ecouteur() {
  const reponse = Notifications.useLastNotificationResponse();
  const { user } = useAuth();
  const router = useRouter();

  useEffect(() => {
    if (!user || !reponse) return;
    if (reponse.actionIdentifier !== Notifications.DEFAULT_ACTION_IDENTIFIER) return;
    router.push('/notifications');
    Notifications.clearLastNotificationResponseAsync().catch(() => {});
  }, [reponse, user, router]);

  return null;
}
