import { IconProp } from "@fortawesome/fontawesome-svg-core";
import { faChevronDown } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { MouseEvent, ReactNode, useEffect, useRef, useState } from "react";

interface SidebarItemProps {
    children?: ReactNode,
    icon: IconProp,
    title: string,
    active?: boolean,
    badge?: ReactNode
}

export const SidebarDropdown = ({
    children,
    icon,
    title,
    active = false,
    badge
}: SidebarItemProps) => {
    const ref = useRef<HTMLUListElement | null>(null);
    const [open, setOpen] = useState(active);
    const [height, setHeight] = useState(0);

    const toggle = (e: MouseEvent<HTMLLIElement>) => {
        if (!(e.target as HTMLElement).classList.contains('sidebar__link'))
            setOpen(open => !open);
    }

    useEffect(() => setHeight(ref.current?.scrollHeight || 0), []);
    useEffect(() => setOpen(active), [active]);

    return (
        <li
            className={`sidebar__item sidebar__item--dropdown ${open && 'sidebar__item--active'}`}
            onClick={(e) => toggle(e)}>
            <FontAwesomeIcon className="sidebar__icon" icon={icon} /> {title}{badge}
            <FontAwesomeIcon className="sidebar__icon sidebar__icon--list" icon={faChevronDown} />
            <ul
                ref={ref}
                className="sidebar__sublist"
                style={{ height: open ? height : 0 }}>
                {children}
            </ul>
        </li>
    );
}