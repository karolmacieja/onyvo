import * as Device from 'expo-device';
import * as Notifications from 'expo-notifications';
import Constants from 'expo-constants';
import { Platform } from 'react-native';
import { api } from './api';
import { config } from './config';

let lastToken: string | null = null;

Notifications.setNotificationHandler({
  handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
});

/**
 * Registers the Expo push token. Shared OVYLY App: no tenant (messages of every company present in the app that the
 * customer allowed). White-label app: its tenant only.
 */
export async function registerForPush(): Promise<void> {
  if (!Device.isDevice) return;
  const current = await Notifications.getPermissionsAsync();
  const status = current.granted ? 'granted' : (await Notifications.requestPermissionsAsync()).status;
  if (status !== 'granted') return;
  if (Platform.OS === 'android') {
    await Notifications.setNotificationChannelAsync('default', { name: 'Powiadomienia', importance: Notifications.AndroidImportance.DEFAULT });
  }
  const projectId = (Constants.expoConfig?.extra as any)?.eas?.projectId;
  const { data } = await Notifications.getExpoPushTokenAsync(projectId ? { projectId } : undefined);
  lastToken = data;
  await api('/me/push-tokens', { body: { token: data, platform: Platform.OS === 'ios' ? 'ios' : 'android', tenant_id: config.tenantId } });
}

export async function unregisterPush(): Promise<void> {
  await api('/me/logout', { body: { token: lastToken } });
}
