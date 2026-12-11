import { Sidebar } from "@cms/components";
import { Fragment, ReactNode, useEffect } from "react";
import { Topbar } from "../Topbar/Topbar";
import './Layout.sass';

interface LayoutProps {
    children?: ReactNode
}

export const Content = ({ children }: LayoutProps) => {
    return (
        <div className="layout__content">
            {children}
        </div>
    );
}

export const Layout = ({ children }: LayoutProps) => {
    useEffect(() => {
        document.querySelector('meta[name="theme-color"]')?.setAttribute('content', '#F2F2F2');
    }, []);

    return (
        <div className="layout">
            <Sidebar className="layout__sidebar" />
            <Topbar className="layout__topbar" />
                {children}
        </div>
    );
}
