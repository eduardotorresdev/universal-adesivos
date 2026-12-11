import { faTimes } from '@fortawesome/free-solid-svg-icons';
import { FontAwesomeIcon } from '@fortawesome/react-fontawesome';
import { forwardRef, ReactNode, useImperativeHandle, useState } from 'react';
import './Modal.sass';

interface ModalProps {
    show?: boolean
    children: ReactNode
}

export interface ModalRef {
    toggle: (state?: boolean | null) => void
}

export const Modal = forwardRef<ModalRef, ModalProps>(({ children, show }, ref) => {
    const [open, setOpen] = useState(show !== undefined ? show : false);

    const toggle = (state: boolean | null = null) => {
        setOpen(open => state !== null ? state : !open)
    }

    useImperativeHandle(ref, () => ({
        toggle
    }))

    return (
        <div className={`modal ${open && 'modal--open'}`}>
            <div className="modal__overlay" onClick={() => toggle(false)}></div>
            <div className="modal__wrap">
                <div className="modal__header">
                    <button className="modal__close" onClick={() => toggle()}>
                        <FontAwesomeIcon icon={faTimes} />
                    </button>
                </div>
                <div className="modal__body">
                    {children}
                </div>
            </div>
        </div>
    );
});