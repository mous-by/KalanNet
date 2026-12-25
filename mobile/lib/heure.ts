/**
 * « 8h », « 08h00 », « 8.30 », « 8:00 » → « 08:00 » (format attendu par le serveur).
 * Une saisie illisible est rendue telle quelle : le serveur dira ce qui ne va pas.
 */
export function normaliserHeure(valeur: string): string {
  const m = valeur.trim().match(/^(\d{1,2})\s*[:hH.]?\s*(\d{2})?(?::\d{2})?$/);
  if (!m) return valeur.trim();
  const h = Number(m[1]);
  const min = Number(m[2] ?? 0);
  if (h > 23 || min > 59) return valeur.trim();
  return `${String(h).padStart(2, '0')}:${String(min).padStart(2, '0')}`;
}
