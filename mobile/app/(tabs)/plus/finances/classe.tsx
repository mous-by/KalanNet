import { useMemo, useState } from 'react';
import { ScrollView, StyleSheet, View } from 'react-native';
import { ActivityIndicator, Checkbox, Chip, Text, TextInput } from 'react-native-paper';

import DateField from '@/components/DateField';
import ImpressionRecusDialog, { RecuAImprimer } from '@/components/ImpressionRecusDialog';
import OfflineBanner from '@/components/OfflineBanner';
import requiredLabel from '@/components/RequiredLabel';
import SelectField from '@/components/SelectField';
import SubmitButton from '@/components/SubmitButton';
import { useAuth } from '@/context/AuthContext';
import { useLocale } from '@/context/LocaleContext';
import { useOffline } from '@/context/OfflineContext';
import { api, apiErrorMessage, isNetworkError } from '@/lib/api';
import { useCleOperation } from '@/lib/cleOperation';
import { formatMontant } from '@/lib/currency';
import { useApiGet } from '@/lib/useApi';
import { AnneeScolaire, Classe, Trimestre } from '@/types/api';

interface ParentPayeur {
  id_parent: number;
  nom_prenom_parent: string;
  telephone_parent: string | null;
}

interface PaymentRow {
  eleve: { id_eleve: number; prenom_eleve: string; nom_eleve: string };
  id_planification: number | null;
  motif: string | null;
  montant_total: number;
  montant_deja_paye: number;
  reste_a_payer: number;
  a_payer_maintenant?: number;
  pris_en_charge_etat?: boolean;
  tranche?: {
    soldees: number;
    total: number;
    en_retard: boolean;
    courante: { libelle: string; reste: number; date_limite: string; en_retard: boolean } | null;
  } | null;
  parents: ParentPayeur[];
}

interface PaiementsContext {
  classes: Classe[];
  annees: AnneeScolaire[];
  trimestres: Trimestre[];
  caisse: { id_caisse: number } | null;
  is_public_school: boolean;
  rows: PaymentRow[] | null;
}

interface RowEntry {
  selected: boolean;
  motif: string;
  montant: string;
  parentId: number | null;
  autreNom: string;
  autreTelephone: string;
}

