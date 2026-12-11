import "./Switch.sass";

interface SwitchProps {
    checked: boolean;
    onChange: () => void;
    label?: string;
    title?: string;
    disabled?: boolean;
    showStatus?: boolean;
    className?: string;
}

export const Switch = ({
    checked,
    onChange,
    label,
    title,
    disabled = false,
    showStatus = true,
    className = "",
}: SwitchProps) => {
    return (
        <label
            className={`switch ${checked ? "switch--on" : "switch--off"} ${className}`}
            title={title}
        >
            <input
                type="checkbox"
                className="switch__input"
                role="switch"
                checked={checked}
                disabled={disabled}
                aria-label={label}
                onChange={onChange}
            />
            <span className="switch__track">
                <span className="switch__thumb" />
            </span>
            {showStatus && (
                <span className="switch__status">
                    {checked ? "Ativo" : "Inativo"}
                </span>
            )}
        </label>
    );
};
