import { IconProp } from "@fortawesome/fontawesome-svg-core";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { ReactNode } from "react";
import { Link } from "react-router-dom";

interface SidebarItemProps {
    children?: ReactNode,
    icon?: IconProp,
    to: string,
    active?: boolean
}

export const SidebarItem = ({ children, to, icon, active }: SidebarItemProps) => {
    return (
        <li className={`sidebar__item ${active && 'sidebar__item--active'}`}>
            <Link to={to} className="sidebar__link">
                {icon && <FontAwesomeIcon className="sidebar__icon" icon={icon} />}{" "}
                {children}
            </Link>
        </li>
    );
}