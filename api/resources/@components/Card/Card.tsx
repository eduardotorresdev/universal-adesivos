import { ReactNode } from "react";
import "./Card.sass";

interface CardProps {
    /** Título exibido no cabeçalho do card. */
    title?: ReactNode;
    /** Texto/elemento secundário abaixo do título (contexto, período etc.). */
    subtitle?: ReactNode;
    /** Ícone opcional à esquerda do título. */
    icon?: ReactNode;
    /** Slot à direita do cabeçalho (ações, links, filtros). */
    action?: ReactNode;
    /** Rodapé opcional (links "ver mais", CTAs secundários). */
    footer?: ReactNode;
    /** Colunas que o card ocupa no grid do dashboard (1 = padrão, "full" = largura total). */
    span?: 1 | 2 | "full";
    className?: string;
    children?: ReactNode;
}

/**
 * Caixa branca reutilizável do painel. É o bloco base do dashboard da home —
 * o grid empilha vários Cards (hoje só Recomendações, no futuro outras caixas).
 */
export const Card = ({
    title,
    subtitle,
    icon,
    action,
    footer,
    span = "full",
    className = "",
    children,
}: CardProps) => {
    const hasHeader = title || subtitle || action;

    return (
        <section className={`card card--span-${span} ${className}`}>
            {hasHeader && (
                <header className="card__header">
                    <div className="card__heading">
                        {icon && <span className="card__icon">{icon}</span>}
                        <div>
                            {title && <h3 className="card__title">{title}</h3>}
                            {subtitle && (
                                <p className="card__subtitle">{subtitle}</p>
                            )}
                        </div>
                    </div>
                    {action && <div className="card__action">{action}</div>}
                </header>
            )}

            <div className="card__body">{children}</div>

            {footer && <footer className="card__footer">{footer}</footer>}
        </section>
    );
};
