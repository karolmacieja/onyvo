import { Stack } from 'expo-router';
import { StatusBar } from 'expo-status-bar';
import { SafeAreaProvider } from 'react-native-safe-area-context';
import { config } from '../src/config';
import { SessionProvider } from '../src/session';

export default function RootLayout() {
  return (
    <SafeAreaProvider>
      <SessionProvider>
        <StatusBar style="light" />
        <Stack screenOptions={{ headerStyle: { backgroundColor: config.primary }, headerTintColor: '#fff', headerTitleStyle: { fontWeight: '700' } }}>
          <Stack.Screen name="index" options={{ headerShown: false }} />
          <Stack.Screen name="login" options={{ title: 'Logowanie' }} />
          <Stack.Screen name="wallet" options={{ title: 'Portfel', headerBackVisible: false, animation: 'none' }} />
          <Stack.Screen name="discover" options={{ title: 'Odkrywaj', headerBackVisible: false, animation: 'none' }} />
          <Stack.Screen name="company/[id]" options={{ title: '' }} />
          <Stack.Screen name="reward/[target]" options={{ title: 'Odbiór', presentation: 'modal' }} />
          <Stack.Screen name="qr" options={{ title: 'Mój kod', presentation: 'modal' }} />
          <Stack.Screen name="scan" options={{ title: 'Skanuj kod lokalu' }} />
          <Stack.Screen name="settings" options={{ title: 'Konto', headerBackVisible: false, animation: 'none' }} />
          <Stack.Screen name="c/[slug]" options={{ title: '' }} />
          <Stack.Screen name="employee/index" options={{ title: 'Karta pracownicza' }} />
          <Stack.Screen name="employee/add" options={{ title: 'Dodaj kartę pracowniczą' }} />
        </Stack>
      </SessionProvider>
    </SafeAreaProvider>
  );
}
