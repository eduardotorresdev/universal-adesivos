export type Estado = {
  id: number;
  nome: string;
  uf: string;
};

export type Cidade = {
  id: number;
  nome: string;
  estado_id: number;
  estado?: Estado;
};

export type CepEndereco = {
  cep: string;
  logradouro: string;
  complemento?: string;
  bairro: string;
  localidade: string;
  uf: string;
  estado_id: number | null;
  cidade_id: number | null;
};
