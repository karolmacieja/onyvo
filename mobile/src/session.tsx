import * as SecureStore from 'expo-secure-store';
import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api, loadToken, setToken } from './api';
import { registerForPush, unregisterPush } from './push';

type Me = { id: string; name: string | null; email: string | null; phone: string | null; universal_qr: string };
type Visibility = 'mine' | 'all';

type Session = {
  ready: boolean;
  me: Me | null;
  /** Stage 4A visibility mode: only networks I tried ("mine") or the full platform catalog ("all"). */
  visibility: Visibility;
  setVisibility(v: Visibility): void;
  /** Company pinned by scanning a venue QR / deep link. */
  pinned: string | null;
  setPinned(tenantId: string | null): void;
  signIn(token: string): Promise<void>;
  signOut(): Promise<void>;
};

const Ctx = createContext<Session | null>(null);
const PREFS = 'oryvo.prefs';

export function SessionProvider({ children }: { children: React.ReactNode }) {
  const [ready, setReady] = useState(false);
  const [me, setMe] = useState<Me | null>(null);
  const [visibility, setVis] = useState<Visibility>('mine');
  const [pinned, setPin] = useState<string | null>(null);

  const savePrefs = (v: Visibility, p: string | null) => SecureStore.setItemAsync(PREFS, JSON.stringify({ visibility: v, pinned: p }));

  useEffect(() => {
    (async () => {
      try {
        const prefs = JSON.parse((await SecureStore.getItemAsync(PREFS)) ?? '{}');
        if (prefs.visibility) setVis(prefs.visibility);
        if (prefs.pinned) setPin(prefs.pinned);
        if (await loadToken()) {
          setMe(await api<Me>('/me'));
          registerForPush().catch(() => {});
        }
      } catch {
        await setToken(null);
      } finally {
        setReady(true);
      }
    })();
  }, []);

  const signIn = useCallback(async (token: string) => {
    await setToken(token);
    setMe(await api<Me>('/me'));
    registerForPush().catch(() => {});
  }, []);

  const signOut = useCallback(async () => {
    await unregisterPush().catch(() => {});
    await setToken(null);
    setMe(null);
  }, []);

  return (
    <Ctx.Provider value={{
      ready, me, visibility, pinned, signIn, signOut,
      setVisibility: (v) => { setVis(v); savePrefs(v, pinned); },
      setPinned: (p) => { setPin(p); savePrefs(visibility, p); },
    }}>
      {children}
    </Ctx.Provider>
  );
}

export function useSession(): Session {
  const s = useContext(Ctx);
  if (!s) throw new Error('SessionProvider missing');
  return s;
}
