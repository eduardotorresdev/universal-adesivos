import { TipoCupom } from "./cupomForm";

export type CupomRow = {
    id: number;
    codigo: string;
    tipo: TipoCupom;
    valor: number;
    ativo: boolean;
    validade: string | null;
    valor_minimo: number | null;
    usos_por_cliente: number | null;
    usos_totais: number | null;
};

export const sufixoValor = (tipo: TipoCupom): string =>
    tipo === "percent" ? "%" : "R$";

export const descreverLimite = (n: number | null | undefined): string =>
    n == null ? "Ilimitado" : `${n}`;

// Célula "Limites" da listagem — compacta: "2×/cliente · 100 total",
// "Sem limites" quando nada foi configurado.
export const descreverLimites = (
    porCliente: number | null | undefined,
    totais: number | null | undefined
): string => {
    if (porCliente == null && totais == null) return "Sem limites";

    const partes: string[] = [];
    if (porCliente != null) partes.push(`${porCliente}×/cliente`);
    if (totais != null) partes.push(`${totais} total`);

    return partes.join(" · ");
};

const paraNumero = (v: number | string | null | undefined) => {
    if (v == null || v === "") return null;
    const n = Number(v);
    return Number.isNaN(n) ? null : n;
};

// `validade` vem da API como datetime ISO completo (cast `date` do Eloquent
// serializa com hora/timezone, ex. "2026-12-31T00:00:00.000000Z"), mas
// o payload da API só aceita "yyyy-MM-dd" — sem isso a validade é apagada
// ao salvar.
export const paraDataInput = (iso: string | null | undefined): string | undefined =>
    iso ? iso.slice(0, 10) : undefined;

// "2026-12-31[T...]" -> "31/12/2026" (exibição do input de validade).
export const isoParaDataBR = (iso: string | null | undefined): string =>
    iso ? iso.slice(0, 10).split("-").reverse().join("/") : "";

// "31/12/2026" -> "2026-12-31"; null quando o formato ou a data são inválidos
// (ex. 31/02). É a ponte entre o input mascarado pt-BR e o payload da API.
export const dataBRParaISO = (br: string | null | undefined): string | null => {
    if (!br) return null;

    const m = br.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
    if (!m) return null;

    const [, dia, mes, ano] = m;
    const data = new Date(`${ano}-${mes}-${dia}T00:00:00`);

    const valida =
        data.getFullYear() === Number(ano) &&
        data.getMonth() === Number(mes) - 1 &&
        data.getDate() === Number(dia);

    return valida ? `${ano}-${mes}-${dia}` : null;
};

// Máscara dd/mm/aaaa: mantém só dígitos e injeta as barras conforme digita.
export const mascaraDataBR = (valor: string): string => {
    const digitos = valor.replace(/\D/g, "").slice(0, 8);

    if (digitos.length <= 2) return digitos;
    if (digitos.length <= 4)
        return `${digitos.slice(0, 2)}/${digitos.slice(2)}`;

    return `${digitos.slice(0, 2)}/${digitos.slice(2, 4)}/${digitos.slice(4)}`;
};

// PUT reenvia o objeto completo: CupomRequest exige todos os campos a cada update.
// `valor`/`valor_minimo` chegam da tabela como string do cast decimal do model
// (ex.: "10.00") — a regra `integer` do CupomRequest para cupom percent rejeita
// essa string por causa do ".00", por isso a conversão para number aqui.
const montarPayloadBase = (row: CupomRow) => ({
    codigo: row.codigo,
    tipo: row.tipo,
    valor: paraNumero(row.valor),
    ativo: row.ativo,
    validade: paraDataInput(row.validade) ?? null,
    valor_minimo: paraNumero(row.valor_minimo),
    usos_por_cliente: row.usos_por_cliente,
    usos_totais: row.usos_totais,
});

export const montarPayloadToggleAtivo = (row: CupomRow) => ({
    ...montarPayloadBase(row),
    ativo: !row.ativo,
});

export const formatarDescontoBRL = (
    valor: number | string | null | undefined
): string =>
    Number(valor ?? 0).toLocaleString("pt-BR", {
        style: "currency",
        currency: "BRL",
    });

// "10.00" -> "10%", 12.5 -> "12,5%" — sem decimais desnecessários, pt-BR.
export const formatarPercentual = (
    valor: number | string | null | undefined
): string =>
    `${Number(valor ?? 0).toLocaleString("pt-BR", {
        maximumFractionDigits: 2,
    })}%`;

export const formatarValorCupom = (
    tipo: TipoCupom,
    valor: number | string | null | undefined
): string =>
    tipo === "percent" ? formatarPercentual(valor) : formatarDescontoBRL(valor);

