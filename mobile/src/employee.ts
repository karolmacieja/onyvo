import * as SecureStore from 'expo-secure-store';
import { api, CompanyProfile } from './api';
import { config } from './config';

/**
 * Employee cards (module Staff). The app stores only the secret card tokens from the card link / QR in the panel;
 * the card itself (code, today's status) is always fetched fresh, so a reissued or revoked card stops working.
 */
const KEY = 'ovyly.employeeCards';

export type EmployeeCard = {
  name: string; card_code: string; qr: string; group: string | null; rules: string | null; locations: string | null;
  on_duty: boolean; duty_source: 'SCHEDULE' | 'PIN' | 'MANAGER' | null;
  meals_per_day: number; meals_left_today: number; meal_allowance: number;
  on_duty_discount_percent: number; off_duty_discount_percent: number;
  discount_used_month: number; discount_limit_month: number | null; discount_left_month: number | null;
};
export type EmployeeCardEntry = { token: string; company: CompanyProfile; card: EmployeeCard };

export const DUTY_SOURCE: Record<string, string> = { SCHEDULE: 'wg grafiku', PIN: 'zalogowano do skanera', MANAGER: 'potwierdził manager' };

/** Accepts the full link (https://{tenant}/karta-pracownicza/{token}) or the bare 40-character token. */
export function extractToken(value: string): string | null {
  const v = value.trim();
  const m = v.match(/karta-pracownicza\/([A-Za-z0-9]{40})(?:[/?#]|$)/);
  if (m) return m[1];
  return /^[A-Za-z0-9]{40}$/.test(v) ? v : null;
}

/** What is kept on the device: enough to show the QR offline (the code itself is static until a new card). */
export type StoredCard = { token: string; code: string; name: string; company: string; color: string };

export async function storedCards(): Promise<StoredCard[]> {
  try {
    const raw = await SecureStore.getItemAsync(KEY);
    const list = raw ? JSON.parse(raw) : [];
    return Array.isArray(list) ? list.filter((c) => c && typeof c.token === 'string' && typeof c.code === 'string') : [];
  } catch {
    return [];
  }
}

async function save(cards: StoredCard[]): Promise<void> {
  if (cards.length) await SecureStore.setItemAsync(KEY, JSON.stringify(cards));
  else await SecureStore.deleteItemAsync(KEY);
}

const toStored = (e: EmployeeCardEntry): StoredCard => ({ token: e.token, code: e.card.card_code, name: e.card.name, company: e.company.name, color: e.company.colors.primary });

export async function fetchCard(token: string): Promise<EmployeeCardEntry> {
  const data = await api<{ company: CompanyProfile; card: EmployeeCard }>('/employee-cards/' + token);
  return { token, ...data };
}

/** Validates the card on the server before saving it; white-label builds accept only their own company's cards. */
export async function addCard(value: string): Promise<EmployeeCardEntry> {
  const token = extractToken(value);
  if (!token) throw new Error('To nie jest link karty pracowniczej. Zeskanuj kod „Dodaj do aplikacji” z panelu albo wklej cały link.');
  const entry = await fetchCard(token);
  if (config.tenantId && entry.company.tenant_id !== config.tenantId) throw new Error('Ta karta należy do innej firmy.');
  await save([...(await storedCards()).filter((c) => c.token !== token), toStored(entry)]);
  return entry;
}

export async function removeCard(token: string): Promise<void> {
  await save((await storedCards()).filter((c) => c.token !== token));
}

/** A card on screen: fresh from the server, or the saved code when offline (status unknown). */
export type CardView = { stored: StoredCard; live: EmployeeCardEntry | null };

/** Loads all saved cards; cards the server no longer knows (404: reissued / revoked) are removed. */
export async function loadCards(): Promise<{ cards: CardView[]; dropped: number }> {
  const saved = await storedCards();
  const cards: CardView[] = [];
  const keep: StoredCard[] = [];
  let dropped = 0;
  for (const c of saved) {
    try {
      const live = await fetchCard(c.token);
      if (config.tenantId && live.company.tenant_id !== config.tenantId) continue;
      const fresh = toStored(live);
      cards.push({ stored: fresh, live });
      keep.push(fresh);
    } catch (e: any) {
      if (e?.status === 404) dropped++;
      else { cards.push({ stored: c, live: null }); keep.push(c); }
    }
  }
  await save(keep);
  return { cards, dropped };
}
