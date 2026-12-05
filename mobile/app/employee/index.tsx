import { router, useFocusEffect } from 'expo-router';
import React, { useCallback, useState } from 'react';
import { Alert, RefreshControl, ScrollView, Text, View } from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { money } from '../../src/api';
import { CardView, DUTY_SOURCE, loadCards, removeCard } from '../../src/employee';
import { Button, Card, colors, Loading, Muted, s } from '../../src/ui';

/** Employee cards (module Staff): QR for the waiter plus today's status - at work, staff meals left, discount limit. */
export default function EmployeeCards() {
  const [cards, setCards] = useState<CardView[] | null>(null);
  const [dropped, setDropped] = useState(0);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const r = await loadCards();
      setCards(r.cards);
      setDropped(r.dropped);
    } finally {
      setRefreshing(false);
    }
  }, []);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  const remove = (c: CardView) => Alert.alert('Usunąć kartę z telefonu?', 'Karta dalej działa — możesz ją dodać ponownie z linku.', [
    { text: 'Anuluj', style: 'cancel' },
    { text: 'Usuń', style: 'destructive', onPress: async () => { await removeCard(c.stored.token); load(); } },
  ]);

  if (!cards) return <Loading />;
  return (
    <ScrollView style={s.screen} contentContainerStyle={s.content} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={load} />}>
      {dropped > 0 && <Card><Muted>Usunięto {dropped === 1 ? 'kartę, która' : 'karty, które'} przestały działać (wydano nową lub unieważniono). Poproś managera o nowy link.</Muted></Card>}
      {cards.length === 0 && (
        <Card>
          <Text style={s.h2}>Karta pracownicza</Text>
          <Muted>Jeśli pracujesz w lokalu korzystającym z OVYLY, manager wyda Ci kartę pracowniczą. Zeskanuj kod „Dodaj do aplikacji” z panelu albo wklej link, który od niego dostaniesz.</Muted>
        </Card>
      )}
      {cards.map((c) => {
        const live = c.live?.card;
        const color = c.stored.color || colors.navy;
        return (
          <View key={c.stored.token} style={[s.card, { padding: 0, overflow: 'hidden' }]}>
            <View style={{ backgroundColor: color, padding: 16 }}>
              <Text style={{ color: '#fff', fontSize: 12, fontWeight: '700', letterSpacing: 1 }}>KARTA PRACOWNICZA · {c.stored.company.toUpperCase()}</Text>
              <Text style={{ color: '#fff', fontSize: 22, fontWeight: '800', marginTop: 4 }}>{c.stored.name}</Text>
              {live?.group && <Text style={{ color: '#fff', opacity: 0.85 }}>{live.group}</Text>}
            </View>
            <View style={{ padding: 16, alignItems: 'center' }}>
              {live ? (
                <View style={[s.row, { flexWrap: 'wrap', justifyContent: 'center' }]}>
                  <Badge ok={live.on_duty} text={live.on_duty ? 'W pracy dziś' + (live.duty_source ? ' · ' + DUTY_SOURCE[live.duty_source] : '') : 'Poza pracą'} />
                  {live.meals_per_day > 0 && <Badge ok={live.meals_left_today > 0} text={`Posiłki dziś: ${live.meals_left_today}/${live.meals_per_day}`} />}
                </View>
              ) : <Muted>Brak połączenia — kod działa, status pokaże się po odświeżeniu.</Muted>}
              <View style={s.qrBox}><QRCode value={'OVYLY:E:' + c.stored.code} size={240} /></View>
              <Text style={{ fontFamily: 'monospace', fontSize: 18, letterSpacing: 2, color: colors.navy }}>{c.stored.code}</Text>
              <Muted>Pokaż kod obsłudze przed zamknięciem rachunku</Muted>
            </View>
            {live && (
              <View style={{ paddingHorizontal: 16, paddingBottom: 8 }}>
                {live.meal_allowance > 0 && <Line label="Posiłek pracowniczy w dniu pracy" value={'do ' + money(live.meal_allowance) + (live.meals_per_day > 1 ? ' × ' + live.meals_per_day : '')} />}
                {live.on_duty_discount_percent > 0 && <Line label="Rabat w dniu pracy" value={live.on_duty_discount_percent + '%'} />}
                {live.off_duty_discount_percent > 0 && <Line label="Rabat poza pracą" value={live.off_duty_discount_percent + '%'} />}
                <Line label="Rabaty w tym miesiącu" value={money(live.discount_used_month) + (live.discount_limit_month != null ? ' z ' + money(live.discount_limit_month) : '')} />
                {live.locations && <Line label="Gdzie działa" value={live.locations} />}
              </View>
            )}
            <View style={{ paddingHorizontal: 16, paddingBottom: 12 }}>
              <Button title="Usuń z telefonu" kind="ghost" onPress={() => remove(c)} />
            </View>
          </View>
        );
      })}
      <Button title="Dodaj kartę pracowniczą" onPress={() => router.push('/employee/add')} />
      <Muted>Karta jest imienna — nie udostępniaj jej. Zgubiony telefon zgłoś managerowi: wyda nową kartę, a ta przestanie działać.</Muted>
    </ScrollView>
  );
}

function Badge({ ok, text }: { ok: boolean; text: string }) {
  return (
    <View style={{ backgroundColor: ok ? '#DDF5EC' : colors.light, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, marginBottom: 4 }}>
      <Text style={{ color: ok ? '#12805A' : colors.navy, fontWeight: '700', fontSize: 12 }}>{text}</Text>
    </View>
  );
}

function Line({ label, value }: { label: string; value: string }) {
  return (
    <View style={[s.row, { justifyContent: 'space-between', paddingVertical: 6, borderTopWidth: 1, borderTopColor: '#EEF3F0' }]}>
      <Text style={{ color: colors.grey, flex: 1 }}>{label}</Text>
      <Text style={{ color: colors.navy, fontWeight: '700', flexShrink: 1, textAlign: 'right' }}>{value}</Text>
    </View>
  );
}
