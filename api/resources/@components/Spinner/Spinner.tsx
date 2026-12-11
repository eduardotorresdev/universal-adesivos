import './Spinner.sass'

interface SpinnerProps {
    className?: string
}

export const Spinner = ({ className = '' }: SpinnerProps) => {
    return (
        <div className={`spinner ${className}`}>
            <div className="spinner__bounce spinner__bounce--1"></div>
            <div className="spinner__bounce spinner__bounce--2"></div>
            <div className="spinner__bounce spinner__bounce--3"></div>
        </div>
    );
}