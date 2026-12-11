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

interface SidebarProps {
    className?: string;
}

export const Sidebar = ({ className }: SidebarProps) => {
    const location = useLocation();
    const { sidebarShow } = useContext(LayoutContext);
    const { hasPermission } = useSession();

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
