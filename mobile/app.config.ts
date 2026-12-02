import type { ExpoConfig } from 'expo/config';

/**
 * One codebase, many builds (no forking):
 *  - OVYLY App (Stage 4A): shared multi-tenant app — leave OVYLY_TENANT_ID empty.
 *  - OVYLY App Individual Enterprise (Stage 4B): dedicated white-label app of one company — set OVYLY_TENANT_ID,
 *    name, ids and colours (see eas.json build profiles). Published on the client's developer accounts.
 */
const env = process.env;
const tenantId = env.OVYLY_TENANT_ID || '';
const name = env.APP_NAME || 'OVYLY';
const primary = env.PRIMARY_COLOR || '#14232B';

const config: ExpoConfig = {
  name,
  slug: env.APP_SLUG || 'ovyly',
  scheme: env.APP_SCHEME || 'ovyly',
  version: '1.0.0',
  orientation: 'portrait',
  icon: env.APP_ICON || './assets/icon.png',
  userInterfaceStyle: 'automatic',
  ios: {
    bundleIdentifier: env.IOS_BUNDLE_ID || 'pl.ovyly.app',
    supportsTablet: false,
    associatedDomains: tenantId ? [] : ['applinks:' + (env.OVYLY_ROOT_DOMAIN || 'ovyly.pl')],
    infoPlist: { NSCameraUsageDescription: 'Aparat służy do skanowania kodów QR w lokalach.' },
  },
  android: {
    package: env.ANDROID_PACKAGE || 'pl.ovyly.app',
    adaptiveIcon: { foregroundImage: './assets/adaptive-icon.png', backgroundColor: primary },
    intentFilters: tenantId ? [] : [{
      action: 'VIEW', autoVerify: true, category: ['BROWSABLE', 'DEFAULT'],
      data: [{ scheme: 'https', host: env.OVYLY_ROOT_DOMAIN || 'ovyly.pl', pathPrefix: '/c/' }],
    }],
  },
  plugins: ['expo-router', 'expo-secure-store', 'expo-notifications', ['expo-camera', { cameraPermission: 'Aparat służy do skanowania kodów QR w lokalach.' }]],
  extra: {
    apiUrl: env.OVYLY_API_URL || 'https://api.ovyly.pl/v1',
    rootDomain: env.OVYLY_ROOT_DOMAIN || 'ovyly.pl',
    tenantId,
    primary,
    accent: env.ACCENT_COLOR || '#45D6AF',
    eas: { projectId: env.EAS_PROJECT_ID },
  },
};

export default config;
