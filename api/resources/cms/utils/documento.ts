export function onlyDigitsDoc(value: string): string {
    return value.replace(/\D/g, "").slice(0, 14);
}

export function formatCpfCnpj(value: string): string {
    const d = onlyDigitsDoc(value);

    if (d.length <= 11) {
        return d
            .replace(/(\d{3})(\d)/, "$1.$2")
            .replace(/(\d{3})(\d)/, "$1.$2")
            .replace(/(\d{3})(\d{1,2})$/, "$1-$2");
    }

    return d
        .replace(/(\d{2})(\d)/, "$1.$2")
        .replace(/(\d{3})(\d)/, "$1.$2")
        .replace(/(\d{3})(\d)/, "$1/$2")
        .replace(/(\d{4})(\d{1,2})$/, "$1-$2");
}
