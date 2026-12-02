import { router, Stack, useFocusEffect, useLocalSearchParams } from 'expo-router';
import React, { useCallback, useState } from 'react';
import { Alert, Linking, Pressable, RefreshControl, ScrollView, Switch, Text, View } from 'react-native';
import QRCode from 'react-native-qrcode-svg';
import { api, ApiError, CompanyProfile, money, Voucher } from '../../src/api';
import { isWhiteLabel } from '../../src/config';
import { useSession } from '../../src/session';
import { Button, Card, ErrorText, Field, Loading, Muted, s } from '../../src/ui';

type Card = { points: number; stamps: number; visits: number; static_qr: string; consents: { email: boolean; sms: boolean; push: boolean } };
type Rewards = { catalog: { id: number; name: string; description: string | null; cost_points: number | null; cost_stamps: number | null; availability: string; affordable: boolean }[];
  mine: { id: number; name: string; availability: string; expires_at: string | null }[] };
type Mission = { id: number; name: string; description: string | null; target: number; progress: number; completed: boolean };
type Tab = 'card' | 'rewards' | 'vouchers' | 'missions' | 'account';

/** One company's space: loyalty card, rewards (dynamic 60 s QR), vouchers, missions and per-company consents. */
export default function CompanyScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const { signOut, pinned, setPinned } = useSession();
  const [profile, setProfile] = useState<CompanyProfile | null>(null);
  const [card, setCard] = useState<Card | null>(null);
  const [notMember, setNotMember] = useState(false);
  const [tab, setTab] = useState<Tab>('card');
  const [rewards, setRewards] = useState<Rewards | null>(null);
  const [vouchers, setVouchers] = useState<Voucher[] | null>(null);
  const [missions, setMissions] = useState<Mission[] | null>(null);
  const [claim, setClaim] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [refreshing, setRefreshing] = useState(false);

  const load = useCallback(async () => {
    setRefreshing(true);
    try {
      const p = await api<CompanyProfile>('/companies/' + id);
      setProfile(p);
      const wallet = isWhiteLabel ? null : await api<{ company: { tenant_id: string } }[]>('/me/wallet');
      const member = isWhiteLabel || !!wallet?.some((w) => w.company.tenant_id === p.tenant_id);
      setNotMember(!member);
      if (member) {
        setCard(await api<Card>('/me/card', { tenant: p.tenant_id }));
        if (p.modules.rewards) setRewards(await api<Rewards>('/me/rewards', { tenant: p.tenant_id }));
        if (p.modules.vouchers) setVouchers(await api<Voucher[]>('/me/vouchers', { tenant: p.tenant_id }));
        if (p.modules.rewards) setMissions(await api<Mission[]>('/me/missions', { tenant: p.tenant_id }).catch(() => []));
      }
    } catch (e) {
      setError(e instanceof ApiError ? e.message : 'Brak połączenia.');
    } finally {
      setRefreshing(false);
    }
  }, [id]);
  useFocusEffect(useCallback(() => { load(); }, [load]));

  if (!profile) return <View style={s.screen}><Loading /><ErrorText>{error}</ErrorText></View>;
  const tenant = profile.tenant_id;
  const act = async (fn: () => Promise<unknown>, ok?: string) => {
    setError(null);
    try { await fn(); if (ok) Alert.alert(ok); await load(); } catch (e) { setError(e instanceof ApiError ? e.message : 'Brak połączenia.'); }
  };

  return (
    <ScrollView style={s.screen} contentContainerStyle={s.content} refreshControl={<RefreshControl refreshing={refreshing} onRefresh={load} />}>
      <Stack.Screen options={{ title: profile.name, headerStyle: { backgroundColor: profile.colors.primary } }} />
      {notMember ? (
        <JoinCard profile={profile} onJoin={(c) => act(() => api('/me/memberships', { body: { consent_terms: true, ...c }, tenant }), 'Witamy w programie!')} />
      ) : (
        <>
          <View style={[s.row, { flexWrap: 'wrap', marginBottom: 12 }]}>
            {([['card', 'Karta'], ['rewards', 'Nagrody'], ['vouchers', 'Vouchery'], ['missions', 'Misje'], ['account', 'Zgody']] as [Tab, string][])
              .filter(([t]) => (t !== 'rewards' && t !== 'missions') || profile.modules.rewards).filter(([t]) => t !== 'vouchers' || profile.modules.vouchers)
              .map(([t, label]) => (
                <Text key={t} onPress={() => setTab(t)} accessibilityRole="button" style={t === 'card'
                  // The loyalty card is the main action: always highlighted, larger and in the accent colour.
                  ? { paddingHorizontal: 18, paddingVertical: 10, borderRadius: 999, overflow: 'hidden', fontSize: 16, fontWeight: '800',
                      backgroundColor: tab === t ? profile.colors.primary : profile.colors.accent, color: tab === t ? '#fff' : '#14232B' }
                  : { paddingHorizontal: 14, paddingVertical: 8, borderRadius: 999, overflow: 'hidden',
                      backgroundColor: tab === t ? profile.colors.primary : '#E9F3EE', color: tab === t ? '#fff' : '#14232B', fontWeight: '600' }}>
                  {label}</Text>
              ))}
          </View>

          {tab === 'card' && card && (
            <View style={[s.card, { backgroundColor: profile.colors.primary, alignItems: 'center' }]}>
              <Text style={{ color: '#fff', fontWeight: '700' }}>Pokaż kod przy kasie</Text>
              <View style={s.qrBox}><QRCode value={card.static_qr} size={210} /></View>
              <Text style={[s.big, { color: '#fff' }]}>{card.points} pkt</Text>
              <Text style={{ color: '#fff' }}>{card.stamps} pieczątek · {card.visits} wizyt</Text>
            </View>
          )}

          {tab === 'rewards' && rewards && (
            <>
              {rewards.mine.map((r) => (
                <Card key={'u' + r.id}><Text style={s.h2}>{r.name}</Text><Muted>{r.availability}</Muted>
                  <Button title="Odbierz" kind="accent" onPress={() => router.push({ pathname: '/reward/[target]', params: { target: 'U' + r.id, tenant, name: r.name } })} /></Card>
              ))}
              {rewards.catalog.map((r) => (
                <Card key={'r' + r.id}>
                  <Text style={s.h2}>{r.name}</Text>
                  <Muted>{[r.cost_points ? r.cost_points + ' pkt' : null, r.cost_stamps ? r.cost_stamps + ' piecz.' : null].filter(Boolean).join(' · ')} · {r.availability}</Muted>
                  {r.affordable && (r.cost_points || r.cost_stamps)
                    ? <Button title="Wymień" onPress={() => router.push({ pathname: '/reward/[target]', params: { target: 'R' + r.id, tenant, name: r.name } })} />
                    : <Muted>Zbieraj dalej</Muted>}
                </Card>
              ))}
            </>
          )}

          {tab === 'vouchers' && (
            <>
              <Card>
                <Field label="Masz voucher? Przypisz go do konta" value={claim} onChangeText={setClaim} autoCapitalize="characters" placeholder="Kod vouchera" />
                <Button title="Przypisz" disabled={!claim} onPress={() => act(() => api('/me/vouchers/claim', { body: { code: claim }, tenant }).then(() => setClaim('')), 'Voucher dodany.')} />
              </Card>
              {vouchers?.map((v) => <VoucherCard key={v.id} v={v} tenant={tenant} act={act} />)}
            </>
          )}

          {tab === 'missions' && missions?.map((m) => (
            <Card key={m.id}>
              <Text style={s.h2}>{m.name}{m.completed ? ' ✓' : ''}</Text>
              {m.description ? <Muted>{m.description}</Muted> : null}
              <View style={{ height: 8, backgroundColor: '#E9F3EE', borderRadius: 4, marginTop: 8 }}>
                <View style={{ height: 8, width: `${Math.min(100, (m.progress / Math.max(1, m.target)) * 100)}%`, backgroundColor: profile.colors.accent, borderRadius: 4 }} />
              </View>
              <Muted>{m.progress} / {m.target}</Muted>
            </Card>
          ))}

          {tab === 'account' && card && (
            <Card>
              <Text style={s.h2}>Zgody marketingowe — tylko {profile.name}</Text>
              <Muted>Każda firma ma osobne zgody. OVYLY nie udostępnia Twoich danych innym firmom.</Muted>
              {(['email', 'sms', 'push'] as const).map((ch) => (
                <View key={ch} style={[s.row, { justifyContent: 'space-between', marginTop: 10 }]}>
                  <Text>{{ email: 'Oferty e-mailem', sms: 'Oferty SMS', push: 'Powiadomienia push' }[ch]}</Text>
                  <Switch value={card.consents[ch]} onValueChange={(val) => act(() => api('/me/consents', { method: 'PUT', body: { [ch]: val }, tenant }))} />
                </View>
              ))}
              {!isWhiteLabel && <Button title={pinned === tenant ? 'Odepnij tę sieć' : 'Przypnij jako główną'} kind="ghost" onPress={() => setPinned(pinned === tenant ? null : tenant)} />}
              {isWhiteLabel && <Button title="Wyloguj" kind="ghost" onPress={async () => { await signOut(); router.replace('/login'); }} />}
            </Card>
          )}
          <Button title="Sklep z voucherami i strona lokalu" kind="ghost" onPress={() => Linking.openURL(profile.web_url)} />
        </>
      )}
      <ErrorText>{error}</ErrorText>
    </ScrollView>
  );
}

