import { api } from '@/services/api';
import { ApiCollectionResponse } from '@/types/api';
import { CanalAtendimento } from '../types';

export async function getCanaisAtendimento() {
  const response = await api.get<ApiCollectionResponse<CanalAtendimento>>('/api/atendimentos/canais');
  return response.data.data;
}
