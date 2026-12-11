export const queryKeys = {
  banners: ['banners'] as const,
  categorias: ['categorias'] as const,
  filtros: ['filtros'] as const,
  filtrosPreview: (params?: Record<string, unknown>) => ['filtros', 'previews', params ?? {}] as const,
  produtos: (params?: Record<string, unknown>) => ['produtos', params ?? {}] as const,
  produto: (id: number) => ['produtos', id] as const,
  estados: ['estados'] as const,
  cidades: (estadoId: number) => ['estados', estadoId, 'cidades'] as const,
  cep: (cep: string) => ['ceps', cep] as const,
  clienteMe: ['clientes', 'me'] as const,
};
