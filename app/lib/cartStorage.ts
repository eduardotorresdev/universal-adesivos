/**
 * Buffer do carrinho do **convidado** (sem sessão). Espelha
 * `lib/recentSearchesStorage` (AsyncStorage no nativo, `localStorage` no web).
 *
 * Guarda um **snapshot leve por linha** para o carrinho renderizar offline, sem
 * re-buscar o produto: além das chaves que o servidor precisa
 * (`produto_id`/`quantidade_produto_id`/`quantidade`), guarda `title`/`img`/
 * `label`/`price` da embalagem escolhida e a lista `embalagens` (p/ o drawer de
 * troca funcionar sem rede). No login, o buffer é fundido via
 * `POST /api/carrinhos/sincronizacoes` e zerado (ver `hooks/useAuth`).
 */
import AsyncStorage from '@react-native-async-storage/async-storage';
import { Platform } from 'react-native';

const CART_KEY = 'ua:guest:carrinho';
/** Cupom do convidado — só o código (cupom é cart-level, não por linha). O
    desconto é re-previsto via `POST /carrinhos/validacoes`, não persistido. */
const CUPOM_KEY = 'ua:guest:cupom';

/** Embalagem na forma leve guardada no buffer (compat com `Pkg` da view). */
export type GuestCartEmbalagem = {
  id: number;
  label: string;
  price: number;
  prev?: number;
  quantidade?: number;
  unidade?: 'un' | 'par';
};

/** Linha do buffer do convidado: chaves do servidor + snapshot leve de render. */
export type GuestCartLine = {
  produto_id: number;
  quantidade_produto_id: number;
  quantidade: number;
  title: string;
  img?: string;
  label: string;
  price: number;
  prev?: number;
  embalagens: GuestCartEmbalagem[];
  /** Variações (#180): grupos do produto e o detalhamento escolhido. */
  grupos?: { nome: string; valores: string[] }[];
  /** Variantes versão + cor (ADR 0022) p/ a bolinha de cor offline. */
  variantes?: { versao: string | null; cor: { nome: string; hex: string | null } | null }[];
  variacoes?: { opcoes: string[]; quantidade: number }[] | null;
};

function isLine(x: unknown): x is GuestCartLine {
  if (!x || typeof x !== 'object') return false;
  const l = x as Record<string, unknown>;
  return (
    typeof l.produto_id === 'number' &&
    typeof l.quantidade_produto_id === 'number' &&
    typeof l.quantidade === 'number' &&
    typeof l.title === 'string' &&
    typeof l.label === 'string' &&
    typeof l.price === 'number'
  );
}

export async function readCartBuffer(): Promise<GuestCartLine[]> {
  try {
    const raw =
      Platform.OS === 'web' && typeof window !== 'undefined'
        ? window.localStorage.getItem(CART_KEY)
        : await AsyncStorage.getItem(CART_KEY);
    if (!raw) return [];
    const parsed: unknown = JSON.parse(raw);
    return Array.isArray(parsed) ? parsed.filter(isLine) : [];
  } catch {
    return [];
  }
}

export async function writeCartBuffer(lines: GuestCartLine[]): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.setItem(CART_KEY, JSON.stringify(lines));
    return;
  }
  await AsyncStorage.setItem(CART_KEY, JSON.stringify(lines));
}

export async function clearCartBuffer(): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.removeItem(CART_KEY);
    return;
  }
  await AsyncStorage.removeItem(CART_KEY);
}

/** Lê o código do cupom do convidado (ou `null` se não houver). */
export async function readGuestCupom(): Promise<string | null> {
  try {
    const raw =
      Platform.OS === 'web' && typeof window !== 'undefined'
        ? window.localStorage.getItem(CUPOM_KEY)
        : await AsyncStorage.getItem(CUPOM_KEY);
    return raw && raw.trim() ? raw : null;
  } catch {
    return null;
  }
}

export async function writeGuestCupom(codigo: string): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.setItem(CUPOM_KEY, codigo);
    return;
  }
  await AsyncStorage.setItem(CUPOM_KEY, codigo);
}

export async function clearGuestCupom(): Promise<void> {
  if (Platform.OS === 'web' && typeof window !== 'undefined') {
    window.localStorage.removeItem(CUPOM_KEY);
    return;
  }
  await AsyncStorage.removeItem(CUPOM_KEY);
}
