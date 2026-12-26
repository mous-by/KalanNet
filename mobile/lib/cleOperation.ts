import { useCallback, useRef } from 'react';

/**
 * Clé unique d'un envoi de paiement (« cle_operation » côté serveur).
 * Le même envoi renvoyé — réponse perdue sur un réseau lent, file hors ligne
 * rejouée — n'est enregistré qu'une fois. On garde la clé tant que le serveur
 * n'a pas répondu ; on en prend une nouvelle dès qu'il a répondu.
 */
export function nouvelleCleOperation(): string {
  const hasard = () => Math.random().toString(36).slice(2, 10);
  return `m${Date.now().toString(36)}${hasard()}${hasard()}`.slice(0, 64);
}

export function useCleOperation(): [() => string, () => void] {
  const cle = useRef<string>(nouvelleCleOperation());
  const lire = useCallback(() => cle.current, []);
  const renouveler = useCallback(() => {
    cle.current = nouvelleCleOperation();
  }, []);
  return [lire, renouveler];
}
