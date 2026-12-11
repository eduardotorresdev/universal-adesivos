declare global {
    interface Window {
        notification: {
            message: string,
            className: string
        } | null;
    }
}

export {}