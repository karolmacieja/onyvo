import { router } from 'expo-router';
import React from 'react';
import { TabBar, TabItem } from './tabbar';

type Key = 'wallet' | 'discover' | 'qr' | 'scan' | 'settings';
const ROUTES: Record<Key, '/wallet' | '/discover' | '/qr' | '/scan' | '/settings'> = {
  wallet: '/wallet', discover: '/discover', qr: '/qr', scan: '/scan', settings: '/settings',
};

/** Bottom bar of the shared OVYLY App (not white-label): 5 items, own QR code raised in the middle. */
export function AppBar({ active, discover = true }: { active: Key; discover?: boolean }) {
  const items: TabItem<Key>[] = [
    { key: 'wallet', label: 'Portfel', icon: 'wallet' },
    ...(discover ? [{ key: 'discover' as Key, label: 'Odkrywaj', icon: 'compass' }] : []),
    { key: 'qr', label: 'Mój kod', icon: 'qr' },
    { key: 'scan', label: 'Skanuj', icon: 'scan' },
    { key: 'settings', label: 'Konto', icon: 'user' },
  ];
  const go = (k: Key) => {
    if (k === active) return;
    // The QR code is a modal on top of the current screen; the other items swap the tab screen.
    if (k === 'qr' || k === 'scan') router.push(ROUTES[k]);
    else router.replace(ROUTES[k]);
  };
  return <TabBar items={items} active={active} cardKey="qr" onSelect={go} />;
}
