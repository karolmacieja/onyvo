import { router } from 'expo-router';
import React from 'react';
import { ScrollView, Switch, Text, View } from 'react-native';
import { useSession } from '../src/session';
import { Button, Card, Muted, s } from '../src/ui';

export default function Settings() {
  const { me, visibility, setVisibility, pinned, setPinned, signOut } = useSession();
  return (
    <ScrollView style={s.screen} contentContainerStyle={s.content}>
      <Card>
        <Text style={s.h2}>Widok</Text>
        <View style={[s.row, { justifyContent: 'space-between' }]}>
          <Text style={{ flex: 1 }}>Pokaż pełny katalog miejsc OVYLY (zamiast tylko odwiedzonych sieci)</Text>
          <Switch value={visibility === 'all'} onValueChange={(v) => setVisibility(v ? 'all' : 'mine')} />
        </View>
        {pinned && <Button title="Odepnij przypiętą sieć" kind="ghost" onPress={() => setPinned(null)} />}
      </Card>
      <Card>
        <Text style={s.h2}>Konto</Text>
        <Muted>{me?.phone ?? ''} {me?.email ?? ''}</Muted>
        <Muted>Zgody marketingowe ustawiasz osobno dla każdej firmy (zakładka „Zgody” na karcie sieci).</Muted>
        <Button title="Wyloguj" kind="ghost" onPress={async () => { await signOut(); router.replace('/login'); }} />
      </Card>
    </ScrollView>
  );
}
