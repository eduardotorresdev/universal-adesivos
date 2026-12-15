/**
 * "← Continuar comprando" (categorização v2): a lista guarda a própria URL (caminho e filtros) e a rolagem; o link do
 * carrinho leva de volta a ela, e a lista restaura a rolagem só quando a volta vem desse link.
 */
const LISTA = "@universal:lista";
const ROLAGEM = "@universal:lista:rolagem";
const RESTAURAR = "@universal:lista:restaurar";

export function guardarLista(href: string, y: number): void {
    sessionStorage.setItem(LISTA, href);
    sessionStorage.setItem(ROLAGEM, String(Math.round(y)));
}

/** Na lista: se veio do "Continuar comprando" para esta mesma URL, devolve a rolagem a restaurar (e consome o pedido). */
export function rolagemARestaurar(href: string): number | null {
    const pedido = sessionStorage.getItem(RESTAURAR);
    sessionStorage.removeItem(RESTAURAR);
    if (pedido !== href || sessionStorage.getItem(LISTA) !== href) return null;
    return Number(sessionStorage.getItem(ROLAGEM)) || 0;
}

export function iniciarLista(): void {
    const y = rolagemARestaurar(location.href);
    // Depois do load: o carrossel de categorias e as fotos já têm altura, senão a rolagem cai antes do ponto.
    if (y !== null) {
        if (document.readyState === "complete") window.scrollTo(0, y);
        else window.addEventListener("load", () => window.scrollTo(0, y), { once: true });
    }
    const guardar = () => guardarLista(location.href, window.scrollY);
    guardar();
    window.addEventListener("pagehide", guardar);
    let espera: ReturnType<typeof setTimeout> | undefined;
    window.addEventListener("scroll", () => {
        clearTimeout(espera);
        espera = setTimeout(guardar, 150);
    }, { passive: true });
}

export function iniciarContinuar(link: HTMLAnchorElement): void {
    const lista = sessionStorage.getItem(LISTA);
    if (!lista) return; // sem lista visitada nesta aba: fica a home
    link.href = lista;
    link.addEventListener("click", () => sessionStorage.setItem(RESTAURAR, lista));
}

if (document.querySelector(".produtos__list")) iniciarLista();
const continuar = document.querySelector<HTMLAnchorElement>(".header__continuar");
if (continuar) iniciarContinuar(continuar);
