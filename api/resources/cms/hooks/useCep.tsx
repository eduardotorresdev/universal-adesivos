import api from "@cms/api";
import { useEffect, useRef, useState } from "react";

interface Endereco {
    cep: string;
    logradouro: string;
    complemento: string;
    bairro: string;
    localidade: string;
    uf: string;
    ibge: string;
    gia: string;
    ddd: string;
    siafi: string;
    estado_id: number;
    cidade_id: number;
}

export const useCep = (cep: string) => {
    const mounted = useRef(true);
    const timeout = useRef(0);
    const [loading, setLoading] = useState(false);
    const [endereco, setEndereco] = useState<Endereco | null>(null);

    async function fetch() {
        const cepNumber = cep.replace(/[^0-9]/g, "");
        if (cepNumber.length !== 8) return;

        try {
            setLoading(true);
            const response = await api.get<Endereco>(
                `ceps/${cepNumber}/endereco`
            );
            console.log(mounted.current)
            if (mounted.current) setEndereco(response.data);
        } catch (e) {
            console.log(e);
        } finally {
            setLoading(false);
        }
    }

    useEffect(() => {
        mounted.current = true;
        clearTimeout(timeout.current);
        timeout.current = setTimeout(() => fetch(), 400);
        
        return () => {
            mounted.current = false;
        };
    }, [cep]);

    return {
        endereco,
        loading,
    };
};
