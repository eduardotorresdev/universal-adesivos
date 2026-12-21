import { Logo } from "@components";
import { Link, useLocation } from "react-router-dom";
import ScrollArea from "react-scrollbar";
import { nav } from "@cms/nav";
import { SidebarItem } from "./SidebarItem";
import { SidebarDropdown } from "./SidebarDropdown";
import "./Sidebar.sass";
import { useContext } from "react";
import { LayoutContext } from "@cms/contexts";
import { useSession } from "@cms/hooks";
import { usePendentes } from "@cms/pages/Clientes/pendentes";
import "@cms/pages/Clientes/Clientes.sass";

interface SidebarProps {
    className?: string;
}

export const Sidebar = ({ className }: SidebarProps) => {
    const location = useLocation();
    const { sidebarShow } = useContext(LayoutContext);
    const { hasPermission } = useSession();
    const pendentes = usePendentes(hasPermission(["edit clientes"]));
    const badge = (chave?: string) =>
        chave === "pendentes" && pendentes > 0 ? (
            <span className="sidebar__badge" aria-label={`${pendentes} aguardando aprovação`}>{pendentes}</span>
        ) : null;

    return (
        <ScrollArea
            speed={0.8}
            smoothScrolling={true}
            stopScrollPropagation={true}
            className={`sidebar__scroll ${className} ${
                sidebarShow && "sidebar__scroll--show"
            }`}
            contentClassName="content"
            horizontal={false}
        >
            <aside className="sidebar">
                <Link to="/">
                    <Logo className="sidebar__logo" />
                </Link>

                <ul className="sidebar__list">
                    {nav.map((item, i) => {
                        if (item.permissions)
                            if (!hasPermission(item.permissions)) return null;

                        if ("list" in item) {
                            const active = item.list?.find(
                                (subitem) => subitem.to === location.pathname
                            );

                            return (
                                <SidebarDropdown
                                    key={i}
                                    active={active !== undefined}
                                    icon={item.icon}
                                    title={item.title}
                                    badge={badge("badge" in item ? item.badge : undefined)}
                                >
                                    {item.list?.map((subitem, j) => {
                                        if (item.permissions)
                                            if (
                                                !hasPermission([subitem.permission])
                                            )
                                                return null;

                                        return (
                                            <SidebarItem
                                                key={`${i}${j}`}
                                                to={subitem.to}
                                            >
                                                {subitem.title}
                                                {badge("badge" in subitem ? subitem.badge : undefined)}
                                            </SidebarItem>
                                        );
                                    })}
                                </SidebarDropdown>
                            );
                        }

                        return (
                            <SidebarItem
                                key={i}
                                active={location.pathname === item.to}
                                to={item.to}
                                icon={item.icon}
                            >
                                {item.title}
                            </SidebarItem>
                        );
                    })}
                </ul>
            </aside>
        </ScrollArea>
    );
};
