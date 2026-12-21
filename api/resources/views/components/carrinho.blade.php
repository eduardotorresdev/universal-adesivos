<aside class="carrinho {{ $className }}" id="carrinho">
    <div class="carrinho__header">
        <button type="button" @click.prevent="close" class="carrinho__close">
            <i class="fa-solid fa-times"></i>
        </button>
        <h2 class="carrinho__title">
            Carrinho <i class="fa-solid fa-cart-shopping"></i>
        </h2>
    </div>
    <div class="carrinho__body">
        <ul class="carrinho__list">
            <li class="carrinho__item produto" :class="{ 'produto--desatualizado': item.desatualizado }" v-for="(item, i) in carrinho.itens" :key="item.id + '-' + (item.quantidade_produto?.id ?? 'x')">
                <span class="produto__promo" v-show="item.quantidade_produto?.prev_price != null">promoção</span>
                <div class="produto__media">
                    <div style="display: contents;" v-if="item.foto">
                    <img v-bind:src="item.foto?.thumb_url" alt="" class="produto__img">
                    </div>
                </div>
                <h4 class="produto__title">
                    @{{ item.title }}
                </h4>
                <div class="produto__quantidade produto__quantidade--total" v-if="item.variacoes?.length">
                    <span class="produto__numero">@{{ item.quantidade }}</span>
                </div>
                <div class="produto__quantidade" v-else>
                    <button type="button" class="produto__remover" @click.prevent="() => changeQuantidade(i, item.quantidade - 1)">
                        <i class="fa-solid fa-minus"></i>
                    </button>
                    <input type="text" v-bind:value="item.quantidade" class="produto__numero" v-on:input="(e) => inputQuantidade(e, i)">
                    <button type="button" class="produto__adicionar" @click.prevent="() => changeQuantidade(i, item.quantidade + 1)">
                        <i class="fa-solid fa-plus"></i>
                    </button>
                </div>
                @auth @vepreco
                <span class="produto__preco">
                    @{{ formatPrice((item.quantidade_produto?.price || 0) * item.quantidade) }}
                </span>
                <span class="produto__unitario" v-if="unitarioDe(item.quantidade_produto)">@{{ unitarioDe(item.quantidade_produto) }}</span>
                @endvepreco @endauth
                <span class="produto__pacote">
                    <strong>Pacote:</strong> @{{ item.quantidade_produto?.label || 'Pacote indisponível' }}
                    <span class="produto__variacoes" v-if="item.variacoes?.length">
                        <span class="produto__variacao" v-for="(variacao, vi) in item.variacoes" :key="variacao.opcoes.join('/')">
                            <span class="produto__variacao-nome"><span class="produto__variacao-cor" v-if="corDaVariacao(item, variacao)" :style="{ background: corDaVariacao(item, variacao) }"></span>@{{ variacao.opcoes.join(' / ') }}</span>
                            <button type="button" class="produto__variacao-btn" :aria-label="'Diminuir ' + variacao.opcoes.join(' / ')" @click.prevent="() => changeVariacao(i, vi, variacao.quantidade - 1)">
                                <i class="fa-solid fa-minus"></i>
                            </button>
                            <strong class="produto__variacao-qtd">@{{ variacao.quantidade }}</strong>
                            <button type="button" class="produto__variacao-btn" :aria-label="'Aumentar ' + variacao.opcoes.join(' / ')" @click.prevent="() => changeVariacao(i, vi, variacao.quantidade + 1)">
                                <i class="fa-solid fa-plus"></i>
                            </button>
                        </span>
                    </span>
                </span>
                <small class="produto__desatualizado" v-if="item.desatualizado">
                    @{{ item.desatualizado_motivo || 'Produto desatualizado. Revise este item.' }}
                </small>
            </li>
            <li class="carrinho__item produto produto--promo produto--brinde" v-if="carrinho.itens.length && carrinho.brinde">
                <span class="produto__promo">brinde</span>
                <div class="produto__media">
                    <img v-if="carrinho.brinde.produto?.fotos?.[0]" v-bind:src="carrinho.brinde.produto.fotos[0].thumb_url" alt="" class="produto__img">
                </div>
                <h4 class="produto__title">
                    Brinde: @{{ carrinho.brinde.produto?.title || carrinho.brinde.nome }} × @{{ carrinho.brinde.quantidade }}
                </h4>
                <span class="produto__preco">Grátis</span>
            </li>
        </ul>
        <p class="carrinho__brinde-hint" v-if="carrinho.itens.length && carrinho.proximo_brinde">
            Faltam @{{ formatPrice(carrinho.proximo_brinde.falta) }} para ganhar @{{ carrinho.proximo_brinde.produto?.title || carrinho.proximo_brinde.nome }}
        </p>
        <p class="carrinho__brinde-hint" v-if="carrinho.itens.length && carrinho.brinde_ja_ganho_no_mes">
            Você já ganhou este brinde este mês: @{{ carrinho.brinde_ja_ganho_no_mes.produto?.title || carrinho.brinde_ja_ganho_no_mes.nome }}.
        </p>
    </div>
    <div class="carrinho__footer">
        <span class="carrinho__quantidade">
            Quantidade de itens: @{{ carrinho.itens.length }}
        </span>
        @auth @vepreco
        <span class="carrinho__total" v-html="total"></span>
        @endvepreco @endauth
        <x-button :link="url('minha-compra')" className="carrinho__action">
            Finalizar compra <i class="fa-solid fa-cash-register"></i>
        </x-button>
    </div>
</aside>
