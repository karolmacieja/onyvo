import { Redirect, useLocalSearchParams } from 'expo-router';
import React, { useEffect, useState } from 'react';
import { View } from 'react-native';
import { api, CompanyProfile } from '../../src/api';
import { useSession } from '../../src/session';
import { ErrorText, Loading, s } from '../../src/ui';

/**
 * Deep link / universal link target (ovyly://c/{slug}, https://{root}/c/{slug}): pins the interface to the network
 * whose QR was scanned ("tylko wypróbowana sieć"); the user can switch to the full catalog in settings.
 */
export default function CompanyLink() {
  const { slug } = useLocalSearchParams<{ slug: string }>();
  const { me, ready, setPinned } = useSession();
  const [tenant, setTenant] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api<CompanyProfile>('/companies/' + slug).then((p) => { setPinned(p.tenant_id); setTenant(p.tenant_id); }).catch(() => setError('Nie znaleziono lokalu.'));
  }, [slug]);

  if (!ready) return <Loading />;
  if (!me) return <Redirect href="/login" />;
  if (tenant) return <Redirect href={{ pathname: '/company/[id]', params: { id: tenant } }} />;
  return <View style={s.screen}>{error ? <ErrorText>{error}</ErrorText> : <Loading />}</View>;
}
