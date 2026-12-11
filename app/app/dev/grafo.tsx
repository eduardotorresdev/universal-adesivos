/**
 * Navegador do grafo de telas (docs/screen-graph.json) — só em dev (__DEV__).
 * `/dev/grafo?node=<id>` mostra a tela, suas saídas/entradas (clicáveis, andam no grafo)
 * e botões que abrem cada estado capturado (shots) no app de verdade.
 * Agentes: prefira `node scripts/screen-graph.mjs` (CLI) + docs/screens/*.png|txt.
 */
import React from 'react';
import { Pressable, ScrollView, View } from 'react-native';
import { Redirect, router, useLocalSearchParams } from 'expo-router';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Text } from '@/components/ui';
import { colors } from '@/theme';
import graph from '@/docs/screen-graph.json';

type Edge = { from: string; to: string; kind: string; trigger: string; when?: string; src: string };
type Shot = { name?: string; url: string; session: string };
type Node = { route: string | null; file: string | null; summary: string; overlays?: string[] };

const nodes = graph.nodes as Record<string, Node>;
const edges = graph.edges as Edge[];
const shots = graph.shots as Record<string, Shot[]>;
const isTab = (id: string) => id.startsWith('tabs.');
const outOf = (id: string) => edges.filter((e) => e.from === id || (e.from === 'tabs.*' && isTab(id) && e.to !== id));
const inTo = (id: string) => edges.filter((e) => e.to === id);

function Chip({ label, active, onPress }: { label: string; active?: boolean; onPress: () => void }) {
  return (
    <Pressable
      onPress={onPress}
      style={{
        paddingHorizontal: 10,
        paddingVertical: 6,
        borderRadius: 999,
        backgroundColor: active ? colors.primary : colors.surface,
        borderWidth: 1,
        borderColor: active ? colors.primary : colors.border,
      }}
    >
      <Text size="sm" weight="semibold" color={active ? colors.fgOnInverse : colors.fg}>
        {label}
      </Text>
    </Pressable>
  );
}

function EdgeRow({ e, dir, go }: { e: Edge; dir: 'out' | 'in'; go: (id: string) => void }) {
  const other = dir === 'out' ? e.to : e.from;
  const navigable = !!nodes[other];
  return (
    <Pressable
      disabled={!navigable}
      onPress={() => go(other)}
      style={{ padding: 12, backgroundColor: colors.surface, borderRadius: 12, borderWidth: 1, borderColor: colors.borderSubtle, gap: 2 }}
    >
      <Text weight="semibold" color={navigable ? colors.primaryStrong : colors.fgMuted}>
        {dir === 'out' ? '→' : '←'} {other} <Text size="xs" color={colors.fgSubtle}>[{e.kind}]</Text>
      </Text>
      <Text size="sm">{e.trigger}</Text>
      {e.when ? <Text size="xs" color={colors.fgMuted}>if {e.when}</Text> : null}
      <Text size="xs" color={colors.fgSubtle}>{e.src}</Text>
    </Pressable>
  );
}

function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <View style={{ gap: 8 }}>
      <Text weight="bold" size="lg">{title}</Text>
      {children}
    </View>
  );
}

export default function GrafoScreen() {
  const { node } = useLocalSearchParams<{ node?: string }>();
  if (!__DEV__) return <Redirect href="/" />;

  const id = node && nodes[node] ? node : graph.root;
  const n = nodes[id];
  const go = (next: string) => router.setParams({ node: next });

  return (
    <SafeAreaView style={{ flex: 1, backgroundColor: colors.bg }}>
      <ScrollView contentContainerStyle={{ padding: 16, gap: 20 }}>
        <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
          {Object.keys(nodes).map((k) => (
            <Chip key={k} label={k} active={k === id} onPress={() => go(k)} />
          ))}
        </View>

        <View style={{ gap: 4 }}>
          <Text size="xl" weight="bold">{id}</Text>
          <Text color={colors.fgMuted}>{n.route ?? '—'}  ·  {n.file ?? '—'}</Text>
          <Text>{n.summary}</Text>
          {n.overlays ? <Text size="sm" color={colors.fgMuted}>Overlays: {n.overlays.join('; ')}</Text> : null}
        </View>

        {shots[id]?.length ? (
          <Section title="Abrir no app">
            <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 6 }}>
              {shots[id].map((s) => (
                <Chip key={s.name ?? 'default'} label={`${s.name ?? 'padrão'} (${s.session})`} onPress={() => router.push(s.url as never)} />
              ))}
            </View>
          </Section>
        ) : null}

        <Section title={`Saídas (${outOf(id).length})`}>
          {outOf(id).map((e, i) => <EdgeRow key={i} e={e} dir="out" go={go} />)}
        </Section>
        <Section title={`Entradas (${inTo(id).length})`}>
          {inTo(id).map((e, i) => <EdgeRow key={i} e={e} dir="in" go={go} />)}
        </Section>
      </ScrollView>
    </SafeAreaView>
  );
}
