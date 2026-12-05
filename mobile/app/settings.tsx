import { router } from 'expo-router';
import React from 'react';
import { ScrollView, Switch, Text, View } from 'react-native';
import { useSession } from '../src/session';
import { Button, Card, Muted, s } from '../src/ui';
import { AppBar } from '../src/appbar';
import { TAB_BAR_SPACE } from '../src/tabbar';

export default function Settings() {
  const { me, visibility, setVisibility, pinned, setPinned, signOut } = useSession();
  return (
    <View style={{ flex: 1 }}>
    <ScrollView style={s.screen} contentContainerStyle={[s.content, { paddingBottom: TAB_BAR_SPACE }]}>
      <Card>
        <Text style={s.h2}>Widok</Text>
        <View style={[s.row, { justifyContent: 'space-between' }]}>
          <Text style={{ flex: 1 }}>Pokaż pełny katalog miejsc OVYLY (zamiast tylko odwiedzonych sieci)</Text>
          <Switch value={visibility === 'all'} onValueChange={(v) => setVisibility(v ? 'all' : 'mine')} />
        </View>
        {pinned && <Button title="Odepnij przypiętą sieć" kind="ghost" onPress={() => setPinned(null)} />}
      </Card>
      <Card>
        <Text style={s.h2}>Karta pracownicza</Text>
        <Muted>Pracujesz w lokalu z OVYLY? Trzymaj tu kartę pracowniczą: posiłki w dniu pracy i rabaty pracownicze.</Muted>
        <Button title="Otwórz kartę pracowniczą" kind="ghost" onPress={() => router.push('/employee')} />
      </Card>
      <Card>
        <Text style={s.h2}>Konto</Text>
        <Muted>{me?.phone ?? ''} {me?.email ?? ''}</Muted>
        <Muted>Zgody marketingowe ustawiasz osobno dla każdej firmy (zakładka „Zgody” na karcie sieci).</Muted>
        <Button title="Wyloguj" kind="ghost" onPress={async () => { await signOut(); router.replace('/login'); }} />
      </Card>
    </ScrollView>
    <AppBar active="settings" discover={visibility === 'all'} />
    </View>
  );
}