// Frase da prévia viva do cadastro: "10% de desconto · sem validade · uso
// ilimitado". Recebe os valores crus do form (strings do react-hook-form).
export const descreverCupomPreview = (dados: {
    tipo: TipoCupom;
    valor?: number | string | null;
    validade?: string | null;
    valor_minimo?: number | string | null;
    usos_por_cliente?: number | string | null;
    usos_totais?: number | string | null;
}): string => {
    const partes: string[] = [];

    const valor = paraNumero(dados.valor);
    partes.push(
        valor && valor > 0
            ? `${formatarValorCupom(dados.tipo, valor)} de desconto`
            : "defina o desconto"
    );

    partes.push(
        dados.validade && dataBRParaISO(dados.validade)
            ? `válido até ${dados.validade}`
            : "sem validade"
    );

    const minimo = paraNumero(dados.valor_minimo);
    if (minimo) partes.push(`pedido mínimo de ${formatarDescontoBRL(minimo)}`);

    const porCliente = paraNumero(dados.usos_por_cliente);
    const totais = paraNumero(dados.usos_totais);

    if (porCliente == null && totais == null) {
        partes.push("uso ilimitado");
    } else {
        if (porCliente != null) partes.push(`${porCliente}× por cliente`);
        if (totais != null) partes.push(`${totais} usos no total`);
    }

    return partes.join(" · ");
};

// Problemas que invalidam a prévia viva do cadastro — espelho leve das regras
// do cupomSchema para código/valor, avaliado a cada tecla (a validação do
// react-hook-form só roda no submit, tarde demais para a prévia). Devolve a
// lista de mensagens; vazia = prévia representa um cupom válido.
export const problemasPreview = (dados: {
    codigo?: string | null;
    tipo: TipoCupom;
    valor?: number | string | null;
}): string[] => {
    const problemas: string[] = [];

    const codigo = (dados.codigo ?? "").toUpperCase().replace(/\s+/g, "");
    if (codigo && !/^[A-Z0-9]+$/.test(codigo)) {
        problemas.push("O código deve conter apenas letras e números.");
    }
    if (codigo.length > 32) {
        problemas.push("O código deve ter no máximo 32 caracteres.");
    }

    const valor = paraNumero(dados.valor);
    if (valor != null) {
        if (dados.tipo === "percent") {
            if (!Number.isInteger(valor)) {
                problemas.push(
                    "Cupons percentuais aceitam apenas valor inteiro."
                );
            } else if (valor < 1 || valor > 100) {
                problemas.push(
                    "Cupons percentuais aceitam de 1% a 100%."
                );
            }
        } else if (valor <= 0) {
            problemas.push("O valor do cupom deve ser maior que zero.");
        }
    }

    return problemas;
};

// Validade dd/mm/aaaa anterior a hoje? Data passada é aceita pelo backend
// (cupom nasce expirado de propósito), mas a prévia deve avisar. `hoje` é
// injetável para manter a função pura/testável; comparação em data local
// (nada de toISOString, que derrapa um dia em UTC-3).
export const validadeNoPassado = (
    validadeBR: string | null | undefined,
    hoje: Date = new Date()
): boolean => {
    const iso = dataBRParaISO(validadeBR);
    if (!iso) return false;

    const hojeISO = [
        hoje.getFullYear(),
        String(hoje.getMonth() + 1).padStart(2, "0"),
        String(hoje.getDate()).padStart(2, "0"),
    ].join("-");

    return iso < hojeISO;
};

// Valor numérico vindo da API (cast decimal serializa "10.00") formatado para
// popular o form sem decimais desnecessários: "10.00" -> 10, "12.50" -> 12.5.
export const valorParaForm = (
    v: number | string | null | undefined
): number | undefined => paraNumero(v) ?? undefined;

// Preenche os dias sem resgate com 0 para o eixo X do gráfico ser temporal de
// verdade (dias equidistantes, buracos visíveis). `de`/`ate` vêm do período
// selecionado; no preset "tudo" (nulos) usa o min/max da própria série.
// Guarda-corpo: séries acima de ~13 meses voltam intactas (milhares de barras
// não ajudam ninguém).
const DIA_MS = 24 * 60 * 60 * 1000;
const MAX_DIAS_SERIE = 400;

export const preencherSerieDias = <T extends { dia: string }>(
    serie: T[],
    de: string | null,
    ate: string | null,
    zero: (dia: string) => T
): T[] => {
    const dias = serie.map((p) => p.dia).sort();
    const inicio = de ?? dias[0];
    const fim = ate ?? dias[dias.length - 1];

    if (!inicio || !fim || inicio > fim) return serie;

    const inicioMs = Date.parse(`${inicio}T00:00:00Z`);
    const fimMs = Date.parse(`${fim}T00:00:00Z`);
    const total = Math.round((fimMs - inicioMs) / DIA_MS) + 1;

    if (Number.isNaN(total) || total < 1 || total > MAX_DIAS_SERIE)
        return serie;

    const porDia = new Map(serie.map((p) => [p.dia, p]));

    return Array.from({ length: total }, (_, i) => {
        const dia = new Date(inicioMs + i * DIA_MS)
            .toISOString()
            .slice(0, 10);
        return porDia.get(dia) ?? zero(dia);
    });
};

// Aceita tanto "yyyy-MM-dd" (ex. Pedido.data em métricas) quanto o datetime
// ISO completo que `validade` traz (ver paraDataInput acima) — sempre corta
// pro dia antes de formatar.
export const formatarData = (iso: string | null | undefined): string =>
    iso ? new Date(`${iso.slice(0, 10)}T00:00:00`).toLocaleDateString("pt-BR") : "—";
