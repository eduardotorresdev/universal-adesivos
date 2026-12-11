/**
 * Janela de virtualização das listas de produto com paginação infinita (#178).
 * O padrão do FlatList (`windowSize` 21) mantém ~10 telas montadas de cada lado,
 * com um bitmap por card; em Android modesto isso derruba o app por memória.
 * 5 = 2 telas acima + 2 abaixo da visível. Os lotes contam linhas da lista
 * (na grade de 2 colunas, 6 linhas = 12 cards).
 */
export const LIST_WINDOW = {
  windowSize: 5,
  initialNumToRender: 6,
  maxToRenderPerBatch: 6,
} as const;
