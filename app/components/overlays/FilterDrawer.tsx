/**
 * Drawer de filtros — dinâmico a partir de `/api/categorias/facetas`, com preview ao vivo.
 * Renderiza cada filtro pela sua `render_type`, honra a cascata `depends_on`
 * (seção dependente só aparece com o pai selecionado) e mostra contagem/disabled
 * por opção + total real no rodapé. A seleção (draft) é commit no "Ver N
 * produtos". A "Faixa de preço" é cosmética (sem efeito na query).
 */
import React, { useMemo, useState } from 'react';
import { ScrollView, View } from 'react-native';
import { colors } from '@/theme';
import {
  BottomSheet,
  Text,
  Button,
  FilterChip,
  CheckRow,
  ColorSwatch,
  SearchField,
} from '@/components/ui';
import { priceRanges } from '@/mocks';
import { useCatalogFilters } from '@/modules/catalog';
import type { FiltroCatalogo, FiltroOpcao, FiltrosPreviewParams } from '@/types/catalog';

function SectionTitle({ title }: { title: string }) {
  return (
    <Text size="base" weight="bold" style={{ paddingHorizontal: 16, paddingTop: 15, paddingBottom: 12 }}>
      {title}
    </Text>
  );
}

function Divider() {
  return <View style={{ height: 8, backgroundColor: colors.bg }} />;
}

const chipWrap = {
  flexDirection: 'row' as const,
  flexWrap: 'wrap' as const,
  gap: 8,
  paddingHorizontal: 16,
  paddingBottom: 15,
};

export function FilterDrawer({
  visible,
  onClose,
  filtros,
  onApply,
  buildPreviewParams,
}: {
  visible: boolean;
  onClose: () => void;
  filtros: Record<string, string[]>;
  onApply: (filtros: Record<string, string[]>) => void;
  buildPreviewParams: () => FiltrosPreviewParams;
}) {
  const previewParams = useMemo(buildPreviewParams, [buildPreviewParams]);
  const {
    sections,
    draft,
    total,
    filterCount,
    isSelected,
    toggle,
    preview,
    clearAll,
    isLoadingDefs,
  } = useCatalogFilters({ committed: filtros, previewParams, enabled: visible });

  const [motoQuery, setMotoQuery] = useState('');
  // Estado cosmético: preço não filtra (backend não suporta).
  const [price, setPrice] = useState<{ pmin: number; pmax: number }>({ pmin: 0, pmax: 120 });

  const optionDisabled = (filtroSlug: string, opcaoSlug: string) => {
    const pv = preview(filtroSlug, opcaoSlug);
    return (pv?.disabled ?? false) || pv?.total === 0;
  };
  const optionCount = (filtroSlug: string, opcaoSlug: string) =>
    preview(filtroSlug, opcaoSlug)?.total;

  const renderChips = (slug: string, options: FiltroOpcao[]) => (
    <View style={chipWrap}>
      {options.map((o) => (
        <FilterChip
          key={o.slug}
          label={o.label}
          on={isSelected(slug, o.slug)}
          count={optionCount(slug, o.slug)}
          disabled={optionDisabled(slug, o.slug)}
          onPress={() => toggle(slug, o.slug)}
        />
      ))}
    </View>
  );

  const renderSwatches = (slug: string, options: FiltroOpcao[]) => (
    <View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12, paddingHorizontal: 16, paddingBottom: 15 }}>
      {options.map((o) => {
        const hex = typeof o.metadata?.hex === 'string' ? (o.metadata.hex as string) : '#cccccc';
        return (
          <ColorSwatch
            key={o.slug}
            hex={hex}
            label={o.label}
            on={isSelected(slug, o.slug)}
            disabled={optionDisabled(slug, o.slug)}
            onPress={() => toggle(slug, o.slug)}
          />
        );
      })}
    </View>
  );

  const renderModelos = (slug: string, options: FiltroOpcao[], selectedMarcas: string[]) => {
    const narrowed = options
      .filter((o) => !selectedMarcas.length || (o.parent_slug && selectedMarcas.includes(o.parent_slug)))
      .filter((o) => o.label.toLowerCase().includes(motoQuery.toLowerCase()));

    return (
      <View>
        <View style={{ paddingHorizontal: 16, paddingBottom: 8 }}>
          <SearchField value={motoQuery} onChangeText={setMotoQuery} onClear={() => setMotoQuery('')} placeholder="Buscar modelo…" />
        </View>
        {narrowed.length === 0 ? (
          <Text size="md" color={colors.fgMuted} style={{ paddingHorizontal: 16, paddingBottom: 15 }}>
            Nenhum modelo para “{motoQuery}”
          </Text>
        ) : (
          <View style={{ paddingBottom: 8 }}>
            {narrowed.map((o) => (
              <CheckRow
                key={o.slug}
                name={o.label}
                count={optionCount(slug, o.slug)}
                on={isSelected(slug, o.slug)}
                disabled={optionDisabled(slug, o.slug)}
                onPress={() => toggle(slug, o.slug)}
              />
            ))}
          </View>
        )}
      </View>
    );
  };

  const renderSection = (section: FiltroCatalogo) => {
    if (section.render_type === 'color_swatch') return renderSwatches(section.slug, section.options);
    if (section.render_type === 'year_range') return renderChips(section.slug, section.options);
    if (section.slug === 'modelo_moto') {
      return renderModelos(section.slug, section.options, draft.marca_moto ?? []);
    }
    return renderChips(section.slug, section.options);
  };

  const footerLabel = total != null ? `Ver ${total} ${total === 1 ? 'produto' : 'produtos'}` : 'Ver produtos';

  return (
    <BottomSheet
      visible={visible}
      title="Filtros"
      onClose={onClose}
      footer={
        <View style={{ flexDirection: 'row', gap: 12 }}>
          <Button label="Limpar tudo" variant="ghost" disabled={filterCount === 0} onPress={clearAll} />
          <View style={{ flex: 1 }}>
            <Button
              label={footerLabel}
              block
              height={48}
              onPress={() => {
                onApply(draft);
                onClose();
              }}
            />
          </View>
        </View>
      }
    >
      <ScrollView style={{ maxHeight: 460 }}>
        {isLoadingDefs ? (
          <Text size="md" color={colors.fgMuted} style={{ padding: 16 }}>
            Carregando filtros…
          </Text>
        ) : (
          sections.map((section, i) => (
            <View key={section.slug}>
              {i > 0 ? <Divider /> : null}
              <SectionTitle title={section.label} />
              {renderSection(section)}
            </View>
          ))
        )}

        {/* Faixa de preço — cosmético (não filtra). */}
        <Divider />
        <SectionTitle title="Faixa de preço" />
        <View style={chipWrap}>
          {priceRanges.map(([min, max]) => {
            const on = price.pmin === min && price.pmax === max;
            const label = max >= 120 ? `Acima de R$ ${min}` : min === 0 ? `Até R$ ${max}` : `R$ ${min}–${max}`;
            return (
              <FilterChip
                key={label}
                label={label}
                on={on}
                onPress={() => setPrice(on ? { pmin: 0, pmax: 120 } : { pmin: min, pmax: max })}
              />
            );
          })}
        </View>
      </ScrollView>
    </BottomSheet>
  );
}

export default FilterDrawer;
