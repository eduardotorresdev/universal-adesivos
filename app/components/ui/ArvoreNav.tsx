/** Navegação Tipo › Marca › Modelo (ADR 0022): chips de marca do tipo escolhido e, escolhida a marca, de modelo. */
import React from 'react';
import { ScrollView, View } from 'react-native';
import { FilterChip } from './Filters';
import { MARCA, caminhoDe, escolherMarca, escolherModelo } from '@/modules/catalog/logic/arvore';
import type { FiltrosDraft } from '@/modules/catalog/logic/filtros';
import type { ArvoreTipo } from '@/types/catalog';

function Linha({ children }: { children: React.ReactNode }) {
  return (
    // Folga de 3 px p/ a moldura de toque do FilterChip (#93) não ser cortada pelo scroll; a margem negativa mantém o layout.
    <ScrollView horizontal showsHorizontalScrollIndicator={false} style={{ marginVertical: -3 }} contentContainerStyle={{ gap: 8, paddingHorizontal: 16, paddingVertical: 3 }}>
      {children}
    </ScrollView>
  );
}

export function ArvoreNav({
  arvore,
  filtros,
  onChange,
}: {
  arvore: ArvoreTipo[] | null;
  filtros: FiltrosDraft;
  onChange: (next: FiltrosDraft) => void;
}) {
  const { tipo, marca, modelo } = caminhoDe(filtros, arvore);
  if (!tipo || tipo.marcas.length === 0) return null;
  // Várias marcas marcadas na gaveta: nenhuma isolada, mas "Todas" também não vale.
  const semMarca = !filtros[MARCA]?.length;

  return (
    <View testID="arvore-nav" style={{ gap: 8, paddingTop: 12 }}>
      <Linha>
        <FilterChip label="Todas as marcas" on={semMarca} onPress={() => onChange(escolherMarca(filtros, null))} />
        {tipo.marcas.map((m) => (
          <FilterChip key={m.id} label={m.title} count={m.produtos} on={marca?.id === m.id} onPress={() => onChange(escolherMarca(filtros, m.slug))} />
        ))}
      </Linha>
      {marca && marca.modelos.length > 0 ? (
        <Linha>
          <FilterChip label="Todos os modelos" on={!modelo} onPress={() => onChange(escolherModelo(filtros, null))} />
          {marca.modelos.map((m) => (
            <FilterChip key={m.id} label={m.title} count={m.produtos} on={modelo?.id === m.id} onPress={() => onChange(escolherModelo(filtros, m.slug))} />
          ))}
        </Linha>
      ) : null}
    </View>
  );
}
