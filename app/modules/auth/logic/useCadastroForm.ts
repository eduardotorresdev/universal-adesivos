import { useState } from 'react';
import { router } from 'expo-router';

import { useAuth } from '@/providers/AuthProvider';

import { extractApiError } from './apiError';
import { guardarIdentidadeSocial, identidadeSocialPendente } from './identidadeSocial';

const EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const SENHA_MIN = 6; // a mesma regra do POST /api/cadastros

export type CadastroCampos = {
  nome_loja: string;
  cpf_cnpj: string;
  nome: string;
  whatsapp: string;
  estado_id?: number;
  cidade_id?: number;
  email: string;
  senha: string;
};
export type CadastroErros = Partial<Record<keyof CadastroCampos | 'id_token', string>>;

/** Validação local (só o óbvio); CPF/CNPJ com dígito verificador é conferido no servidor. */
export function validarCadastro(c: CadastroCampos, social: boolean): CadastroErros {
  const e: CadastroErros = {};
  if (!c.nome_loja.trim()) e.nome_loja = 'Informe o nome da loja.';
  const doc = c.cpf_cnpj.replace(/\D/g, '');
  if (doc.length !== 11 && doc.length !== 14) e.cpf_cnpj = 'Informe o CPF (11 dígitos) ou o CNPJ (14).';
  if (!c.nome.trim()) e.nome = 'Informe o seu nome.';
  const tel = c.whatsapp.replace(/\D/g, '');
  if (tel.length < 10) e.whatsapp = 'Informe o WhatsApp com DDD.';
  if (!c.cidade_id) e.cidade_id = 'Escolha a cidade.';
  if (!social) {
    if (!EMAIL_RE.test(c.email.trim())) e.email = 'Informe um e-mail válido.';
    if (c.senha.length < SENHA_MIN) e.senha = `A senha deve ter ao menos ${SENHA_MIN} caracteres.`;
  }
  return e;
}

/** 422 do Laravel → 1ª mensagem por campo. */
export function errosDaApi(e: unknown): CadastroErros | null {
  const r = (e as { response?: { status?: number; data?: { errors?: Record<string, string[]> } } })?.response;
  if (r?.status !== 422 || !r.data?.errors) return null;
  return Object.fromEntries(Object.entries(r.data.errors).map(([k, v]) => [k, v[0]]));
}

/** Logic da tela de cadastro da loja: estado, validação, envio e o retorno do login social. */
export function useCadastroForm() {
  const { cadastrar } = useAuth();
  const [social] = useState(identidadeSocialPendente);
  const [campos, setCampos] = useState<CadastroCampos>({
    nome_loja: '',
    cpf_cnpj: '',
    nome: social?.nome ?? '',
    whatsapp: '',
    email: social?.email ?? '',
    senha: '',
  });
  const [erros, setErros] = useState<CadastroErros>({});
  const [erro, setErro] = useState<string | null>(null);
  const [enviando, setEnviando] = useState(false);

  function setCampo<K extends keyof CadastroCampos>(k: K, v: CadastroCampos[K]) {
    setCampos((c) => ({ ...c, [k]: v, ...(k === 'estado_id' && v !== c.estado_id ? { cidade_id: undefined } : {}) }));
    if (erros[k]) setErros((p) => ({ ...p, [k]: undefined }));
  }

  async function enviar() {
    if (enviando) return;
    setErro(null);
    const locais = validarCadastro(campos, !!social);
    setErros(locais);
    if (Object.keys(locais).length) return;

    setEnviando(true);
    try {
      const { estado_id: _estado, senha, ...resto } = campos;
      await cadastrar({
        ...resto,
        cidade_id: campos.cidade_id as number,
        email: resto.email.trim(),
        ...(social
          ? { provedor: social.provedor, id_token: social.id_token, authorization_code: social.authorization_code }
          : { senha }),
      });
      guardarIdentidadeSocial(null);
      router.replace({ pathname: '/cadastro-enviado', params: { nome: campos.nome.trim().split(' ')[0], email: resto.email.trim() } });
    } catch (e) {
      const daApi = errosDaApi(e);
      if (daApi) {
        setErros(daApi);
        // Token do Google/Apple vencido ou já usado: o cadastro pede para entrar de novo (botão na tela).
        if (daApi.id_token) setErro(daApi.id_token);
      } else {
        setErro(extractApiError(e, 'Não foi possível enviar o cadastro. Tente novamente.'));
      }
    } finally {
      setEnviando(false);
    }
  }

  return { campos, setCampo, erros, erro, enviando, enviar, social, tokenVencido: !!erros.id_token };
}
