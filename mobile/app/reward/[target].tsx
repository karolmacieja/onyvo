import { useLocalSearchParams } from 'expo-router';
import React, { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { api, ApiError } from '../../src/api';
import { ErrorText, H1, Muted, s } from '../../src/ui';

/** Dynamic, single-use token valid 60 s (refreshed every 30 s): a screenshot is useless at the counter. */
export default function RewardCode() {
  const { target, tenant, name } = useLocalSearchParams<{ target: string; tenant: string; name?: string }>();
  const [token, setToken] = useState<{ token: string; expires_at: number; ttl: number } | null>(null);
  const [left, setLeft] = useState(60);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const load = () => api<{ token: string; expires_at: number; ttl: number }>('/me/token?target=' + target, { tenant })
      .then(setToken).catch((e) => setError(e instanceof ApiError ? e.message : 'Brak połączenia.'));
    load();
    const refresh = setInterval(load, 30000);
    return () => clearInterval(refresh);
  }, [target, tenant]);

  useEffect(() => {
    const t = setInterval(() => token && setLeft(Math.max(0, Math.round(token.expires_at - Date.now() / 1000))), 500);
    return () => clearInterval(t);
  }, [token]);

  return (
    <View style={[s.screen, s.content, { alignItems: 'center' }]}>
      <H1>{name ?? 'Nagroda'}</H1>
      <Muted>Pokaż kod obsłudze. Kod odświeża się automatycznie.</Muted>
      {token && <View style={s.qrBox}><QRCode value={token.token} size={240} /></View>}
      <Text style={{ fontWeight: '700' }}>Ważny jeszcze {left} s</Text>
      <ErrorText>{error}</ErrorText>
    </View>
  );
}
