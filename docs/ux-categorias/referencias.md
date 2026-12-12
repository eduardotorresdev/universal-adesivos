# Referências do módulo Categorias e do "Onde aparece" em árvore

Abertas e conferidas em 12/12/2026 (documentação pública, não os painéis em si).

| Referência | Padrão observado | O que adotamos |
| --- | --- | --- |
| [Shopify: Product category](https://help.shopify.com/en/manual/products/details/product-category) | Escolha da categoria por busca ou clicando nível a nível (drill-down). | No produto, o tipo é escolhido nível a nível: o 1º nível abre os filhos embaixo, e dá para parar em qualquer nível. |
| [WooCommerce: Managing product taxonomies](https://woocommerce.com/document/managing-product-taxonomies/) | Hierarquia pai › filho, e "Add New Product Category" direto na tela do produto. | "+ Novo" em cada nível do produto, criando ali mesmo, sem sair do cadastro. |
| [Adobe Commerce: Categories](https://experienceleague.adobe.com/en/docs/commerce-admin/catalog/categories/categories) | Árvore com expandir/recolher, "Add Subcategory" a partir do item atual, Delete, e "Products in category". | Árvore com "+" por item (cria o filho dele), painel com edição, produtos do item e apagar. |
| [Nuvemshop: Categorias e subcategorias](https://atendimento.nuvemshop.com.br/pt_BR/organizar-produtos/como-criar-categorias-e-subcategorias) | Botão "+" ao lado da categoria cria a subcategoria na mesma tela. | Mesmo "+" ao lado do item, na própria árvore. |
| [W3C ARIA APG: Tree view](https://www.w3.org/WAI/ARIA/apg/patterns/treeview/) | Pais com `aria-expanded`, seleção indicada, type-ahead recomendado com muitas raízes. | Botões de abrir com `aria-expanded`, item atual com `aria-current`, busca no topo da árvore (no lugar do type-ahead). |
| [NN/g: Progressive disclosure](https://www.nngroup.com/articles/progressive-disclosure/) | Mostrar o principal e revelar o resto sob demanda; mais de 2 níveis de revelação confundem. | Filhos só aparecem ao escolher o pai; "Detalhes" e "outro tipo" ficam fechados até terem algo marcado; árvore com no máximo 2 níveis. |
| [Carbon: Tree view](https://carbondesignsystem.com/components/tree-view/usage/) | Para hierarquias de vários níveis; clicar no nó seleciona, a seta abre/fecha; um nível só pede accordion. | Clique no nome abre o painel, a seta abre/fecha; os grupos de um nível (cilindrada, ano...) ficam recolhidos como accordion. |

Descartada: NN/g "cascading dropdowns" (404).
