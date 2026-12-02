import { router, Stack, useFocusEffect } from 'expo-router';
import React, { useCallback, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { api, money, WalletEntry } from '../src/api';
import { useSession } from '../src/session';
import { Button, Card, Muted, s } from '../src/ui';

/** Consolidated wallet of the shared ORYVO App: one card per company the customer visited. */
export default function Wallet() {
  const { visibility } = useSession();
  const [items, setItems] = useState<WalletEntry[] | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try { setItems(await api<WalletEntry[]>('/me/wallet')); } finally { setRefreshing(false); }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  return (
    <ScrollView style={s.screen} contentContainerStyle={s.content} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={load} />}>
      <Stack.Screen options={{ headerRight: () => <Text onPress={() => router.push('/settings')} style={{ color: '#fff', fontWeight: '600' }}>Ustawienia</Text> }} />
      <View style={[s.row, { marginBottom: 12 }]}>
        <Button title="Mój kod QR" kind="accent" style={{ flex: 1 }} onPress={() => router.push('/qr')} />
        <Button title="Skanuj lokal" kind="ghost" style={{ flex: 1 }} onPress={() => router.push('/scan')} />
      </View>
      {items?.length === 0 && (
        <Card><Text style={s.h2}>Pusty portfel</Text><Muted>Pokaż swój kod QR przy kasie w dowolnym lokalu korzystającym z ORYVO albo zeskanuj kod na stoliku.</Muted></Card>
      )}
      {items?.map((w) => (
        <Pressable key={w.company.tenant_id} onPress={() => router.push({ pathname: '/company/[id]', params: { id: w.company.tenant_id } })}>
          <View style={[s.card, { backgroundColor: w.company.color, borderColor: w.company.color }]}>
            <Text style={{ color: '#fff', fontSize: 18, fontWeight: '800' }}>{w.company.name}</Text>
            <Text style={{ color: '#fff', marginTop: 6 }}>{w.points} pkt · {w.stamps} piecz.</Text>
            {w.vouchers.length > 0 && <Text style={{ color: '#fff' }}>Vouchery: {w.vouchers.length} ({money(w.vouchers.reduce((a, v) => a + v.balance, 0))})</Text>}
            {w.rewards.length > 0 && <Text style={{ color: '#fff' }}>Nagrody do odbioru: {w.rewards.length}</Text>}
          </View>
        </Pressable>
      ))}
      {visibility === 'all' && <Button title="Odkrywaj kolejne miejsca" kind="ghost" onPress={() => router.push('/discover')} />}
    </ScrollView>
  );
}
