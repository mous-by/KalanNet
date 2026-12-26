import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { FlatList, Pressable, ScrollView, StyleSheet, View } from 'react-native';
import { ActivityIndicator, Button, Chip, FAB, Searchbar, Text } from 'react-native-paper';

import OfflineBanner from '@/components/OfflineBanner';
import { useAuth } from '@/context/AuthContext';
import { useLocale } from '@/context/LocaleContext';
import { useOffline } from '@/context/OfflineContext';
import { removeQueueItem } from '@/lib/offlineQueue';
import { hasPermission } from '@/lib/permissions';
import { useApiGet } from '@/lib/useApi';
import { Classe } from '@/types/api';

interface PageClasses {
  data: Classe[];
  page?: number;
  derniere?: number;
  total?: number;
  ordres?: string[];
}

export default function ClassesScreen() {
  const { user } = useAuth();
  const { t } = useLocale();
  const { queue } = useOffline();
  const [saisie, setSaisie] = useState('');
  const [recherche, setRecherche] = useState('');
  const [ordre, setOrdre] = useState<string | null>(null);
  const [page, setPage] = useState(1);

  // La recherche part 400 ms après la dernière lettre tapée.
  useEffect(() => {
    const minuteur = setTimeout(() => {
      setRecherche(saisie.trim());
      setPage(1);
    }, 400);
    return () => clearTimeout(minuteur);
  }, [saisie]);

  const params = new URLSearchParams({ page: String(page) });
  if (recherche) params.set('q', recherche);
  if (ordre) params.set('ordre', ordre);
  const sansFiltre = !recherche && !ordre;
  // 20 classes par page ; les pages sans filtre restent consultables hors connexion.
  const { data, isLoading, error, reload } = useApiGet<PageClasses>(`/classes?${params.toString()}`, [], sansFiltre ? { cacheKey: `classes:p${page}` } : undefined);
  const estSup = user?.droit === 'SupAdmin';
  const ordres = data?.ordres ?? [];
  const canManage = hasPermission(user, 'classes_creation');
  const queuedClasses = queue.filter((item) => item.kind === 'classe');

  return (
    <>
      <OfflineBanner />
      <View style={styles.entete}>
        <Searchbar placeholder={estSup ? 'Classe ou école' : 'Rechercher une classe'} value={saisie} onChangeText={setSaisie} style={styles.recherche} />
        {ordres.length > 1 || ordre ? (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.filtres}>
            {[null, ...ordres].map((o) => (
              <Chip
                key={o ?? 'tous'}
                compact
                selected={ordre === o}
                showSelectedCheck={false}
                onPress={() => {
                  setOrdre(o);
                  setPage(1);
                }}>
                {o ?? 'Tous'}
              </Chip>
            ))}
          </ScrollView>
        ) : null}
      </View>
      {isLoading && !data ? (
        <ActivityIndicator style={styles.spinner} size="large" />
      ) : (
        <FlatList
          data={data?.data ?? []}
          keyExtractor={(item) => String(item.id_classe)}
          contentContainerStyle={styles.content}
          refreshing={false}
          onRefresh={reload}
          ListHeaderComponent={
            queuedClasses.length > 0 ? (
              <View style={styles.queuedSection}>
                {queuedClasses.map((item) => (
                  <View key={item.id} style={[styles.row, item.status === 'conflict' ? styles.conflictRow : styles.queuedRow]}>
                    <Text style={styles.name}>{item.label}</Text>
                    <Text style={item.status === 'conflict' ? styles.conflictText : styles.queuedText}>
                      {item.status === 'conflict' ? (item.message ?? t('classes.conflict_default')) : t('classes.queued_message')}
                    </Text>
                    {item.status === 'conflict' ? (
                      <Button compact textColor="#d33" onPress={() => removeQueueItem(item.id)}>
                        {t('classes.abandon')}
                      </Button>
                    ) : null}
                  </View>
                ))}
              </View>
            ) : undefined
          }
          ListFooterComponent={
            data && (data.derniere ?? 1) > 1 ? (
              <View style={styles.pagination}>
                <Button compact mode="outlined" disabled={page <= 1 || isLoading} onPress={() => setPage(page - 1)}>
                  Précédent
                </Button>
                <Text style={styles.meta}>
                  Page {data.page} / {data.derniere} · {data.total}
                </Text>
                <Button compact mode="outlined" disabled={page >= (data.derniere ?? 1) || isLoading} onPress={() => setPage(page + 1)}>
                  Suivant
                </Button>
              </View>
            ) : null
          }
          ListEmptyComponent={
            error ? <Text style={styles.error}>{error}</Text> : <Text style={styles.empty}>{t('classes.empty')}</Text>
          }
          renderItem={({ item }) => (
            <Pressable style={styles.row} onPress={() => router.push(`/classes/${item.id_classe}`)}>
              <Text style={styles.name}>{item.nom_classe}</Text>
              <Text style={styles.meta}>
                {estSup && item.ecole ? `${(item.ecole as { nomEcole?: string }).nomEcole ?? ''} · ` : ''}
                {item.ordreEnseignement} · {item.eleves_count ?? 0} {t('classes.students_suffix')}
              </Text>
            </Pressable>
          )}
        />
      )}
      {canManage ? <FAB icon="plus" style={styles.fab} onPress={() => router.push('/classes/new')} /> : null}
    </>
  );
}

const styles = StyleSheet.create({
  entete: {
    paddingHorizontal: 16,
    paddingTop: 12,
  },
  recherche: {
    marginBottom: 8,
  },
  filtres: {
    gap: 6,
    paddingBottom: 4,
  },
  pagination: {
    flexDirection: 'row',
    alignItems: 'center',
    justifyContent: 'space-between',
    marginTop: 6,
    marginBottom: 72,
  },
  content: {
    padding: 16,
    flexGrow: 1,
  },
  spinner: {
    marginTop: 40,
  },
  row: {
    borderWidth: 1,
    borderColor: 'rgba(128,128,128,0.25)',
    borderRadius: 12,
    padding: 14,
    marginBottom: 10,
  },
  name: {
    fontSize: 16,
    fontWeight: '600',
  },
  meta: {
    opacity: 0.6,
    marginTop: 4,
  },
  empty: {
    textAlign: 'center',
    opacity: 0.6,
    marginTop: 32,
  },
  error: {
    color: '#d33',
    textAlign: 'center',
    marginTop: 32,
  },
  fab: {
    position: 'absolute',
    right: 16,
    bottom: 16,
  },
  queuedSection: { marginBottom: 4 },
  queuedRow: { borderColor: '#b8860b', backgroundColor: 'rgba(184,134,11,0.08)' },
  conflictRow: { borderColor: '#d33', backgroundColor: 'rgba(211,51,51,0.06)' },
  queuedText: { color: '#b8860b', marginTop: 6, fontSize: 12 },
  conflictText: { color: '#d33', marginTop: 6, fontSize: 12 },
});
