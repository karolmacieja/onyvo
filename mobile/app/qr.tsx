import React from 'react';
import { Text, View } from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { useSession } from '../src/session';
import { H1, Muted, s } from '../src/ui';

/** Universal customer QR (Stage 4A): the waiter scans it, the system recognises the network from the paired device. */
export default function MyQr() {
  const { me } = useSession();
  return (
    <View style={[s.screen, s.content, { alignItems: 'center' }]}>
      <H1>Mój kod OVYLY</H1>
      <Muted>Działa w każdym lokalu korzystającym z OVYLY — obsługa nabije punkty w programie tej sieci.</Muted>
      {me && <View style={s.qrBox}><QRCode value={me.universal_qr} size={260} /></View>}
      <Text style={s.muted}>{me?.phone ?? me?.email}</Text>
    </View>
  );
}
