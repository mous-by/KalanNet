/**
 * Analyse du texte lu sur un reçu Mobile Money (Orange Money, Wave, MobiCash) : montant envoyé,
 * numéro qui a reçu l'argent et identifiant de la transaction.
 * Même logique que le site (public/assets/js/analyse-recu.js) : toute correction se fait des deux côtés.
 */

export type LectureRecu = {
  /** Montant envoyé, sans les frais ni le solde. */
  montant?: number;
  numeroDestinataire?: string;
  numeroConnu: boolean;
  idTransaction?: string;
  canal?: 'ORANGE_MONEY' | 'WAVE' | 'MOBICASH';
  texte: string;
};

const MOT_A_EVITER = /(solde|balance|commission|frais|fee|taxe)\W*(?:\w+\W+){0,4}$/i;
const MOT_ENVOI = /(envoy|transf|pay[ée]|paiement|montant|d[ée]bit|re[çc]u|depot|d[ée]p[ôo]t)/i;

const versNombre = (brut: string): number | undefined => {
  // « 5 000 », « 5.000 », « 5,000 » ou « 5000,00 » => 5000
  const sansDecimales = brut.trim().replace(/[.,]\d{1,2}$/, '');
  const chiffres = sansDecimales.replace(/[\s.,]/g, '');
  if (!/^\d+$/.test(chiffres)) return undefined;
  const n = Number(chiffres);
  return n > 0 ? n : undefined;
};

const chiffresSeuls = (s: string) => s.replace(/\D/g, '');

/** Identifiant comparable malgré les erreurs de lecture courantes (O/0, I/1, espaces, points). */
export const normaliserIdRecu = (id: string) =>
  id.toUpperCase().replace(/[^A-Z0-9]/g, '').replace(/O/g, '0').replace(/[IL]/g, '1');

export function analyserTexteRecu(texteBrut: string, numerosService: string[] = []): LectureRecu {
  const texte = (texteBrut || '').replace(/\s+/g, ' ').trim();
  const resultat: LectureRecu = { numeroConnu: false, texte: texteBrut || '' };

  // Montant envoyé : un nombre suivi de FCFA / F CFA / XOF / F, qui n'est ni le solde ni les frais.
  const montants = [...texte.matchAll(/(\d{1,3}(?:[ .,]\d{3})+|\d+)(?:[.,]\d{1,2})?\s*(?:F\s?CFA|FCFA|XOF|F)(?![A-Za-z])/gi)];
  const candidats = montants
    .map((m) => ({ valeur: versNombre(m[1]), avant: texte.slice(Math.max(0, (m.index ?? 0) - 40), m.index ?? 0) }))
    .filter((c) => c.valeur !== undefined && !MOT_A_EVITER.test(c.avant));
  const prefere = candidats.find((c) => MOT_ENVOI.test(c.avant)) || candidats[0];
  if (prefere) resultat.montant = prefere.valeur;

  // Numéro destinataire : d'abord l'un des numéros du service, même écrit « 74 74 56 69 ».
  for (const numero of numerosService) {
    const ch = chiffresSeuls(numero).slice(-8);
    if (ch.length < 8) continue;
    if (new RegExp(ch.split('').join('[\\s.]?')).test(texte)) {
      resultat.numeroDestinataire = ch;
      resultat.numeroConnu = true;
      break;
    }
  }
  if (!resultat.numeroDestinataire) {
    const m = texte.match(/(?:\bau|\bà|\ba|\bvers|\bto|destinataire|b[ée]n[ée]ficiaire)\s*:?\s*(?:\+?223\s?)?((?:\d[\s.]?){8})(?!\d)/i);
    if (m) resultat.numeroDestinataire = chiffresSeuls(m[1]);
  }

  // Identifiant de transaction ; lu à moitié (moins de 12 caractères ou moins de 3 chiffres), il est ignoré.
  const JETON = '([A-Z0-9][A-Z0-9.,\\-]{5,}(?:\\s[A-Z0-9.,\\-]*\\d[A-Z0-9.,\\-]*)?)';
  for (const motCle of ['trans(?:action)?\\s*id', 'id', 'r[ée]f(?:[ée]rence)?(?:\\s*transfert)?']) {
    const m = texte.match(new RegExp(`\\b${motCle}\\s*[:.,]?\\s*${JETON}`, 'i'));
    if (!m) continue;
    const normalise = normaliserIdRecu(m[1]);
    if (normalise.length >= 12 && (normalise.match(/\d/g) || []).length >= 3) {
      resultat.idTransaction = normalise;
      break;
    }
  }

  if (/orange|\bOFM\b|\bOM\b/i.test(texte)) resultat.canal = 'ORANGE_MONEY';
  else if (/wave/i.test(texte)) resultat.canal = 'WAVE';
  else if (/moov|mobicash|malitel/i.test(texte)) resultat.canal = 'MOBICASH';

  return resultat;
}
