import { HTMLAttributes, ReactNode } from 'react'
import { useNavigate } from 'react-router-dom'
import { Spinner } from '../Spinner/Spinner'
import './Button.sass'

interface ButtonProps {
    type?: 'submit' | 'button' | 'reset',
    children?: ReactNode,
    className?: string,
    loading?: boolean,
    disabled?: boolean,
    link?: boolean,
    onClick?: Function,
    to?: string,
    style?: 'default' | 'primary' | 'secondary'
    styles?: any
}

export const Button = ({
    type = 'submit',
    children,
    className,
    style = 'primary',
    onClick,
    link = false,
    to,
    disabled,
    styles,
    loading = false
}: ButtonProps) => {
    const navigate = useNavigate();

    return (
        <button
            type={link ? 'button' : type}
            style={styles}
            // Antes só a classe: o botão "desabilitado" continuava clicável (#166).
            disabled={disabled}
            onClick={(e) => {
                if (link && to) {
                    e.preventDefault()
                    navigate(to)
                }

                onClick && onClick(e);
            }}
            className={`
                button
                ${className}
                ${loading && 'button--loading'}
                ${disabled && 'button--disabled'}
                button--${style}
            `}>
            <div className={`button__spinner ${loading && 'button__spinner--show'}`}>
                <Spinner />
            </div>
            {children}
        </button>
    );
}