function JoinCard({ profile, onJoin }: { profile: CompanyProfile; onJoin: (c: { email: boolean; sms: boolean; push: boolean }) => void }) {
  const [c, setC] = useState({ email: false, sms: false, push: true });
  return (
    <Card>
      <Text style={s.h2}>Dołącz do programu {profile.name}</Text>
      {profile.tagline ? <Muted>{profile.tagline}</Muted> : null}
      {profile.rewards?.slice(0, 4).map((r) => <Text key={r.name}>• {r.name} — {r.cost_points ? r.cost_points + ' pkt' : r.cost_stamps + ' piecz.'}</Text>)}
      {(['email', 'sms', 'push'] as const).map((ch) => (
        <View key={ch} style={[s.row, { justifyContent: 'space-between', marginTop: 8 }]}>
          <Text>{{ email: 'Oferty e-mailem (opcjonalnie)', sms: 'Oferty SMS (opcjonalnie)', push: 'Powiadomienia push' }[ch]}</Text>
          <Switch value={c[ch]} onValueChange={(v) => setC({ ...c, [ch]: v })} />
        </View>
      ))}
      <Muted>Dołączając akceptujesz regulamin programu. Zgody dotyczą wyłącznie tej firmy.</Muted>
      <Button title="Dołącz" kind="accent" onPress={() => onJoin(c)} />
    </Card>
  );
}

function VoucherCard({ v, tenant, act }: { v: Voucher; tenant: string; act: (fn: () => Promise<unknown>, ok?: string) => void }) {
  const [open, setOpen] = useState(false);
  const [to, setTo] = useState('');
  const untouched = v.balance === v.initial_value && ['ACTIVE'].includes(v.status);
  return (
    <Pressable onPress={() => setOpen(!open)}>
      <Card>
        <Text style={s.h2}>{money(v.balance)} <Text style={s.muted}>/ {money(v.initial_value)}</Text></Text>
        <Muted>{v.code} · {v.status}{v.expires_at ? ' · do ' + v.expires_at.slice(0, 10) : ''}</Muted>
        {open && (
          <>
            <View style={s.qrBox}><QRCode value={v.qr} size={200} /></View>
            {untouched && (
              <>
                <Field label="Podaruj znajomemu (telefon lub e-mail)" value={to} onChangeText={setTo} autoCapitalize="none" />
                <Button title="Przekaż voucher" kind="ghost" disabled={!to} onPress={() => act(() => api(`/me/vouchers/${v.id}/transfer`, { body: { recipient: to }, tenant }), 'Voucher przekazany.')} />
              </>
            )}
          </>
        )}
      </Card>
    </Pressable>
  );
}
