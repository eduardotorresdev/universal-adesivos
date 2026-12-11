import { configureStore, createListenerMiddleware, isAnyOf } from "@reduxjs/toolkit";
import carrinhoSlice from "./slices/carrinhoSlice";

const listenerMiddleware = createListenerMiddleware()

const { addItem, removeItem, changeQuantidade, changeVariacao, setItens, limpar } = carrinhoSlice.actions

listenerMiddleware.startListening({
    matcher: isAnyOf(
        addItem,
        removeItem,
        changeQuantidade,
        changeVariacao,
        setItens,
        limpar
    ),
    effect: async (action, listenerApi) => {
        const carrinho = listenerApi.getState();
        
        localStorage.setItem('@universal:carrinho', JSON.stringify({ itens: carrinho.itens }));
    }
})

// Re-prevê brinde/stale após mudanças do usuário na cesta (não em `setItens`,
// que o próprio reconcile despacha — evitaria loop).
listenerMiddleware.startListening({
    matcher: isAnyOf(addItem, removeItem, changeQuantidade, changeVariacao),
    effect: async (action, listenerApi) => {
        listenerApi.cancelActiveListeners();
        await listenerApi.delay(400);
        const { reconciliarCarrinho } = await import("./carrinhoSync");
        reconciliarCarrinho().catch(() => null);
    }
})

const store = configureStore({
    reducer: carrinhoSlice.reducer,
    middleware: (getDefaultMiddleware) =>
        getDefaultMiddleware().prepend(listenerMiddleware.middleware),
});

export default store
