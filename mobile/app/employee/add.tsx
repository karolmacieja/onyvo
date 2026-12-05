import { CameraView, useCameraPermissions } from 'expo-camera';
import { router, useLocalSearchParams } from 'expo-router';
import React, { useEffect, useRef, useState } from 'react';
import { ScrollView, Text, View } from 'react-native';
import { addCard, extractToken } from '../../src/employee';
import { Button, Card, ErrorText, Field, Muted, s } from '../../src/ui';

/** Adds an employee card: scan the "Dodaj do aplikacji" QR from the panel or paste the card link. */
export default function AddEmployeeCard() {
  const { link } = useLocalSearchParams<{ link?: string }>();
  const [perm, request] = useCameraPermissions();
  const [value, setValue] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const scanned = useRef(false);

  const submit = async (v: string) => {
    setBusy(true);
    setError(null);
    try {
      await addCard(v);
      router.replace('/employee');
    } catch (e: any) {
      setError(e?.message ?? 'Nie udało się dodać karty.');
      scanned.current = false;
    } finally {
      setBusy(false);
    }
  };

  // Opened from the general scanner with a card link already read.
  useEffect(() => { if (link) submit(link); }, [link]);

  return (
    <ScrollView style={s.screen} contentContainerStyle={s.content} keyboardShouldPersistTaps="handled">
      <Card>
        <Text style={s.h2}>Zeskanuj kod z panelu</Text>
        <Muted>Manager otwiera w panelu OVYLY: Karty pracownicze → Twoje nazwisko → „Dodaj do aplikacji”.</Muted>
        {perm?.granted ? (
          <View style={{ height: 260, borderRadius: 12, overflow: 'hidden', marginTop: 12 }}>
            <CameraView style={{ flex: 1 }} barcodeScannerSettings={{ barcodeTypes: ['qr'] }} onBarcodeScanned={({ data }) => {
              if (scanned.current || busy || !extractToken(data)) return;
              scanned.current = true;
              submit(data);
            }} />
          </View>
        ) : (
          <Button title="Włącz aparat" kind="ghost" onPress={request} />
        )}
      </Card>
      <Card>
        <Text style={s.h2}>…albo wklej link</Text>
        <Field label="Link do karty pracowniczej" value={value} onChangeText={setValue} autoCapitalize="none" autoCorrect={false} placeholder="https://…/karta-pracownicza/…" />
        <Button title={busy ? 'Sprawdzam…' : 'Dodaj kartę'} disabled={busy || !value.trim()} onPress={() => submit(value)} />
      </Card>
      <ErrorText>{error}</ErrorText>
    </ScrollView>
  );
}
