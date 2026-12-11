const createStorage = () => {
    let data: Record<string, string> = {};

    return {
        getItem: (key: string) => data[key] ?? null,
        setItem: (key: string, value: string) => {
            data[key] = String(value);
        },
        removeItem: (key: string) => {
            delete data[key];
        },
        clear: () => {
            data = {};
        },
        key: (index: number) => Object.keys(data)[index] ?? null,
        get length() {
            return Object.keys(data).length;
        },
    };
};

const storage = createStorage();

Object.defineProperty(globalThis, "localStorage", {
    configurable: true,
    value: storage,
});

Object.defineProperty(window, "localStorage", {
    configurable: true,
    value: storage,
});
