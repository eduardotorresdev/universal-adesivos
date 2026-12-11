import { ReactNode } from "react";
import { UseFormRegister } from "react-hook-form";
import "./Checkbox.sass";

interface CheckboxProps {
    name: string;
    defaultChecked?: boolean;
    children?: ReactNode;
    value?: string;
    register?: UseFormRegister<any>;
    style?: any;
}

export const Checkbox = ({
    name,
    register,
    defaultChecked = false,
    value,
    children,
    style,
}: CheckboxProps) => {
    return (
        <label className="checkbox" style={style}>
            <input
                {...(register ? register(name) : {})}
                type="checkbox"
                name={name}
                id={name}
                className="checkbox__input"
                defaultChecked={defaultChecked}
                value={value}
            />
            <span className="checkbox__text">{children}</span>
        </label>
    );
};
