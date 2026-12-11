import { faCircleChevronRight } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { Children, ReactNode, } from "react";
import { Link } from "react-router-dom";
import './Breadcrumb.sass';

interface BreadcrumbProps {
    children?: ReactNode
}

interface BreadcrumbItemProps {
    children?: ReactNode,
    link?: string | null
}

export const Breadcrumb = ({ children }: BreadcrumbProps) => {
    return (
        <div className="breadcrumb">
            <ul className="breadcrumb__list">
                {
                    Children.map(children, (child, i) => {
                        return <>{child}{i !== Children.count(children) - 1 && <FontAwesomeIcon icon={faCircleChevronRight} />}</>
                    })
                }
            </ul>
        </div>
    );
}

export const BreadcrumbItem = ({ children, link = null }: BreadcrumbItemProps) => {
    return (
        <li className="breadcrumb__item">
            {
                link ? <Link to={`${link}`}>{children}</Link> : children
            }
        </li>
    );
}