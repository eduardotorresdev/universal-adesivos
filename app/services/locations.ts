import { api } from '@/services/api';
import { Cidade, CepEndereco, Estado } from '@/types/location';

export async function getEstados() {
  const response = await api.get<Estado[]>('/api/estados');
  return response.data;
}

export async function getCidades(estadoId: number) {
  const response = await api.get<Cidade[]>(`/api/estados/${estadoId}/cidades`);
  return response.data;
}

export async function getCepEndereco(cep: string) {
  const response = await api.get<CepEndereco>(`/api/ceps/${cep}/endereco`);
  return response.data;
}
