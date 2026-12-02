import * as SecureStore from 'expo-secure-store';
import { config } from './config';

const TOKEN_KEY = 'oryvo.token';
let token: string | null = null;

export async function loadToken(): Promise<string | null> {
  token = await SecureStore.getItemAsync(TOKEN_KEY);
  return token;
}

export async function setToken(value: string | null): Promise<void> {
  token = value;
  if (value) await SecureStore.setItemAsync(TOKEN_KEY, value);
  else await SecureStore.deleteItemAsync(TOKEN_KEY);
}

export class ApiError extends Error {
  constructor(public status: number, public key: string, message: string) {
    super(message);
  }
}

/** ORYVO Core REST API. `tenant` sets X-Tenant-ID (company context). */
export async function api<T = any>(path: string, options: { method?: string; body?: unknown; tenant?: string | null } = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (options.body !== undefined) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = `Bearer ${token}`;
  if (options.tenant) headers['X-Tenant-ID'] = options.tenant;
  const res = await fetch(config.apiUrl + path, {
    method: options.method ?? (options.body !== undefined ? 'POST' : 'GET'),
    headers,
    body: options.body !== undefined ? JSON.stringify(options.body) : undefined,
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    throw new ApiError(res.status, data.error ?? 'http.' + res.status, data.message ?? 'Coś poszło nie tak. Spróbuj ponownie.');
  }
  return data as T;
}

export const money = (grosze: number | null | undefined): string =>
  grosze == null ? '—' : (grosze / 100).toFixed(2).replace('.', ',').replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' zł';

export type WalletEntry = {
  company: { tenant_id: string; name: string; color: string };
  points: number;
  stamps: number;
  vouchers: Voucher[];
  rewards: { id: number; name: string; expires_at: string | null }[];
};

export type Voucher = { id: number; code: string; qr: string; status: string; type: string; balance: number; initial_value: number; expires_at: string | null; url: string };

export type CompanyProfile = {
  tenant_id: string; slug: string; name: string; industry: string; tagline: string | null; web_url: string;
  colors: { primary: string; accent: string }; logo_url: string | null; cities: string[];
  modules: { vouchers: boolean; rewards: boolean; shop: boolean; bookings: boolean };
  dedicated_app: { ios: string | null; android: string | null } | null;
  locations?: { id: number; name: string; address: string | null; city: string | null }[];
  rewards?: { name: string; cost_points: number | null; cost_stamps: number | null; availability: string }[];
};
