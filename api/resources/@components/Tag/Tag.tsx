import { ReactNode } from 'react'
import './Tag.sass'

interface TagProps {
    className?: string,
    children: ReactNode,
    style: 'warning' | 'success' | 'info' | 'danger'
}

export const Tag = ({ className, children, style }: TagProps) => {
    return (
        <span className={`
            tag
            tag--${style}
            ${className}
        `}>
            {children}
        </span>
    )
}