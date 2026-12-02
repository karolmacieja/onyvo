import React from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Icon } from './icons';
import { colors } from './ui';

export type TabItem<K extends string = string> = { key: K; label: string; icon: string };

/**
 * Bottom bar shared by the whole app: at most 5 items, the loyalty card / own QR is the main action and always sits in
 * the middle, raised above the bar (same rule as the web PWA).
 */
export function withCardInMiddle<K extends string>(others: TabItem<K>[], card: TabItem<K>): TabItem<K>[] {
  const rest = others.slice(0, 4);
  return [...rest.slice(0, Math.floor(rest.length / 2)), card, ...rest.slice(Math.floor(rest.length / 2))];
}

export function TabBar<K extends string>({ items, active, cardKey, onSelect, accent = colors.mint }: {
  items: TabItem<K>[]; active: K; cardKey: K; onSelect: (k: K) => void; accent?: string;
}) {
  const insets = useSafeAreaInsets();
  return (
    <View style={[st.bar, { bottom: Math.max(insets.bottom, 12) }]} accessibilityRole="tablist">
      {items.map((it) => {
        const on = it.key === active;
        if (it.key === cardKey) {
          return (
            <Pressable key={it.key} onPress={() => onSelect(it.key)} style={st.item} accessibilityRole="tab" accessibilityState={{ selected: on }} accessibilityLabel={it.label}>
              <View style={[st.card, { backgroundColor: on ? colors.navy : accent }]}>
                <Icon name={it.icon} size={28} color={on ? accent : colors.navy} />
              </View>
              <Text style={[st.label, { color: colors.navy, fontWeight: '800' }]}>{it.label}</Text>
            </Pressable>
          );
        }
        return (
          <Pressable key={it.key} onPress={() => onSelect(it.key)} style={st.item} accessibilityRole="tab" accessibilityState={{ selected: on }}>
            <Icon name={it.icon} color={on ? '#2BBF97' : colors.grey} />
            <Text style={[st.label, { color: on ? colors.navy : colors.grey }]}>{it.label}</Text>
          </Pressable>
        );
      })}
    </View>
  );
}

/** Bottom padding for scroll views so content is never hidden under the bar. */
export const TAB_BAR_SPACE = 130;

const st = StyleSheet.create({
  bar: { position: 'absolute', left: 12, right: 12, flexDirection: 'row', justifyContent: 'space-around', alignItems: 'flex-end',
    backgroundColor: colors.white, borderRadius: 22, paddingVertical: 8, borderWidth: 1, borderColor: '#DCE8E2',
    shadowColor: '#14232B', shadowOpacity: 0.16, shadowRadius: 18, shadowOffset: { width: 0, height: 8 }, elevation: 10 },
  item: { flex: 1, alignItems: 'center', gap: 3 },
  label: { fontSize: 11, fontWeight: '600' },
  card: { width: 62, height: 62, borderRadius: 20, alignItems: 'center', justifyContent: 'center', marginTop: -34, borderWidth: 5, borderColor: colors.white,
    shadowColor: '#45D6AF', shadowOpacity: 0.55, shadowRadius: 12, shadowOffset: { width: 0, height: 8 }, elevation: 8 },
});
