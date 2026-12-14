import { createApp } from "vue";
import carrinhoSlice from "./slices/carrinhoSlice";
import store from "./store";
import { debounce } from 'lodash'
import { reconciliarCarrinho } from "./carrinhoSync";
import { varianteDaOpcao } from "./variantes";
import { precoUnitario, textosDaUnidade } from "./precoUnitario";

const app = createApp({
    data() {
        return {
            carrinho: {
                itens: []
            },
        };
    },
    computed: {
        total() {
            let total = 0
            for (let item of this.carrinho.itens) {
                const price = item.quantidade_produto?.price || 0;
                total += price * item.quantidade
            }

            return `Total: ${total.toLocaleString('pt-br', { style: 'currency', currency: 'BRL' })}`;
        },
    },
    beforeMount() {
        store.subscribe(() => {
            this.carrinho = store.getState();
        });

        this.carrinho = store.getState();
    },
    methods: {
        close() {
            const carrinho = document.querySelector('.carrinho');
            carrinho?.classList.remove('carrinho--open');
        },
        corDaVariacao(item: any, variacao: { opcoes: string[] }): string | null {
            return varianteDaOpcao(item.variantes, variacao.opcoes)?.cor?.hex ?? null;
        },
        formatPrice(price: number) {
            return price.toLocaleString('pt-br', { style: 'currency', currency: 'BRL' })
        },
        // #156: "R$ 14,00/un" da embalagem com mais de 1 unidade; null = não mostra.
        unitarioDe(quantidadeProduto: { price: number | string; quantidade?: number | string | null; unidade?: string | null } | null | undefined) {
            const unidade = quantidadeProduto ? precoUnitario([quantidadeProduto], 0) : null;
            return unidade ? `${this.formatPrice(unidade.unitario)}${textosDaUnidade(unidade.unidade).barra}` : null;
        },
        changeQuantidade(index: number, quantidade: number) {
            const { changeQuantidade } = carrinhoSlice.actions;

            store.dispatch(changeQuantidade({ index, quantidade }));
        },
        changeVariacao(index: number, variacaoIndex: number, quantidade: number) {
            const { changeVariacao } = carrinhoSlice.actions;

            store.dispatch(changeVariacao({ index, variacaoIndex, quantidade }));
        },
        removeItem(index: number) {
            const { removeItem } = carrinhoSlice.actions;

            store.dispatch(removeItem({ index }));
        },
        inputQuantidade: debounce(function (e: Event, i: number) {
            const element = e.target as HTMLInputElement;

            this.changeQuantidade(i, parseInt(element.value));
        }, 300)
    }
});

const carrinho = document.querySelector('#carrinho');

if (carrinho)
    app.mount(carrinho)

reconciliarCarrinho().catch(() => null);
