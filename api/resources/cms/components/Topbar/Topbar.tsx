import { LayoutContext } from "@cms/contexts";
import { useSession } from "@cms/hooks";
import { Dropdown, DropdownItem, Logo } from "@components";
import { faBars, faBell, faBolt } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { useContext, useEffect, useState } from "react";
import { Link } from "react-router-dom";
import Pusher from "pusher-js";
import "./Topbar.sass";
import { toast } from "react-toastify";

interface TopbarProps {
    className?: string;
    open?: boolean;
}

interface Notification {
    key: string;
    type: string;
    message: string;
    data: {
        id: number;
    };
}

export const Topbar = ({ className }: TopbarProps) => {
    const { user, logout, loading } = useSession();
    const [notifications, setNotifications] = useState<Notification[]>([]);
    const { sidebarShow, setLayout } = useContext(LayoutContext);

    const toggleSidebar = () => {
        setLayout((layout) => ({
            ...layout,
            sidebarShow: !layout.sidebarShow,
        }));
    };

    useEffect(() => {
        const pusher = new Pusher("17e2e73683ceae434217", {
            cluster: "sa1",
        });

        const channel = pusher.subscribe("notificacoes");
        channel.bind("criada", function (data: Notification) {
            setNotifications((notifications) => [...notifications, data]);
            toast.info(data.message)
        });

        return () => pusher.unsubscribe("notificacoes");
    }, []);

    return (
        <div
            className={`topbar ${className} ${sidebarShow && "topbar--offset"}`}
        >
            <button
                type="button"
                className="topbar__menu"
                onClick={toggleSidebar}
            >
                <FontAwesomeIcon icon={faBars} />
            </button>
            <Link to="/" className="topbar__link">
                <Logo className="topbar__logo" />
            </Link>
            <Dropdown
                className="topbar__actions"
                title={
                    <>
                        Ações rápidas <FontAwesomeIcon icon={faBolt} />
                    </>
                }
            >
                <DropdownItem to="/banners/cadastro">
                    Cadastrar Banner
                </DropdownItem>
                <DropdownItem to="/produtos/cadastro">
                    Cadastrar Produto
                </DropdownItem>
                <DropdownItem to="/clientes/cadastro">
                    Cadastrar Cliente
                </DropdownItem>
                <DropdownItem to="/categorias/cadastro">
                    Cadastrar Categoria
                </DropdownItem>
                <DropdownItem to="/usuarios/cadastro">
                    Cadastrar Usuários
                </DropdownItem>
            </Dropdown>
            <Dropdown
                position="center"
                className="topbar__notifications"
                title={
                    <>
                        <FontAwesomeIcon icon={faBell} />
                        <span className="topbar__count">{notifications.length}</span>
                    </>
                }
            >
                {notifications.map((notification) => (
                    <DropdownItem
                        key={notification.key}
                        to={`/${notification.type}/cadastro/${notification.data.id}`}
                    >
                        {notification.message}
                    </DropdownItem>
                ))}
            </Dropdown>
            <span className="topbar__user">
                Bom dia, <strong>{user?.name}</strong>
            </span>
            <Dropdown
                position="right"
                className="topbar__profile"
                title={
                    <div className="topbar__avatar">
                        <span className="topbar__initial">{user?.name.charAt(0).toUpperCase()}</span>
                    </div>
                }
            >
                <DropdownItem to="/meu-perfil">Meu perfil</DropdownItem>
                <DropdownItem onClick={logout} loading={loading}>
                    Encerrar sessão
                </DropdownItem>
            </Dropdown>
        </div>
    );
};
