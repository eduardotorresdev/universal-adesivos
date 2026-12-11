import { ReactNode, useEffect, useRef, useState } from 'react';
import { Link } from 'react-router-dom';
import { Button, Spinner } from '@components';
import './Dropdown.sass';

interface DropdownProps {
    children?: ReactNode
    title: string | ReactNode,
    className?: string,
    position?: 'left' | 'center' | 'right'
}

interface DropdownItemProps {
    children?: ReactNode
    to?: string
    onClick?: Function,
    loading?: boolean,
}

export const DropdownItem = ({ children, to, onClick, loading }: DropdownItemProps) => {
    return (
        <li className={`dropdown__item ${loading && 'dropdown__item--loading'}`}>
            {
                to && <Link to={to} className="dropdown__link">{children}</Link>
            }
            {
                onClick &&
                <a href="#" onClick={(e) => {
                    e.preventDefault();
                    onClick();
                }} className="dropdown__link">
                    {children}
                    <div className={`dropdown__spinner ${loading && 'dropdown__spinner--show'}`}>
                        <Spinner />
                    </div>
                </a>
            }
        </li>
    );
}

export const Dropdown = ({ children, title, className, position = 'left' }: DropdownProps) => {
    const ref = useRef<HTMLUListElement | null>(null);
    const timeout = useRef<number | undefined>();
    const [open, setOpen] = useState(false);
    const [height, setHeight] = useState(0);

    const toggle = (debounced: boolean = false, value: boolean | undefined = undefined) => {
        clearTimeout(timeout.current);

        if (debounced) {
            timeout.current = setTimeout(() => setOpen(open => value !== undefined ? value : !open), 1000);
            return;
        }

        setOpen(open => value !== undefined ? value : !open);
    }

    useEffect(() => setHeight(ref.current?.scrollHeight || 0), [children]);
    useEffect(() => clearTimeout(timeout.current), []);

    return (
        <div
            className={`dropdown ${open && 'dropdown--open'} ${className} dropdown--${position}`}
            onMouseLeave={() => toggle(true, false)}>
            <Button className="dropdown__button" onClick={() => toggle()}>{title}</Button>
            <ul
                ref={ref}
                onMouseEnter={() => clearTimeout(timeout.current)}
                className="dropdown__list"
                style={{ height: open ? height : 0 }}>
                {children}
            </ul>
        </div>
    );
}