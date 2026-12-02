import React from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Text, TextInput, TextInputProps, View, ViewStyle } from 'react-native';
import { config } from './config';

export const colors = { navy: '#14232B', mint: '#45D6AF', light: '#E9F3EE', grey: '#77858C', white: '#FFFFFF', danger: '#C8384B', bg: '#F4F8F6' };

export function Button({ title, onPress, kind = 'primary', disabled, style }: { title: string; onPress: () => void; kind?: 'primary' | 'accent' | 'ghost'; disabled?: boolean; style?: ViewStyle }) {
  const bg = kind === 'primary' ? config.primary : kind === 'accent' ? config.accent : 'transparent';
  const fg = kind === 'primary' ? colors.white : colors.navy;
  return (
    <Pressable onPress={onPress} disabled={disabled} style={({ pressed }) => [s.btn, { backgroundColor: bg, opacity: disabled ? 0.5 : pressed ? 0.85 : 1, borderWidth: kind === 'ghost' ? 1 : 0 }, style]}>
      <Text style={[s.btnText, { color: fg }]}>{title}</Text>
    </Pressable>
  );
}

export function Field(props: TextInputProps & { label: string }) {
  return (
    <View style={{ marginBottom: 12 }}>
      <Text style={s.label}>{props.label}</Text>
      <TextInput placeholderTextColor={colors.grey} {...props} style={[s.input, props.style]} />
    </View>
  );
}

export const Card = ({ children, style }: { children: React.ReactNode; style?: ViewStyle }) => <View style={[s.card, style]}>{children}</View>;
export const H1 = ({ children }: { children: React.ReactNode }) => <Text style={s.h1}>{children}</Text>;
export const Muted = ({ children }: { children: React.ReactNode }) => <Text style={s.muted}>{children}</Text>;
export const ErrorText = ({ children }: { children?: React.ReactNode }) => (children ? <Text style={s.error}>{children}</Text> : null);
export const Loading = () => <View style={{ padding: 40 }}><ActivityIndicator color={config.primary} /></View>;

export const s = StyleSheet.create({
  screen: { flex: 1, backgroundColor: colors.bg },
  content: { padding: 16, paddingBottom: 40 },
  btn: { paddingVertical: 14, paddingHorizontal: 18, borderRadius: 12, alignItems: 'center', borderColor: '#D6E2DC', marginVertical: 4 },
  btnText: { fontSize: 16, fontWeight: '700' },
  label: { fontWeight: '600', marginBottom: 4, color: colors.navy },
  input: { borderWidth: 1, borderColor: '#D6E2DC', borderRadius: 10, padding: 12, fontSize: 16, backgroundColor: colors.white, color: colors.navy },
  card: { backgroundColor: colors.white, borderRadius: 14, padding: 16, marginBottom: 12, borderWidth: 1, borderColor: '#D6E2DC' },
  h1: { fontSize: 24, fontWeight: '800', color: colors.navy, marginBottom: 8 },
  h2: { fontSize: 18, fontWeight: '700', color: colors.navy, marginVertical: 8 },
  muted: { color: colors.grey },
  error: { color: colors.danger, marginVertical: 6 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  big: { fontSize: 30, fontWeight: '800' },
  qrBox: { backgroundColor: colors.white, padding: 12, borderRadius: 12, alignSelf: 'center', marginVertical: 12 },
});
