import { BrowserRouter, Route, Routes as RouteList } from "react-router-dom";
import {
    AtualizarSenha,
    BannersCadastro,
    BrindesInterna,
    CampanhasInterna,
    CargosCadastro,
    CategoriasCadastro,
    ClientesCadastro,
    CuponsInterna,
    EsqueciSenha,
    Home,
    Login,
    ProdutosCadastro,
    RecomendacoesInterna,
    SegmentosInterna,
    UsuariosCadastro,
} from "@cms/pages";
import {
    LayoutProvider,
    LayoutState,
    LoginProvider,
    LoginState,
} from "@cms/contexts";
import { useState } from "react";
import ProtectedRoute from "./ProtectedRoute";
import { ToastContainer } from "react-toastify";
import "react-toastify/dist/ReactToastify.css";
import { AxiosInterceptor } from "@cms/api";
import PermissionRoute from "./PermissionRoute";
import { CatalogoArvore } from "@cms/pages/Catalogo/CatalogoArvore";
import { CategoriasListagem } from "@cms/pages/Categorias/CategoriasListagem";
import { BannersListagem } from "@cms/pages/Banners/BannersListagem";
import { ProdutosListagem } from "@cms/pages/Produtos/ProdutosListagem";
import { CargosListagem } from "@cms/pages/Cargos/CargosListagem";
import { UsuariosListagem } from "@cms/pages/Usuarios/UsuariosListagem";
import { ClientesListagem } from "@cms/pages/Clientes/ClientesListagem";
import { Layout } from "@cms/components";
import { CriarSenha } from "@cms/pages/Login/CriarSenha";
import { PedidosListagem } from "@cms/pages/Pedidos/PedidosListagem";
import { PedidosEdicao } from "@cms/pages/Pedidos/PedidosEdicao";
import { PedidosCadastro } from "@cms/pages/Pedidos/PedidosCadastro";
import { RecomendacoesListagem } from "@cms/pages/Recomendacoes/RecomendacoesListagem";
import { CuponsListagem } from "@cms/pages/Cupons/CuponsListagem";
import { BrindesListagem } from "@cms/pages/Brindes/BrindesListagem";
import { CampanhasListagem } from "@cms/pages/Campanhas/CampanhasListagem";
import { SegmentosListagem } from "@cms/pages/Segmentos/SegmentosListagem";

const userJson = localStorage.getItem("@universal:user");
const userLogged: LoginState = userJson
    ? JSON.parse(userJson)
    : {
          isLogged: false,
          user: null,
          permissions: [],
      };

