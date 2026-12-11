import './Logo.sass'

interface LogoProps {
    className?: string,
    rounded?: boolean
}

export const Logo = ({ className, rounded = true }: LogoProps) => {
    return <img className={`
    logo ${className || ''}
    ${rounded && 'logo__rounded'}
    `}
        src="/img/logo.svg"
        alt="Universal Adesivos" />
}