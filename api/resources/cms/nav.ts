import {
    faAddressBook,
    faBox,
    faBullhorn,
    faSitemap,
    faFileInvoice,
    faGift,
    faHome,
    faImage,
    faLayerGroup,
    faPeopleGroup,
    faTags,
    faTicket,
    faUserGear,
    faWandMagicSparkles,
} from "@fortawesome/free-solid-svg-icons";

export const nav = [
    {
        title: "Página Inicial",
        icon: faHome,
        to: '/'
    },
    {
        title: "Pedidos",
        icon: faFileInvoice,
        permissions: ['view pedidos', 'create pedidos'],
        list: [
            {
                title: "Listagem",
                permission: 'view pedidos',
                to: '/pedidos/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create pedidos',
                to: '/pedidos/cadastro'
            },
        ] 
    },
    {
        title: "Banners",
        icon: faImage,
        permissions: ['view banners', 'create banners'],
        list: [
            {
                title: "Listagem",
                permission: 'view banners',
                to: '/banners/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create banners',
                to: '/banners/cadastro'
            },
        ] 
    },
    {
        title: "Clientes",
        icon: faPeopleGroup,
        permissions: ['view clientes', 'create clientes'],
        list: [
            {
                title: "Listagem",
                permission: 'view clientes',
                to: '/clientes/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create clientes',
                to: '/clientes/cadastro'
            },
        ] 
    },
    {
        title: "Produtos",
        icon: faBox,
        permissions: ['view produtos', 'create produtos'],
        list: [
            {
                title: "Listagem",
                permission: 'view produtos',
                to: '/produtos/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create produtos',
                to: '/produtos/cadastro'
            },
        ] 
    },
    {
        title: "Categorias",
        icon: faTags,
        permissions: ['view categorias', 'create categorias'],
        list: [
            {
                title: "Listagem",
                permission: 'view categorias',
                to: '/categorias/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create categorias',
                to: '/categorias/cadastro'
            },
        ] 
    },
    {
        title: "Catálogo",
        icon: faSitemap,
        permissions: ['view categorias'],
        list: [
            {
                title: "Árvore",
                permission: 'view categorias',
                to: '/catalogo/arvore'
            },
        ]
    },
    {
        title: "Recomendações",
        icon: faWandMagicSparkles,
        permissions: ['view recomendacoes', 'create recomendacoes'],
        list: [
            {
                title: "Listagem",
                permission: 'view recomendacoes',
                to: '/recomendacoes/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create recomendacoes',
                to: '/recomendacoes/cadastro'
            },
        ]
    },
    {
        title: "Cupons",
        icon: faTicket,
        permissions: ['view cupons', 'create cupons'],
        list: [
            {
                title: "Listagem",
                permission: 'view cupons',
                to: '/cupons/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create cupons',
                to: '/cupons/cadastro'
            },
        ]
    },
    {
        title: "Brindes",
        icon: faGift,
        permissions: ['view brindes', 'create brindes'],
        list: [
            {
                title: "Listagem",
                permission: 'view brindes',
                to: '/brindes/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create brindes',
                to: '/brindes/cadastro'
            },
        ]
    },
    {
        title: "Campanhas",
        icon: faBullhorn,
        permissions: ['view campanhas', 'create campanhas'],
        list: [
            {
                title: "Listagem",
                permission: 'view campanhas',
                to: '/campanhas/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create campanhas',
                to: '/campanhas/cadastro'
            },
        ]
    },
    {
        title: "Segmentos",
        icon: faLayerGroup,
        permissions: ['view segmentos', 'create segmentos'],
        list: [
            {
                title: "Listagem",
                permission: 'view segmentos',
                to: '/segmentos/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create segmentos',
                to: '/segmentos/cadastro'
            },
        ]
    },
    {
        title: "Usuários",
        icon: faUserGear,
        permissions: ['view usuarios', 'create usuarios'],
        list: [
            {
                title: "Listagem",
                permission: 'view usuarios',
                to: '/usuarios/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create usuarios',
                to: '/usuarios/cadastro'
            },
        ] 
    },
    {
        title: "Cargos",
        icon: faAddressBook,
        permissions: ['view cargos', 'create cargos'],

        list: [
            {
                title: "Listagem",
                permission: 'view cargos',
                to: '/cargos/listagem'
            },
            {
                title: "Cadastro",
                permission: 'create cargos',
                to: '/cargos/cadastro'
            },
        ]
    },
];
