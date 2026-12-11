# Referências do redesenho de Produtos no CMS

Pesquisa feita antes de redesenhar a lista e o cadastro de produto (`api/resources/cms/pages/Produtos/`).
Todas as páginas abaixo foram abertas e conferidas em 09/12/2026. É documentação pública, não as telas
reais dos painéis, que podem ter mudado.

## Cadastro: cores e versões

| Referência | Padrão observado | O que adotamos |
| --- | --- | --- |
| [Shopify: Adding variants](https://help.shopify.com/en/manual/products/variants/add-variants) | O lojista informa a opção e os valores; cada combinação vira uma variante, e um valor novo cria de uma vez as variantes que faltam. Dá para adicionar uma variante só. | "Montar as combinações": versões separadas por vírgula × cores marcadas geram as linhas. "Adicionar uma linha" para o caso avulso. |
| [Nuvemshop: Como cadastrar variações](https://atendimento.nuvemshop.com.br/pt_BR/organizar-produtos/como-cadastrar-variacoes-em-meus-produtos) | "Cor" e "Tamanho" já vêm com valores prontos para marcar; a plataforma gera uma linha por combinação. | Lista de cores comuns para marcar com um toque (nome e tom de uma vez), em vez de digitar a cor e escolher o tom em cada linha. |
| [WooCommerce: Variable product](https://woocommerce.com/document/variable-product/) | Dois caminhos: "Generate variations" (todas as combinações) ou "Add manually". | Os dois caminhos ficam lado a lado na mesma seção; o gerador não repete o que já existe. |
| [Square: Item options](https://squareup.com/help/us/en/article/6689-item-options) | Opção do tipo "Text and color" dá uma amostra de cor a cada valor; há uma revisão das variações antes de gravar. | Amostra de cor em cada botão, em cada linha e na prévia. As linhas montadas ficam na tela para revisar e ajustar antes de salvar. |

## Lista e layout da página

| Referência | Padrão observado | O que adotamos |
| --- | --- | --- |
| [Shopify: Searching and filtering products](https://help.shopify.com/en/manual/products/searching-filtering) | Busca junto de filtros combináveis (status, coleção etc.). | Busca por nome ou código mais dois filtros que se somam: categoria e ativos/inativos. Voltar da edição devolve a mesma busca. |
| [Shopify: template Resource index](https://shopify.dev/docs/api/app-home/latest/patterns/templates/resource-index) | Linha com miniatura clicável e nome como link, status em etiqueta, ação "Create" no topo, estado vazio com botão de criar. | Miniatura maior (80×72) e nome clicáveis, etiquetas Ativo/Inativo e Exclusivo, botão "+ Novo produto" no topo e no estado vazio. |
| [Shopify: template Details](https://shopify.dev/docs/api/app-home/latest/patterns/templates/details) | Duas colunas: a principal com o que define o recurso, a lateral com status e resumo; barra de salvar/descartar quando há alteração. | Seções numeradas na coluna principal, prévia "Como o cliente vê" na lateral, barra fixa com Cancelar e Salvar e aviso ao sair sem salvar. |

## Formulário e erros

| Referência | Padrão observado | O que adotamos |
| --- | --- | --- |
| [NN/g: 10 Design Guidelines for Reporting Errors in Forms](https://www.nngroup.com/articles/errors-forms-design-guidelines/) | Erro ao lado do campo, com texto que diz como corrigir; resumo nunca é a única indicação. | Mensagens no próprio campo ("Diga o preço (ex.: 12,90)."), inclusive os erros que a API devolve; a barra só avisa que há campos em vermelho. |
| [Baymard: Inline form validation](https://baymard.com/blog/inline-form-validation) | Validar ao sair do campo, não a cada tecla; o erro some assim que o valor fica válido. | Validação ao sair do campo (`mode: "onTouched"`), com revalidação enquanto corrige. |

## Descartadas

- Polaris clássico (`polaris.shopify.com`): as páginas de layout redirecionam para `shopify.dev`; usamos os templates equivalentes de lá.
- Mercado Livre (ajuda de variações): a página devolveu erro 403.
- Stripe (produtos e preços): abriu, mas não traz variantes nem detalhe de lista.
- Nenhuma página aberta confirma busca por código/SKU na lista; essa escolha vem do pedido do dono da loja, não de referência.
