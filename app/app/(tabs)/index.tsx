/** Catálogo — grade de produtos + busca, ordenação, filtros, lightbox, conta. */
import React, { useEffect, useRef, useState } from 'react';
import { BackHandler, FlatList, Pressable, View, useWindowDimensions } from 'react-native';
import Animated, { useAnimatedStyle, interpolate, Extrapolation } from 'react-native-reanimated';
import { router } from 'expo-router';
import { colors, radius } from '@/theme';
import {
  CategoryBar,
  ArvoreNav,
  SortRow,
  ProductCard,
  Skeleton,
  Icon,
  Text,
  SearchField,
  confirmPkgChangeResetQty,
} from '@/components/ui';
import { AppHeader } from '@/components/AppHeader';
import { FranjaCadastro, useMostraFranja } from '@/components/FranjaCadastro';
import { useHeroTransition, ImageRect } from '@/components/heroTransition';
import { useScrollCompress, CompressController, THRESHOLD_VH } from '@/components/scrollCompress';
import { SortMenu } from '@/components/overlays/SortMenu';
import { FilterDrawer } from '@/components/overlays/FilterDrawer';
import { Lightbox } from '@/components/overlays/Lightbox';
import { SearchPanel } from '@/components/overlays/SearchPanel';
import { embalagemPadrao } from '@/lib/precoUnitario';
import { PkgDrawer } from '@/components/overlays/PkgDrawer';
import { Product } from '@/mocks';
import { useCatalogProducts, useCatalogCategorias } from '@/modules/catalog';
import { useCart } from '@/modules/cart';
import { useSearch, useRecentSearches } from '@/modules/search';
import { useFavorites } from '@/modules/favorites';
import { LIST_WINDOW } from '@/lib/listWindow';

