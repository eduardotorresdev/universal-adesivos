import { faChevronDown } from "@fortawesome/free-solid-svg-icons";
import { FontAwesomeIcon } from "@fortawesome/react-fontawesome";
import { ReactNode, SyntheticEvent } from "react";
import { UseFormRegister } from "react-hook-form";
import "./Select.sass";

interface SelectProps {
    name: string;
    className?: string;
    onChange?: (e: SyntheticEvent<HTMLSelectElement>) => void;
    label?: string;
    /** Nome acessível quando não há label visível (ex.: filtros da Table). */
    ariaLabel?: string;
    children: ReactNode;
    register?: UseFormRegister<any>;
    errorMessage?: string;
    helperText?: string | ReactNode;
    value?: any
    style?: any
}

export const Select = ({
    name,
    register,
    className = "",
    children,
    label,
    ariaLabel,
    onChange,
    errorMessage,
    style,
    value,
    helperText
}: SelectProps) => {
    const registered = register ? register(name) : null;

    return (
        <div className={`select ${className}`}>
            {label && (
                <label htmlFor={name} className="select__label">
                    {label}
                </label>
            )}
            <div className="select__wrap select__wrap--no-before">
                <select
                    {...(registered ?? {})}
                    value={value}
                    style={style}
                    className="select__field"
                    name={name}
                    id={name}
                    aria-label={ariaLabel}
                    onChange={(e) => {
                        // Sem isto o onChange abaixo apagava o do react-hook-form (o valor só chegava no blur).
                        registered?.onChange(e);
                        onChange && onChange(e);
                    }}
                >
                    {children}
                </select>
                <FontAwesomeIcon
                    icon={faChevronDown}
                    className="select__icon"
                />
            </div>
            {helperText && <span className="input__helper">{helperText}</span>}
            {errorMessage && (
                <span className="input__error">{errorMessage}</span>
            )}
        </div>
    );
};
