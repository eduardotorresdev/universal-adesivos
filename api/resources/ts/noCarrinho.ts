/**
 * "Adicionar" sem sair da lista (categorização v2): o card do produto que já está no carrinho vira "✓ No carrinho (n)"
 * e, a cada inclusão, um aviso "✓ Adicionado ao carrinho · Ver carrinho" aparece por alguns segundos.
 */
import store from "./store";

type Item = { id: number; quantidade: number };

/** Quantidade do produto no carrinho, somando as linhas (uma por embalagem). */
export function quantidadeNoCarrinho(itens: Item[], id: number): number {
    return itens.reduce((soma, i) => soma + (i.id === id ? Number(i.quantidade) || 0 : 0), 0);
}

export function marcarCards(itens: Item[], raiz: ParentNode = document): void {
    raiz.querySelectorAll<HTMLElement>(".produtos__item[data-produto-id]").forEach((card) => {
        const n = quantidadeNoCarrinho(itens, Number(card.dataset.produtoId));
        card.classList.toggle("produto--no-carrinho", n > 0);
        const rotulo = card.querySelector(".produto__action-no-carrinho");
        if (rotulo) rotulo.textContent = n > 0 ? `✓ No carrinho (${n})` : "";
    });
}

let some: ReturnType<typeof setTimeout> | undefined;

export function avisarAdicionado(): void {
    let aviso = document.querySelector<HTMLElement>(".aviso-carrinho");
    if (!aviso) {
        aviso = document.createElement("div");
        aviso.className = "aviso-carrinho";
        aviso.setAttribute("role", "status");
        aviso.innerHTML = `<span>✓ Adicionado ao carrinho</span><button type="button" class="aviso-carrinho__ver">Ver carrinho</button>`;
        aviso.querySelector("button")!.addEventListener("click", () => {
            document.querySelector(".carrinho")?.classList.add("carrinho--open");
            aviso!.hidden = true;
        });
        document.body.append(aviso);
    }
    aviso.hidden = false;
    clearTimeout(some);
    some = setTimeout(() => (aviso!.hidden = true), 5000);
}

if (document.querySelector(".produtos__list")) {
    const atualizar = () => marcarCards(store.getState().itens);
    store.subscribe(atualizar);
    atualizar();
}
