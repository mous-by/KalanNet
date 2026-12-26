import Constants from 'expo-constants';

/** Version de l'application installée (celle de app.json au moment du build). */
export function versionInstallee(): string {
  return Constants.expoConfig?.version ?? '0.0.0';
}

/** Compare deux versions « 1.0.4 » : négatif si a < b, 0 si égales, positif si a > b. */
export function comparerVersions(a: string, b: string): number {
  const pa = a.split('.').map((n) => parseInt(n, 10) || 0);
  const pb = b.split('.').map((n) => parseInt(n, 10) || 0);
  for (let i = 0; i < Math.max(pa.length, pb.length); i++) {
    const d = (pa[i] ?? 0) - (pb[i] ?? 0);
    if (d !== 0) return d;
  }
  return 0;
}
