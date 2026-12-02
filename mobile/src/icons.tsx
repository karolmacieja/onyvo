import React from 'react';
import Svg, { Circle, Path, Rect } from 'react-native-svg';

/** A few Lucide icons (ISC licence), drawn with react-native-svg so the app needs no icon font. */
const ICONS: Record<string, React.ReactNode> = {
  gift: <><Rect x="3" y="8" width="18" height="4" rx="1" /><Path d="M12 8v13" /><Path d="M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7" /><Path d="M7.5 8a2.5 2.5 0 0 1 0-5A4.8 8 0 0 1 12 8a4.8 8 0 0 1 4.5-5 2.5 2.5 0 0 1 0 5" /></>,
  award: <><Path d="m15.477 12.89 1.515 8.526a.5.5 0 0 1-.81.47l-3.58-2.687a1 1 0 0 0-1.197 0l-3.586 2.686a.5.5 0 0 1-.81-.469l1.514-8.526" /><Circle cx="12" cy="8" r="6" /></>,
  target: <><Circle cx="12" cy="12" r="10" /><Circle cx="12" cy="12" r="6" /><Circle cx="12" cy="12" r="2" /></>,
  user: <><Circle cx="12" cy="8" r="5" /><Path d="M20 21a8 8 0 0 0-16 0" /></>,
  wallet: <><Path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1" /><Path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4" /></>,
  compass: <><Circle cx="12" cy="12" r="10" /><Path d="m16.24 7.76-1.804 5.411a2 2 0 0 1-1.265 1.265L7.76 16.24l1.804-5.411a2 2 0 0 1 1.265-1.265z" /></>,
  scan: <><Path d="M3 7V5a2 2 0 0 1 2-2h2" /><Path d="M17 3h2a2 2 0 0 1 2 2v2" /><Path d="M21 17v2a2 2 0 0 1-2 2h-2" /><Path d="M7 21H5a2 2 0 0 1-2-2v-2" /><Path d="M7 12h10" /></>,
  qr: <><Rect width="5" height="5" x="3" y="3" rx="1" /><Rect width="5" height="5" x="16" y="3" rx="1" /><Rect width="5" height="5" x="3" y="16" rx="1" /><Path d="M21 16h-3a2 2 0 0 0-2 2v3" /><Path d="M21 21v.01" /><Path d="M12 7v3a2 2 0 0 1-2 2H7" /><Path d="M3 12h.01" /><Path d="M12 3h.01" /><Path d="M12 16v.01" /><Path d="M16 12h1" /><Path d="M21 12v.01" /><Path d="M12 21v-1" /></>,
};

export type IconName = keyof typeof ICONS;

export function Icon({ name, size = 22, color }: { name: string; size?: number; color: string }) {
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={1.9} strokeLinecap="round" strokeLinejoin="round">
      {ICONS[name] ?? null}
    </Svg>
  );
}
