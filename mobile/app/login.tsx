import { router } from 'expo-router';
import React, { useState } from 'react';
import { KeyboardAvoidingView, Platform, ScrollView, Text } from 'react-native';
import { api, ApiError } from '../src/api';
import { config, isWhiteLabel } from '../src/config';
import { useSession } from '../src/session';
import { Button, Card, ErrorText, Field, H1, Muted, s } from '../src/ui';

/** Passwordless login (OTP by SMS or e-mail). One ORYVO identity: existing phone = all cards already visited. */
export default function Login() {
  const { signIn } = useSession();
  const [identifier, setIdentifier] = useState('');
  const [code, setCode] = useState('');
  const [step, setStep] = useState<'id' | 'code'>('id');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const run = async (fn: () => Promise<void>) => {
    setBusy(true); setError(null);
    try { await fn(); } catch (e) { setError(e instanceof ApiError ? e.message : 'Brak połączenia z serwerem.'); } finally { setBusy(false); }
  };

  return (
    <KeyboardAvoidingView style={s.screen} behavior={Platform.OS === 'ios' ? 'padding' : undefined}>
      <ScrollView contentContainerStyle={s.content}>
        <H1>{isWhiteLabel ? 'Witaj!' : 'ORYVO'}</H1>
        <Muted>{isWhiteLabel ? 'Zaloguj się, aby zbierać punkty i mieć vouchery zawsze przy sobie.' : 'Jedno konto — karty i vouchery ze wszystkich odwiedzonych lokali.'}</Muted>
        <Card style={{ marginTop: 16 }}>
          {step === 'id' ? (
            <>
              <Field label="Telefon lub e-mail" value={identifier} onChangeText={setIdentifier} autoCapitalize="none" keyboardType="email-address" autoComplete="tel" />
              <Button title="Wyślij kod" disabled={busy || !identifier} onPress={() => run(async () => {
                await api('/auth/otp', { body: { identifier }, tenant: config.tenantId });
                setStep('code');
              })} />
            </>
          ) : (
            <>
              <Text style={{ marginBottom: 8 }}>Wpisz 6-cyfrowy kod wysłany na {identifier}.</Text>
              <Field label="Kod" value={code} onChangeText={setCode} keyboardType="number-pad" maxLength={6} autoComplete="one-time-code" />
              <Button title="Zaloguj" disabled={busy || code.length !== 6} onPress={() => run(async () => {
                const r = await api<{ token: string }>('/auth/verify', { body: { identifier, code, device_name: Platform.OS }, tenant: config.tenantId });
                await signIn(r.token);
                router.replace('/');
              })} />
              <Button title="Zmień numer / e-mail" kind="ghost" onPress={() => { setStep('id'); setCode(''); }} />
            </>
          )}
          <ErrorText>{error}</ErrorText>
        </Card>
      </ScrollView>
    </KeyboardAvoidingView>
  );
}