export default function CatalogoScreen() {
  const { isFavorite, toggle: toggleFavorite } = useFavorites();
  const { lineFor, add, setQty, remove, setEmbalagem } = useCart();

  // Dados do catálogo (listagem/filtros/ordenação/paginação) vêm prontos da logic.
  const {
    products,
    count,
    isLoading: loading,
    isError,
    retry,
    sortLabel,
    setSortLabel,
    filtros,
    applyFiltros,
    filterCount,
    buildPreviewParams,
    barra,
    temFiltros,
    escolherNaBarra,
    loadMore,
  } = useCatalogProducts();

  // Ponte CategoryBar (label) ↔ filtro "Tipo de produto" da listagem.
  const categorias = useCatalogCategorias(filtros, applyFiltros);

  // Busca real (debounce + mín. 3 chars + paginação) vem pronta da logic.
  const search = useSearch();
  const recent = useRecentSearches();

  const [sortOpen, setSortOpen] = useState(false);
  const [filterOpen, setFilterOpen] = useState(false);
  const [searchOpen, setSearchOpen] = useState(false);
  const [lightbox, setLightbox] = useState<Product | undefined>();
  const [lbOrigin, setLbOrigin] = useState<ImageRect | undefined>();
  const [pkgDrawer, setPkgDrawer] = useState<Product | undefined>();

  // Âncora do popover de ordenação (medida via measureInWindow na abertura).
  const sortRef = useRef<View>(null);

  // Transição hero da Lightbox: a imagem/pills do card de origem são controladas
  // pela Lightbox para o morph parecer contínuo (mesma imagem saindo do card).
  const hero = useHeroTransition();

  // Comprime header + barra de categorias conforme o scroll da grade.
  const compress = useScrollCompress();
  // Altura de repouso do overlay flutuante (header + categorias) → inset da lista.
  const [headerH, setHeaderH] = useState(0);
  // Altura só do header (sem a barra de categorias) → onde o painel de busca encosta.
  const [searchHeaderH, setSearchHeaderH] = useState(0);
  // A franja de cadastro entra/sai com a 1ª resposta da API (ou login): mede o overlay de novo.
  // shortcut: se mudar com a grade rolada (header comprimido), mede comprimido; só acontece fora do catálogo (login/logout).
  const mostraFranja = useMostraFranja();
  useEffect(() => setHeaderH(0), [mostraFranja]);

  // Busca: o campo do header vira o input real e o conteúdo da tela de busca
  // (recentes → resultados) aparece num painel ao redor dele. A regra (debounce,
  // mín. 3 chars, fetch real) mora na logic `useSearch`; aqui só `searchOpen` (UI).
  const openSearch = () => {
    search.setQuery('');
    setSearchOpen(true);
  };
  const closeSearch = () => {
    setSearchOpen(false);
    // Não reseta a query aqui: o painel mantém o conteúdo durante o fade-out
    // (o reset acontece no openSearch). Evita o flicker p/ "recentes" ao fechar.
  };
  // A busca não é um Modal: sem isto, o voltar do Android sai do app (o catálogo é
  // a raiz) em vez de fechar a busca.
  useEffect(() => {
    if (!searchOpen) return;
    const sub = BackHandler.addEventListener('hardwareBackPress', () => {
      setSearchOpen(false);
      return true;
    });
    return () => sub.remove();
  }, [searchOpen]);

  const openLightbox = (p: Product, origin?: ImageRect) => {
    setLbOrigin(origin);
    setLightbox(p);
  };

  const [selByProduct, setSelByProduct] = useState<Record<number, number>>({});

  const qtyOf = (id: number) => lineFor(id)?.qty ?? 0;
  // No carrinho vale a escolhida; fora dele, a escolhida aqui ou a mais econômica (#156).
  const selOf = (p: Product) => lineFor(p.id)?.pkgIndex ?? selByProduct[p.id] ?? embalagemPadrao(p.pkgs);

  // `v` é a quantidade absoluta vinda do stepper. Fora do carrinho: cria a linha;
  // dentro: ajusta (0 remove). A embalagem é a selecionada localmente (`selByProduct`).
  const setLineQty = (product: Product, v: number) => {
    const id = product.id;
    if (v <= 0) {
      remove(id);
      return;
    }
    if (lineFor(id)) {
      setQty(id, v);
    } else {
      const pkgIndex = selByProduct[id] ?? embalagemPadrao(product.pkgs);
      add({ product, quantidade_produto_id: product.pkgs[pkgIndex]?.id ?? 0, quantidade: v });
    }
  };

  const applyPkg = (product: Product, i: number) => {
    setSelByProduct((s) => ({ ...s, [product.id]: i }));
    if (lineFor(product.id)) setEmbalagem(product.id, product.pkgs[i]?.id ?? 0);
  };

  // Trocar embalagem: se o item já está no carrinho com qty>1, confirma reset p/ 1.
  const changePkg = (product: Product, i: number) => {
    if (i === selOf(product)) return;
    if (qtyOf(product.id) > 1) {
      confirmPkgChangeResetQty(() => {
        setLineQty(product, 1);
        applyPkg(product, i);
      });
    } else {
      applyPkg(product, i);
    }
  };

  return (
    <View style={{ flex: 1, backgroundColor: colors.bg }}>
      {loading ? (
        <CatalogSkeleton topInset={headerH} />
      ) : (
        <Animated.FlatList
          data={products}
          keyExtractor={(p) => String(p.id)}
          numColumns={2}
          onScroll={compress.onScroll}
          scrollEventThrottle={16}
          onEndReached={loadMore}
          onEndReachedThreshold={0.5}
          {...LIST_WINDOW}
          columnWrapperStyle={{ gap: 12, paddingHorizontal: 16 }}
          contentContainerStyle={{ gap: 12, paddingTop: headerH, paddingBottom: 24 }}
          ListHeaderComponent={
            <>
              <ArvoreNav
                barra={barra}
                tipo={categorias.activeLabel}
                onEscolher={escolherNaBarra}
              />
              <SortRow
                count={count}
                sortLabel={sortLabel}
                sortActive={sortOpen}
                filterCount={filterCount}
                onSort={() => setSortOpen(true)}
                onFilter={temFiltros ? () => setFilterOpen(true) : undefined}
                sortRef={sortRef}
              />
            </>
          }
          ListEmptyComponent={
            isError ? (
              <View testID="catalogo-erro" style={{ alignItems: 'center', gap: 12, padding: 32 }}>
                <Text weight="semibold">Não foi possível carregar os produtos.</Text>
                <Pressable testID="catalogo-tentar-de-novo" accessibilityRole="button" onPress={retry} style={{ minHeight: 44, justifyContent: 'center', paddingHorizontal: 16 }}>
                  <Text weight="semibold" color={colors.primaryStrong}>Tentar de novo</Text>
                </Pressable>
              </View>
            ) : null
          }
          renderItem={({ item }) => (
            <View style={{ flex: 1, maxWidth: '50%' }}>
              <ProductCard
                product={item}
                fav={isFavorite(item.id)}
                qty={qtyOf(item.id)}
                pkgIndex={selOf(item)}
                onPress={(origin) => openLightbox(item, origin)}
                onOpenDetails={() => router.push(`/produto/${item.id}`)}
                onToggleFav={() => toggleFavorite(item.id)}
                onQtyChange={(v) => setLineQty(item, v)}
                onSelectPkg={(i) => changePkg(item, i)}
                onOpenPkgDrawer={() => setPkgDrawer(item)}
                hero={hero}
              />
            </View>
          )}
        />
      )}

      {/* Painel de busca — conteúdo da tela de busca ao redor do campo do header.
          Renderizado antes do header flutuante p/ ficar por baixo dele (o campo
          continua visível/ativo por cima); encosta na base real do header. */}
      <SearchPanel
        visible={searchOpen}
        topInset={searchHeaderH || headerH}
        mode={search.mode}
        query={search.query}
        recents={recent.recents}
        results={search.results}
        count={search.count}
        onRunSearch={(q) => {
          search.submit(q);
          recent.add(q);
        }}
        onOpenProduct={(id) => {
          recent.add(search.query);
          closeSearch();
          router.push(`/produto/${id}`);
        }}
        onRemoveRecent={recent.remove}
        onClearRecents={recent.clear}
        onLoadMore={search.loadMore}
      />

      {/* Header + barra de categorias flutuam sobre a lista, p/ a lista passar
          atrás da barra e o backdrop blur ter o que borrar no fim da compressão.
          A altura de repouso é medida uma vez e vira o paddingTop da lista. */}
      <View
        style={{ position: 'absolute', top: 0, left: 0, right: 0 }}
        pointerEvents="box-none"
        onLayout={(e) => {
          const height = e?.nativeEvent?.layout?.height;
          if (height) setHeaderH((h) => h || height);
        }}
      >
        <View
          onLayout={(e) => {
            const height = e?.nativeEvent?.layout?.height;
            if (height) setSearchHeaderH(height);
          }}
        >
          <AppHeader
            logo
            variant="primary"
            compress={compress}
            rightLabel={searchOpen ? 'Cancelar' : undefined}
            onRightLabel={searchOpen ? closeSearch : undefined}
          >
            {searchOpen ? (
              <SearchField
                value={search.query}
                compress={compress}
                autoFocus
                onChangeText={search.setQuery}
                onSubmitEditing={() => search.submit(search.query)}
                onClear={() => search.setQuery('')}
              />
            ) : (
              <SearchTrigger onPress={openSearch} compress={compress} />
            )}
          </AppHeader>
        </View>
        {searchOpen ? null : <FranjaCadastro />}
        {searchOpen ? null : (
          <CategoryBar
            items={categorias.items}
            active={categorias.activeLabel}
            onSelect={categorias.selectByLabel}
            compress={compress}
          />
        )}
      </View>

      {/* Overlays */}
      <SortMenu visible={sortOpen} selected={sortLabel} onSelect={setSortLabel} onClose={() => setSortOpen(false)} anchorRef={sortRef} />
      <FilterDrawer
        visible={filterOpen}
        onClose={() => setFilterOpen(false)}
        filtros={filtros}
        onApply={applyFiltros}
        buildPreviewParams={buildPreviewParams}
      />
      <Lightbox
        visible={!!lightbox}
        product={lightbox}
        origin={lbOrigin}
        topInset={headerH}
        hero={hero}
        onClose={() => setLightbox(undefined)}
        onAdd={() => {
          if (lightbox) {
            const pkgIndex = selOf(lightbox);
            add({
              product: lightbox,
              quantidade_produto_id: lightbox.pkgs[pkgIndex]?.id ?? 0,
              quantidade: 1,
            });
          }
          setLightbox(undefined);
        }}
        onDetails={() => {
          const id = lightbox?.id;
          setLightbox(undefined);
          if (id) router.push(`/produto/${id}`);
        }}
      />
      <PkgDrawer
        visible={!!pkgDrawer}
        product={pkgDrawer}
        selected={pkgDrawer ? selOf(pkgDrawer) : 0}
        onSelect={(i) => pkgDrawer && changePkg(pkgDrawer, i)}
        onClose={() => setPkgDrawer(undefined)}
      />
    </View>
  );
}

