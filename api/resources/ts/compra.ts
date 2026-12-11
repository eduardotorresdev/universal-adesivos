import { bindValidator } from './validators';
import store from './store';
import carrinhoSlice, { Brinde } from "./slices/carrinhoSlice";
import Swal from 'sweetalert2';
import axios from 'axios';
import { reconciliarCarrinho } from './carrinhoSync';
import { redirectTo } from './navigation';
import vanillaToast from 'vanilla-toast/vanilla-toast';

// Aviso que sobrevive ao redirect p/ /pedido-realizado (sessionStorage, não query
// string: o texto não pode vir de um link de terceiros).
const AVISO_BRINDE_KEY = '@universal:aviso-brinde';

// Só quando não veio brinde nenhum (outro brinde concedido não avisa). Nome = o
// da linha do carrinho (produto), vindo do store, nunca da URL.
export const avisoBrindeEsgotado = (
    exibido: Brinde | null | undefined,
    concedido: { brinde_id: number } | null | undefined,
): string | null => {
    if (!exibido || concedido) return null;
    return `O brinde ${exibido.produto?.title || exibido.nome} não está mais disponível e não entrou no seu pedido. O pedido foi registrado normalmente.`;
};

try {
    const aviso = sessionStorage.getItem(AVISO_BRINDE_KEY);
    if (aviso) {
        sessionStorage.removeItem(AVISO_BRINDE_KEY);
        vanillaToast.show(aviso, { className: 'warning', duration: 8000, fadeDuration: 300 });
    }
} catch { /* storage indisponível: sem aviso */ }

const form = document.querySelector<HTMLFormElement>('.compra__form');
const action = document.querySelector('.compra__action');

if (form) {
    const validator = bindValidator(form);

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const valid = validator.validate();

        if(!valid) return;

        await Swal.fire({
            title: "Você deseja confirmar a sua compra?",
            icon: "info",
            showCancelButton: true,
            confirmButtonText: "Sim, confirmar compra",
            cancelButtonText: "Não",
            cancelButtonColor: "#aaa",
        }).then(async (result) => {
            if (result.isConfirmed) {
                try {
                    action?.classList.add('button--loading');
                    const staleCount = await reconciliarCarrinho();
                    if (staleCount > 0) {
                        await Swal.fire({
                            icon: 'warning',
                            title: 'Produtos atualizados',
                            text: 'Produto desatualizado. Atualizamos o pacote no carrinho. Revise os itens destacados e confirme novamente.',
                            confirmButtonText: 'Entendi'
                        });
                        return;
                    }
                    const usuarioId = document.querySelector<HTMLInputElement>('input[name="usuario_id"]');
                    const nome = document.querySelector<HTMLInputElement>('input[name="nome"]');
                    const telefone = document.querySelector<HTMLInputElement>('input[name="telefone"]');

                    const data = {
                        produtos: store.getState().itens
                    }
                    const brindeExibido = store.getState().brinde;

                    const response = await axios.post("/api/pedidos", usuarioId ? {
                        ...data,
                        usuario_id: usuarioId.value
                    } : {
                        ...data,
                        nome: nome?.value,
                        telefone: telefone?.value
                    }, {
                        withCredentials: true
                    });

                    const { limpar } = carrinhoSlice.actions;

                    store.dispatch(limpar({}));
                    const aviso = avisoBrindeEsgotado(brindeExibido, response?.data?.brinde);
                    if (aviso) {
                        try { sessionStorage.setItem(AVISO_BRINDE_KEY, aviso); } catch { /* sem aviso */ }
                    }
                    redirectTo("/pedido-realizado");
                } catch (e) {
                    if (axios.isAxiosError(e) && e.response?.status === 422 && e.response?.data?.code === 'CART_ITEM_STALE_QUANTIDADE') {
                        await reconciliarCarrinho();
                        await Swal.fire({
                            icon: 'warning',
                            title: 'Produtos atualizados',
                            text: e.response.data.message || 'Produto desatualizado. Atualizamos o pacote no carrinho. Revise os itens destacados e confirme novamente.',
                            confirmButtonText: 'Entendi'
                        });
                        return;
                    }
                    console.log(e);
                } finally {
                    action?.classList.remove('button--loading');
                }
            }
        });
    });

    action?.addEventListener('click', (e) => {
        const submit = new Event('submit', { cancelable: true });
        form.dispatchEvent(submit);
    })
}

const updateResumo = () => {
    const carrinho = store.getState();

    const quantidade = document.querySelector('.compra__quantidade');
    const total = document.querySelector('.compra__total');

    if (quantidade)
        quantidade.textContent = `Quantidade de itens: ${carrinho.itens.length}`

    let valor = 0;
    carrinho.itens.forEach(item => {
        valor += (item.quantidade_produto?.price || 0) * item.quantidade
    });

    if (total)
        total.textContent = valor.toLocaleString('pt-br', { style: 'currency', currency: 'BRL' })
}

updateResumo();
store.subscribe(updateResumo);
reconciliarCarrinho().catch(() => null);
