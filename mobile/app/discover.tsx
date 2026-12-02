import { router } from 'expo-router';
import React, { useEffect, useState } from 'react';
import { Pressable, ScrollView, Text, View } from 'react-native';
import { api, CompanyProfile } from '../src/api';
import { Card, Field, Loading, Muted, s } from '../src/ui';
import { AppBar } from '../src/appbar';
import { TAB_BAR_SPACE } from '../src/tabbar';

const INDUSTRIES: Record<string, string> = { gastro: 'Gastronomia', hotel: 'Hotele', beauty: 'Beauty', fitness: 'Fitness', services: 'Usługi' };

/** Full platform catalog (visibility mode "all"): only companies that chose to be present in the shared app. */
export default function Discover() {
  const [q, setQ] = useState('');
  const [industry, setIndustry] = useState<string | null>(null);
  const [list, setList] = useState<CompanyProfile[] | null>(null);

  useEffect(() => {
    const t = setTimeout(() => {
      const params = new URLSearchParams();
      if (q) params.set('q', q);
      if (industry) params.set('industry', industry);
      api<CompanyProfile[]>('/discover?' + params.toString()).then(setList).catch(() => setList([]));
    }, 300);
    return () => clearTimeout(t);
  }, [q, industry]);

  return (
    <View style={{ flex: 1 }}>
    <ScrollView style={s.screen} contentContainerStyle={[s.content, { paddingBottom: TAB_BAR_SPACE }]}>
      <Field label="Szukaj" value={q} onChangeText={setQ} placeholder="Nazwa lokalu" />
      <View style={[s.row, { flexWrap: 'wrap', marginBottom: 12 }]}>
        {Object.entries(INDUSTRIES).map(([k, v]) => (
          <Text key={k} onPress={() => setIndustry(industry === k ? null : k)}
            style={{ paddingHorizontal: 12, paddingVertical: 6, borderRadius: 999, overflow: 'hidden', backgroundColor: industry === k ? '#14232B' : '#E9F3EE', color: industry === k ? '#fff' : '#14232B' }}>{v}</Text>
        ))}
      </View>
      {!list ? <Loading /> : list.map((c) => (
        <Pressable key={c.tenant_id} onPress={() => router.push({ pathname: '/company/[id]', params: { id: c.tenant_id } })}>
          <Card style={{ borderLeftWidth: 6, borderLeftColor: c.colors.primary }}>
            <Text style={s.h2}>{c.name}</Text>
            <Muted>{[INDUSTRIES[c.industry], c.cities.join(', ')].filter(Boolean).join(' · ')}</Muted>
            {c.tagline ? <Text style={{ marginTop: 4 }}>{c.tagline}</Text> : null}
          </Card>
        </Pressable>
      ))}
    </ScrollView>
    <AppBar active="discover" />
    </View>
  );
}
