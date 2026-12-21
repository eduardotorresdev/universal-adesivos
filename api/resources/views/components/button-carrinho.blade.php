<div class="button-carrinho {{ $className }}" id="carrinho__button">
    <x-button className="button-carrinho__action" style="secondary" onClick="open">
        <span class="button-carrinho__label">Carrinho</span> <i class="fa-solid fa-cart-shopping"></i>
        <span class="button-carrinho__count" v-html="carrinho.itens.length">
            0
        </span>
    </x-button>
    @auth @vepreco
    <span class="button-carrinho__price" v-html="total">
        Total: R$ 0,00
    </span>
    @endvepreco @endauth
</div>