const Routes = () => {
    const [user, setUser] = useState<LoginState>(userLogged);
    const [layout, setLayout] = useState<LayoutState>({
        sidebarShow: false,
    });

    return (
        <LoginProvider value={{ ...user, setUser }}>
            <LayoutProvider value={{ ...layout, setLayout }}>
                <BrowserRouter basename="/admin">
                    <AxiosInterceptor>
                        <RouteList>
                            <Route
                                element={
                                    <Layout>
                                        <ProtectedRoute />
                                    </Layout>
                                }
                            >
                                <Route path="/" element={<Home />} />
                                <Route
                                    path="/pedidos/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list pedidos"]}
                                            Component={<PedidosListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/pedidos/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit pedidos"]}
                                            Component={<PedidosEdicao />}
                                        />
                                    }
                                />
                                <Route
                                    path="/pedidos/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create pedidos"]}
                                            Component={<PedidosCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/clientes/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create clientes"]}
                                            Component={<ClientesCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/clientes/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit clientes"]}
                                            Component={<ClientesCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/clientes/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list clientes"]}
                                            Component={<ClientesListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/usuarios/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create usuarios"]}
                                            Component={<UsuariosCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/usuarios/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit usuarios"]}
                                            Component={<UsuariosCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/usuarios/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list usuarios"]}
                                            Component={<UsuariosListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/categorias/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create categorias"]}
                                            Component={<CategoriasCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/categorias/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit categorias"]}
                                            Component={<CategoriasCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/categorias/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list categorias"]}
                                            Component={<CategoriasListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/catalogo/arvore"
                                    element={
                                        <PermissionRoute
                                            permissions={["list categorias"]}
                                            Component={<CatalogoArvore />}
                                        />
                                    }
                                />
                                <Route
                                    path="/banners/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit banners"]}
                                            Component={<BannersCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/banners/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create banners"]}
                                            Component={<BannersCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/banners/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list banners"]}
                                            Component={<BannersListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/produtos/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit produtos"]}
                                            Component={<ProdutosCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/produtos/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create produtos"]}
                                            Component={<ProdutosCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/produtos/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list produtos"]}
                                            Component={<ProdutosListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/cargos/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create cargos"]}
                                            Component={<CargosCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/cargos/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit cargos"]}
                                            Component={<CargosCadastro />}
                                        />
                                    }
                                />
                                <Route
                                    path="/cargos/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list cargos"]}
                                            Component={<CargosListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/recomendacoes/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create recomendacoes"]}
                                            Component={
                                                <RecomendacoesInterna defaultTab="dados" />
                                            }
                                        />
                                    }
                                />
                                <Route
                                    path="/recomendacoes/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit recomendacoes"]}
                                            Component={
                                                <RecomendacoesInterna defaultTab="dados" />
                                            }
                                        />
                                    }
                                />
                                <Route
                                    path="/recomendacoes/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list recomendacoes"]}
                                            Component={<RecomendacoesListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/recomendacoes/:id/metricas"
                                    element={
                                        <PermissionRoute
                                            permissions={["view recomendacoes"]}
                                            Component={
                                                <RecomendacoesInterna defaultTab="metricas" />
                                            }
                                        />
                                    }
                                />
                                <Route
                                    path="/cupons/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create cupons"]}
                                            Component={<CuponsInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/cupons/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit cupons"]}
                                            Component={<CuponsInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/cupons/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list cupons"]}
                                            Component={<CuponsListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/brindes/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create brindes"]}
                                            Component={<BrindesInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/brindes/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit brindes"]}
                                            Component={<BrindesInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/brindes/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list brindes"]}
                                            Component={<BrindesListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/campanhas/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create campanhas"]}
                                            Component={<CampanhasInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/segmentos/cadastro"
                                    element={
                                        <PermissionRoute
                                            permissions={["create segmentos"]}
                                            Component={<SegmentosInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/campanhas/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit campanhas"]}
                                            Component={<CampanhasInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/segmentos/cadastro/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["edit segmentos"]}
                                            Component={<SegmentosInterna />}
                                        />
                                    }
                                />
                                <Route
                                    path="/campanhas/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list campanhas"]}
                                            Component={<CampanhasListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/segmentos/listagem"
                                    element={
                                        <PermissionRoute
                                            permissions={["list segmentos"]}
                                            Component={<SegmentosListagem />}
                                        />
                                    }
                                />
                                <Route
                                    path="/recomendacoes/:id"
                                    element={
                                        <PermissionRoute
                                            permissions={["view recomendacoes"]}
                                            Component={
                                                <RecomendacoesInterna defaultTab="metricas" />
                                            }
                                        />
                                    }
                                />
                                <Route
                                    path="/meu-perfil"
                                    element={<UsuariosCadastro />}
                                />
                            </Route>
                            <Route path="/" element={<Home />} />
                            <Route path="/login" element={<Login />} />
                            <Route
                                path="/esqueci-a-senha"
                                element={<EsqueciSenha />}
                            />
                            <Route
                                path="/recuperar-conta"
                                element={<AtualizarSenha />}
                            />
                            <Route
                                path="/ativar-conta"
                                element={<CriarSenha />}
                            />
                        </RouteList>
                    </AxiosInterceptor>
                </BrowserRouter>
                <ToastContainer
                    position="top-center"
                    autoClose={5000}
                    hideProgressBar={false}
                    newestOnTop={false}
                    closeOnClick
                    rtl={false}
                    pauseOnFocusLoss
                    draggable
                    pauseOnHover
                />
            </LayoutProvider>
        </LoginProvider>
    );
};

export default Routes;
