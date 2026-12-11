import { ChangeEvent, forwardRef, ReactNode, useState } from 'react'
import './TextArea.sass'
import { UseFormRegister } from 'react-hook-form'

interface TextAreaProps {
    name: string,
    label?: string,
    className?: string
    autoComplete?: boolean
    placeholder?: string
    helperText?: string | ReactNode
    errorMessage?: string
    onChange?: (e: ChangeEvent<HTMLTextAreaElement>) => void
    register?: UseFormRegister<any>
    value?: any
    defaultValue?: string
    style?: any
}

export const TextArea = forwardRef<any, TextAreaProps>(({ style, defaultValue, value, onChange = (e) => {}, placeholder, register, name, helperText, errorMessage, className, label, autoComplete = false }: TextAreaProps, ref) => {
    return (
        <div className={`input ${className}`} style={style}>
            {
                label && <label htmlFor={name} className="input__label">{label}</label>
            }
            <div className="input__wrap">
                <textarea
                    {...(register ? ref ? { ...register(name), ref } : register(name) : { ref, onChange })}
                    className="input__field input__field--textarea"
                    placeholder={placeholder}
                    rows={4}
                    defaultValue={defaultValue}
                    name={name}
                    value={value}
                    id={name}
                    autoComplete={autoComplete ? 'on' : 'off'} />
            </div>
            {
                helperText && <span className="input__helper">{helperText}</span>
            }
            {
                errorMessage && <span className="input__error">{errorMessage}</span>
            }
        </div>
    );
})