import Constants from 'expo-constants';

const extra = (Constants.expoConfig?.extra ?? {}) as Record<string, string | undefined>;

export const config = {
  apiUrl: (extra.apiUrl ?? 'https://api.ovyly.pl/v1').replace(/\/$/, ''),
  rootDomain: extra.rootDomain ?? 'ovyly.pl',
  /** Set only in dedicated white-label builds (Stage 4B). */
  tenantId: extra.tenantId || null,
  primary: extra.primary ?? '#14232B',
  accent: extra.accent ?? '#45D6AF',
};

export const isWhiteLabel = !!config.tenantId;
