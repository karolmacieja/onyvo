import { CameraView, useCameraPermissions } from 'expo-camera';
import { router } from 'expo-router';
import React, { useRef } from 'react';
import { View } from 'react-native';
import { config } from '../src/config';
import { extractToken } from '../src/employee';
import { Button, Muted, s } from '../src/ui';

/** Scan the QR on a table / counter (https://{root}/c/{slug}?l={location} -> company context) or an employee card link. */
export default function Scan() {
  const [perm, request] = useCameraPermissions();
  const done = useRef(false);
  if (!perm) return <View style={s.screen} />;
  if (!perm.granted) {
    return <View style={[s.screen, s.content]}><Muted>Potrzebujemy dostępu do aparatu, aby zeskanować kod lokalu.</Muted><Button title="Zezwól" onPress={request} /></View>;
  }
  return (
    <CameraView style={{ flex: 1 }} barcodeScannerSettings={{ barcodeTypes: ['qr'] }} onBarcodeScanned={({ data }) => {
      if (done.current) return;
      if (extractToken(data)) {
        done.current = true;
        router.replace({ pathname: '/employee/add', params: { link: data } });
        return;
      }
      const m = data.match(new RegExp('^(?:https?://' + config.rootDomain.replace(/\./g, '\\.') + '|[a-z]+:/)/c/([a-z0-9-]+)'));
      if (m) {
        done.current = true;
        router.replace({ pathname: '/c/[slug]', params: { slug: m[1] } });
      }
    }} />
  );
}
