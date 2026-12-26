import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import { api, registerMaintenanceHandler, registerUnauthorizedHandler } from '../lib/api';
import { clearToken, getToken, setToken } from '../lib/storage';
import { deviceId, deviceName } from '../lib/device';
import { enregistrerAppareil, jetonDeLAppareil, oublierJeton } from '../lib/notificationsPush';
import { AccountChoice, LoginResponse, User, isLoginSuccess } from '../types/api';

interface AuthContextValue {
  user: User | null;
  isLoading: boolean;
  subscriptionBlocked: boolean;
  maintenanceMessage: string | null;
  pendingAccounts: AccountChoice[] | null;
  login: (identifier: string, pwd: string) => Promise<void>;
  selectSchool: (idUtilisateur: number, idEcole: number, selectionToken?: string) => Promise<void>;
  logout: () => Promise<void>;
  cancelSchoolSelection: () => void;
  refreshUser: () => Promise<void>;
}

const AuthContext = createContext<AuthContextValue | undefined>(undefined);

async function applyLoginResult(
  response: Awaited<ReturnType<typeof api.post<LoginResponse>>>['data'],
  setUser: (user: User) => void,
  setSubscriptionBlocked: (blocked: boolean) => void
) {
  if (isLoginSuccess(response)) {
    await setToken(response.token);
    setUser(response.user);
    setSubscriptionBlocked(response.subscription_blocked);
    return null;
  }
  return response.accounts;
}

export function AuthProvider({ children }: { children: React.ReactNode }) {
  const [user, setUser] = useState<User | null>(null);
  const [isLoading, setIsLoading] = useState(true);
  const [subscriptionBlocked, setSubscriptionBlocked] = useState(false);
  const [maintenanceMessage, setMaintenanceMessage] = useState<string | null>(null);
  const [pendingAccounts, setPendingAccounts] = useState<AccountChoice[] | null>(null);

  const logout = useCallback(async () => {
    const jetonPush = await jetonDeLAppareil();
    try {
      // Le jeton de notifications part avec la déconnexion : ce téléphone ne reçoit plus rien pour ce compte.
      await api.post('/auth/logout', jetonPush ? { jeton_push: jetonPush } : {});
    } catch {
      // best-effort: even if the network call fails, clear the local session
    }
    await oublierJeton();
    await clearToken();
    setUser(null);
    setSubscriptionBlocked(false);
  }, []);

  // Une fois connecté (ou session retrouvée), ce téléphone s'inscrit aux notifications.
  const userId = user?.id;
  useEffect(() => {
    if (userId) enregistrerAppareil();
  }, [userId]);

  useEffect(() => {
    registerUnauthorizedHandler(() => {
      setUser(null);
      setSubscriptionBlocked(false);
    });
    registerMaintenanceHandler((message) => setMaintenanceMessage(message));
  }, []);

  useEffect(() => {
    (async () => {
      const token = await getToken();
      if (!token) {
        setIsLoading(false);
        return;
      }
      try {
        const { data } = await api.get<{ user: User; subscription_blocked: boolean }>('/auth/me');
        setUser(data.user);
        setSubscriptionBlocked(data.subscription_blocked);
      } catch {
        await clearToken();
      } finally {
        setIsLoading(false);
      }
    })();
  }, []);

  const login = useCallback(async (identifier: string, pwd: string) => {
    const { data } = await api.post<LoginResponse>('/auth/login', {
      identifier,
      pwd,
      device_name: deviceName(),
      device_id: await deviceId(),
    });
    const accounts = await applyLoginResult(data, setUser, setSubscriptionBlocked);
    setPendingAccounts(accounts);
  }, []);

  const selectSchool = useCallback(async (idUtilisateur: number, idEcole: number, selectionToken?: string) => {
    const { data } = await api.post<LoginResponse>('/auth/select-school', {
      id_utilisateur: idUtilisateur,
      id_ecole: idEcole,
      selection_token: selectionToken,
      device_name: deviceName(),
      device_id: await deviceId(),
    });
    await applyLoginResult(data, setUser, setSubscriptionBlocked);
    setPendingAccounts(null);
  }, []);

  const cancelSchoolSelection = useCallback(() => setPendingAccounts(null), []);

  const refreshUser = useCallback(async () => {
    const { data } = await api.get<{ user: User; subscription_blocked: boolean }>('/auth/me');
    setUser(data.user);
    setSubscriptionBlocked(data.subscription_blocked);
  }, []);

  const value = useMemo(
    () => ({ user, isLoading, subscriptionBlocked, maintenanceMessage, pendingAccounts, login, selectSchool, logout, cancelSchoolSelection, refreshUser }),
    [user, isLoading, subscriptionBlocked, maintenanceMessage, pendingAccounts, login, selectSchool, logout, cancelSchoolSelection, refreshUser]
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used within an AuthProvider');
  return context;
}