export default function PaiementClasseScreen() {
  const { user } = useAuth();
  const { t } = useLocale();
  const { isOnline, enqueueAction } = useOffline();

  const TYPE_TABS_PRIVATE = [
    { value: '', label: t('finances.tab_tous') },
    { value: 'trimestriel', label: t('finances.tab_trimestriel') },
    { value: 'mensuel', label: t('finances.tab_mensuel') },
    { value: 'annuel', label: t('finances.tab_annuel') },
    { value: 'tranche', label: t('finances.tab_tranche') },
  ];

  const TYPE_TABS_PUBLIC = [
    { value: '', label: t('finances.tab_tous') },
    { value: 'cooperative', label: t('finances.tab_cooperative') },
  ];
  const [idClasse, setIdClasse] = useState<number | null>(null);
  const [idAnnee, setIdAnnee] = useState<number | null>(null);
  const [idTrimestre, setIdTrimestre] = useState<number | null>(null);
  const [typePlanification, setTypePlanification] = useState('');
  const [date, setDate] = useState<string | null>(new Date().toISOString().slice(0, 10));
  const [entries, setEntries] = useState<Record<number, RowEntry>>({});
  const [error, setError] = useState<string | null>(null);
  const [success, setSuccess] = useState<string | null>(null);
  const [recus, setRecus] = useState<RecuAImprimer[] | null>(null);
  const [isSubmitting, setIsSubmitting] = useState(false);
  // Même clé tant que le serveur n'a pas répondu : un renvoi n'enregistre pas deux fois.
  const [cleOperation, renouvelerCle] = useCleOperation();

  const endpoint = useMemo(() => {
    const params = new URLSearchParams();
    if (idClasse) params.set('id_classe', String(idClasse));
    if (idAnnee) params.set('id_annee', String(idAnnee));
    if (typePlanification) params.set('type_planification', typePlanification);
    const query = params.toString();
    return query ? `/finances/paiements?${query}` : '/finances/paiements';
  }, [idClasse, idAnnee, typePlanification]);

  const { data, isLoading, error: loadError } = useApiGet<PaiementsContext>(endpoint, [endpoint], { cacheKey: endpoint });

  const classeOptions = (data?.classes ?? []).map((c) => ({ value: c.id_classe, label: c.nom_classe }));
  const anneeOptions = (data?.annees ?? []).map((a) => ({ value: a.id_anneeScolaire, label: a.annee }));
  const trimestreOptions = (data?.trimestres ?? []).map((tr) => ({ value: tr.id_trimestre, label: tr.nom_trimestre ?? t('finances.trimestre_option').replace(':n', String(tr.id_trimestre)) }));
  const typeTabs = data?.is_public_school ? TYPE_TABS_PUBLIC : TYPE_TABS_PRIVATE;

  function entryFor(row: PaymentRow): RowEntry {
    if (entries[row.eleve.id_eleve]) return entries[row.eleve.id_eleve];
    return {
      selected: false,
      motif: row.motif ?? '',
      montant: String(row.a_payer_maintenant ?? row.reste_a_payer),
      parentId: null,
      autreNom: '',
      autreTelephone: '',
    };
  }

  function updateEntry(idEleve: number, row: PaymentRow, patch: Partial<RowEntry>) {
    setEntries((prev) => ({ ...prev, [idEleve]: { ...entryFor(row), ...patch } }));
  }

  async function handleSubmit() {
    if (!idClasse || !idAnnee || !idTrimestre || !date || !data?.rows) {
      setError(t('finances.select_all_required'));
      return;
    }
    const rows = data.rows
      .filter((row) => entryFor(row).selected)
      .map((row) => {
        const entry = entryFor(row);
        return {
          id_eleve: row.eleve.id_eleve,
          id_planification: row.id_planification,
          motif: entry.motif,
          montant_recu: Number(entry.montant) || 0,
          parent_id: entry.parentId,
          autre_personne_nom: entry.parentId ? null : entry.autreNom || null,
          autre_personne_telephone: entry.parentId ? null : entry.autreTelephone || null,
        };
      });

    if (rows.length === 0) {
      setError(t('finances.select_one_student'));
      return;
    }

    const payload = {
      id_classe: idClasse,
      id_annee: idAnnee,
      id_trimestre: idTrimestre,
      date_paiement: date,
      type_planification: typePlanification || null,
      rows,
      cle_operation: cleOperation(),
    };

    setError(null);
    setSuccess(null);
    setIsSubmitting(true);
    try {
      if (!isOnline) {
        const classeLabel = data?.classes.find((c) => c.id_classe === idClasse)?.nom_classe ?? '';
        await enqueueAction({
          kind: 'paiement_classe',
          label: `${classeLabel} · ${rows.length} élève(s) · ${date}`,
          endpoint: '/finances/paiements/groupes',
          method: 'post',
          payload,
        });
        renouvelerCle();
        setSuccess(t('finances.offline_success').replace(':count', String(rows.length)));
        setEntries({});
        return;
      }
      const { data: response } = await api.post('/finances/paiements/groupes', payload);
      renouvelerCle();
      // Reçus des paiements créés, proposés à l'impression (serveur : created_payment_ids).
      const ids: number[] = response.created_payment_ids ?? [];
      if (ids.length) setRecus(ids.map((id) => ({ id, libelle: t('recu.numero').replace(':id', String(id)) })));
      setSuccess(
        t('finances.online_success').replace(':count', String(response.created)) +
          (response.errors?.length ? t('finances.ignored_lines_suffix').replace(':count', String(response.errors.length)) : '')
      );
      setEntries({});
    } catch (err) {
      // Le serveur a répondu (refus, contrôle) : le prochain envoi est un nouvel envoi.
      if (!isNetworkError(err)) renouvelerCle();
      setError(apiErrorMessage(err, t('finances.save_error_plural')));
    } finally {
      setIsSubmitting(false);
    }
  }

  return (
    <ScrollView contentContainerStyle={styles.content}>
      <OfflineBanner />
      <SelectField label={requiredLabel(t('eleves.label_classe'))} value={idClasse} options={classeOptions} onChange={(v) => setIdClasse(v as number)} />
      <SelectField label={requiredLabel(t('finances.label_annee'))} value={idAnnee} options={anneeOptions} onChange={(v) => setIdAnnee(v as number)} />
      <SelectField label={requiredLabel(t('finances.label_trimestre'))} value={idTrimestre} options={trimestreOptions} onChange={(v) => setIdTrimestre(v as number)} />
      <DateField label={requiredLabel(t('finances.label_date_paiement'))} value={date} onChange={setDate} />

      <View style={styles.tabsRow}>
        {typeTabs.map((tab) => (
          <Chip key={tab.value} selected={typePlanification === tab.value} onPress={() => setTypePlanification(tab.value)} style={styles.tabChip}>
            {tab.label}
          </Chip>
        ))}
      </View>

      {!data?.caisse ? <Text style={styles.warning}>{t('finances.need_caisse')}</Text> : null}

      {isLoading ? (
        <ActivityIndicator style={styles.spinner} size="large" />
      ) : loadError ? (
        <Text style={styles.error}>{loadError}</Text>
      ) : !idClasse || !idAnnee ? (
        <Text style={styles.empty}>{t('finances.choose_classe_annee')}</Text>
      ) : (data?.rows ?? []).length === 0 ? (
        <Text style={styles.empty}>{t('finances.empty_students_selection')}</Text>
      ) : (
        <>
          {data!.rows!.map((row) => {
            const entry = entryFor(row);
            const parentOptions = [
              { value: 0, label: t('finances.autre_personne') },
              ...row.parents.map((p) => ({ value: p.id_parent, label: p.nom_prenom_parent })),
            ];
            return (
              <View key={row.eleve.id_eleve} style={styles.studentRow}>
                <View style={styles.studentHeader}>
                  <Checkbox
                    status={entry.selected ? 'checked' : 'unchecked'}
                    disabled={row.pris_en_charge_etat}
                    onPress={() => updateEntry(row.eleve.id_eleve, row, { selected: !entry.selected })}
                  />
                  <View style={styles.studentHeaderText}>
                    <Text style={styles.studentName}>
                      {row.eleve.prenom_eleve} {row.eleve.nom_eleve}
                    </Text>
                    {row.pris_en_charge_etat ? <Text style={styles.priseEnCharge}>{t('finances.pris_en_charge_etat')}</Text> : null}
                    <Text style={styles.studentMeta}>
                      {t('finances.total_reste')
                        .replace(':total', formatMontant(row.montant_total, user))
                        .replace(':reste', formatMontant(row.reste_a_payer, user))}
                    </Text>
                    {row.tranche ? (
                      <Text style={[styles.studentMeta, row.tranche.en_retard ? styles.trancheLate : null]}>
                        {t('finances.tranches_soldees_mobile')
                          .replace(':soldees', String(row.tranche.soldees))
                          .replace(':total', String(row.tranche.total))}
                        {row.tranche.courante
                          ? t('finances.tranche_avant_le_mobile')
                              .replace(':libelle', row.tranche.courante.libelle)
                              .replace(':montant', formatMontant(row.tranche.courante.reste, user))
                              .replace(':date', row.tranche.courante.date_limite.split('-').reverse().join('/')) +
                            (row.tranche.courante.en_retard ? t('finances.en_retard_suffix') : '')
                          : ''}
                      </Text>
                    ) : null}
                  </View>
                </View>

                {entry.selected ? (
                  <View style={styles.studentBody}>
                    <TextInput mode="outlined" label={t('finances.label_motif')} value={entry.motif} onChangeText={(v) => updateEntry(row.eleve.id_eleve, row, { motif: v })} style={styles.input} />
                    <TextInput
                      mode="outlined"
                      label={t('finances.label_montant_a_payer')}
                      keyboardType="numeric"
                      value={entry.montant}
                      onChangeText={(v) => updateEntry(row.eleve.id_eleve, row, { montant: v })}
                      style={styles.input}
                    />
                    <SelectField
                      label={t('finances.label_parent_payeur')}
                      value={entry.parentId ?? 0}
                      options={parentOptions}
                      onChange={(v) => updateEntry(row.eleve.id_eleve, row, { parentId: (v as number) || null })}
                    />
                    {!entry.parentId ? (
                      <>
                        <TextInput
                          mode="outlined"
                          label={t('finances.label_nom_payeur')}
                          value={entry.autreNom}
                          onChangeText={(v) => updateEntry(row.eleve.id_eleve, row, { autreNom: v })}
                          style={styles.input}
                        />
                        <TextInput
                          mode="outlined"
                          label={t('finances.label_telephone_payeur')}
                          keyboardType="phone-pad"
                          value={entry.autreTelephone}
                          onChangeText={(v) => updateEntry(row.eleve.id_eleve, row, { autreTelephone: v })}
                          style={styles.input}
                        />
                      </>
                    ) : null}
                  </View>
                ) : null}
              </View>
            );
          })}

          {error ? <Text style={styles.error}>{error}</Text> : null}
          {success ? <Text style={styles.success}>{success}</Text> : null}

          <SubmitButton label={t('finances.valider_paiements')} onPress={handleSubmit} loading={isSubmitting} disabled={!data?.caisse} />
        </>
      )}
      <ImpressionRecusDialog recus={recus} onClose={() => setRecus(null)} />
    </ScrollView>
  );
}

const styles = StyleSheet.create({
  content: { padding: 20 },
  priseEnCharge: { color: '#0b7285', fontWeight: '600', fontSize: 12 },
  input: { marginBottom: 12 },
  spinner: { marginTop: 40 },
  empty: { textAlign: 'center', opacity: 0.6, marginTop: 24 },
  error: { color: '#d33', marginBottom: 12 },
  success: { color: '#1f8a4c', marginBottom: 12 },
  warning: { color: '#b8860b', marginBottom: 12 },
  tabsRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, marginBottom: 16 },
  tabChip: { marginRight: 4 },
  studentRow: {
    borderWidth: 1,
    borderColor: 'rgba(128,128,128,0.25)',
    borderRadius: 12,
    padding: 10,
    marginBottom: 12,
  },
  studentHeader: {
    flexDirection: 'row',
    alignItems: 'center',
  },
  studentHeaderText: {
    flex: 1,
  },
  studentName: { fontWeight: '600' },
  studentMeta: { opacity: 0.6, fontSize: 12, marginTop: 2 },
  trancheLate: { color: '#d33', opacity: 1 },
  studentBody: {
    marginTop: 8,
    paddingLeft: 8,
  },
});