const AnimatedPressable = Animated.createAnimatedComponent(Pressable);

function SearchTrigger({ onPress, compress }: { onPress: () => void; compress?: CompressController }) {
  const { height } = useWindowDimensions();
  // Conforme comprime, o input achata de leve (44 → 38).
  const has = !!compress;
  const threshold = height * THRESHOLD_VH;
  const flatStyle = useAnimatedStyle(() => ({
    height: has ? interpolate(compress!.scrollY.value, [0, threshold], [44, 38], Extrapolation.CLAMP) : 44,
  }));
  return (
    <AnimatedPressable
      onPress={onPress}
      style={[
        {
          flexDirection: 'row',
          alignItems: 'center',
          gap: 9,
          paddingHorizontal: 12,
          borderRadius: radius.btn,
          backgroundColor: colors.surface,
          // Mesma borda do SearchField em repouso → ao virar campo real, só muda
          // a cor da borda (foco), sem deslocar o conteúdo nem mudar o tamanho.
          borderWidth: 1,
          borderColor: colors.borderSubtle,
        },
        flatStyle,
      ]}
    >
      <Icon name="search" size={18} color={colors.fgMuted} />
      <Text size="base" color={colors.fgSubtle}>
        Buscar produtos…
      </Text>
    </AnimatedPressable>
  );
}

function CatalogSkeleton({ topInset }: { topInset: number }) {
  return (
    <FlatList
      data={[0, 1, 2, 3]}
      keyExtractor={(i) => String(i)}
      numColumns={2}
      columnWrapperStyle={{ gap: 12, paddingHorizontal: 16 }}
      contentContainerStyle={{ gap: 12, paddingTop: topInset || 50 }}
      scrollEnabled={false}
      renderItem={() => (
        <View style={{ flex: 1, maxWidth: '50%', backgroundColor: colors.surface, borderRadius: 12, overflow: 'hidden' }}>
          <Skeleton width="100%" height={160} radius={0} />
          <View style={{ padding: 10, gap: 8 }}>
            <Skeleton width="40%" height={10} />
            <Skeleton width="92%" height={12} />
            <Skeleton width="60%" height={12} />
            <Skeleton width="45%" height={16} />
            <Skeleton width="100%" height={40} radius={10} />
          </View>
        </View>
      )}
    />
  );
}
