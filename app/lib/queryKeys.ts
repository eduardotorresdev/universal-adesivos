export const queryKeys = {
  produto: (id: number) => ['produtos', id] as const,
  estados: ['estados'] as const,
  cidades: (estadoId: number) => ['estados', estadoId, 'cidades'] as const,
  cep: (cep: string) => ['ceps', cep] as const,
  clienteMe: ['clientes', 'me'] as const,
};
