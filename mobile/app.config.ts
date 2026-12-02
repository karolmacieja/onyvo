import type { ExpoConfig } from 'expo/config';

/**
 * One codebase, many builds (no forking):
 *  - ORYVO App (Stage 4A): shared multi-tenant app — leave ORYVO_TENANT_ID empty.
 *  - ORYVO App Individual Enterprise (Stage 4B): dedicated white-label app of one company — set ORYVO_TENANT_ID,
 *    name, ids and colours (see eas.json build profiles). Published on the client's developer accounts.
 */
const env = process.env;
const tenantId = env.ORYVO_TENANT_ID || '';
const name = env.APP_NAME || 'ORYVO';
const primary = env.PRIMARY_COLOR || '#14232B';

const config: ExpoConfig = {
  name,
  slug: env.APP_SLUG || 'oryvo',
  scheme: env.APP_SCHEME || 'oryvo',
  version: '1.0.0',
  orientation: 'portrait',
  icon: env.APP_ICON || './assets/icon.png',
  userInterfaceStyle: 'automatic',
  ios: {
    bundleIdentifier: env.IOS_BUNDLE_ID || 'pl.oryvo.app',
    supportsTablet: false,
    associatedDomains: tenantId ? [] : ['applinks:' + (env.ORYVO_ROOT_DOMAIN || 'oryvo.pl')],
    infoPlist: { NSCameraUsageDescription: 'Aparat służy do skanowania kodów QR w lokalach.' },
  },
  android: {
    package: env.ANDROID_PACKAGE || 'pl.oryvo.app',
    adaptiveIcon: { foregroundImage: './assets/adaptive-icon.png', backgroundColor: primary },
    intentFilters: tenantId ? [] : [{
      action: 'VIEW', autoVerify: true, category: ['BROWSABLE', 'DEFAULT'],
      data: [{ scheme: 'https', host: env.ORYVO_ROOT_DOMAIN || 'oryvo.pl', pathPrefix: '/c/' }],
    }],
  },
  plugins: ['expo-router', 'expo-secure-store', 'expo-notifications', ['expo-camera', { cameraPermission: 'Aparat służy do skanowania kodów QR w lokalach.' }]],
  extra: {
    apiUrl: env.ORYVO_API_URL || 'https://api.oryvo.pl/v1',
    rootDomain: env.ORYVO_ROOT_DOMAIN || 'oryvo.pl',
    tenantId,
    primary,
    accent: env.ACCENT_COLOR || '#45D6AF',
    eas: { projectId: env.EAS_PROJECT_ID },
  },
};

export default config;
