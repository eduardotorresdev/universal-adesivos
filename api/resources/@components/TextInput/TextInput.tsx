import { ChangeEvent, forwardRef, ReactNode, useState } from 'react'
import './TextInput.sass'
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome'
import { faEye, faEyeSlash } from '@fortawesome/free-solid-svg-icons'
import { UseFormRegister } from 'react-hook-form'

interface TextInputProps {
    type?: 'text' | 'password' | 'number'
    name: string,
    label?: string,
    className?: string
    autoComplete?: boolean
    placeholder?: string
    helperText?: string | ReactNode
    errorMessage?: string
    onChange?: (e: ChangeEvent<HTMLInputElement>) => void
    register?: UseFormRegister<any>
    value?: any
    defaultValue?: string
    style?: any
    maxLength?: number
}

export const TextInput = forwardRef<any, TextInputProps>(({ type = 'text', style, defaultValue, value, onChange = (e) => {}, placeholder, register, name, helperText, errorMessage, className, label, autoComplete = false, maxLength }: TextInputProps, ref) => {
    const [currentType, setCurrentType] = useState(type);

    const typeChanger = () => {
        setCurrentType(currentType => currentType === 'password' ? 'text' : 'password')
    }

    return (
        <div className={`input ${className}`} style={style}>
            {
                label && <label htmlFor={name} className="input__label">{label}</label>
            }
            <div className="input__wrap">
                <input
                    {...(register ? ref ? { ...register(name), ref } : register(name) : { ref, onChange })}
                    type={type === 'password' ? currentType : type}
                    className="input__field"
                    placeholder={placeholder}
                    maxLength={maxLength}
                    defaultValue={defaultValue}
                    name={name}
                    value={value}
                    id={name}
                    autoComplete={autoComplete ? 'on' : 'off'} />
                {
                    type === 'password' &&
                    <button
                        tabIndex={-1}
                        type="button"
                        className="input__button"
                        onClick={typeChanger}>
                        <FontAwesomeIcon icon={currentType === 'password' ? faEyeSlash : faEye} />
                    </button>
                }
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