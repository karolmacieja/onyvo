import { router, useFocusEffect } from 'expo-router';
import React, { useCallback, useState } from 'react';
import { Pressable, RefreshControl, ScrollView, Text, View } from 'react-native';
import { api, money, WalletEntry } from '../src/api';
import { useSession } from '../src/session';
import { AppBar } from '../src/appbar';
import { TAB_BAR_SPACE } from '../src/tabbar';
import { StoredCard, storedCards } from '../src/employee';
import { Card, colors, Muted, s } from '../src/ui';

/** Consolidated wallet of the shared OVYLY App: one card per company the customer visited. */
export default function Wallet() {
  const { visibility } = useSession();
  const [items, setItems] = useState<WalletEntry[] | null>(null);
  const [refreshing, setRefreshing] = useState(false);
  const [employee, setEmployee] = useState<StoredCard[]>([]);

  const load = useCallback(async () => {
    setRefreshing(true);
    try { setItems(await api<WalletEntry[]>('/me/wallet')); } finally { setRefreshing(false); }
  }, []);
  useFocusEffect(useCallback(() => { load(); storedCards().then(setEmployee); }, [load]));

  return (
    <View style={{ flex: 1 }}>
    <ScrollView style={s.screen} contentContainerStyle={[s.content, { paddingBottom: TAB_BAR_SPACE }]} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={load} />}>
      {employee.length > 0 && (
        <Pressable onPress={() => router.push('/employee')}>
          <View style={[s.card, { backgroundColor: colors.navy, borderColor: colors.navy }]}>
            <Text style={{ color: '#fff', fontSize: 12, fontWeight: '700', letterSpacing: 1 }}>KARTA PRACOWNICZA</Text>
            <Text style={{ color: '#fff', fontSize: 18, fontWeight: '800', marginTop: 4 }}>{employee.map((c) => c.company).join(', ')}</Text>
            <Text style={{ color: '#fff', opacity: 0.8 }}>Posiłki i rabaty pracownicze — pokaż kod obsłudze</Text>
          </View>
        </Pressable>
      )}
      {items?.length === 0 && (
        <Card><Text style={s.h2}>Pusty portfel</Text><Muted>Pokaż swój kod QR przy kasie w dowolnym lokalu korzystającym z OVYLY albo zeskanuj kod na stoliku.</Muted></Card>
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
    </ScrollView>
    <AppBar active="wallet" discover={visibility === 'all'} />
    </View>
  );
}
