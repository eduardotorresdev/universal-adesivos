import api from "@cms/api";
import { useRef } from "react";
import { useEffect, useState } from "react";

interface useHttpProps {
    url: string;
    method: string;
    defaultValue?: any;
    auto?: boolean;
}

interface useHttpError {
    message: string;
}

export function useHttp<T>({
    url,
    method,
    auto = true,
    defaultValue = [],
}: useHttpProps) {
    const isMounted = useRef(false);
    const [data, setData] = useState<T[]>(defaultValue);
    const [error, setError] = useState<useHttpError | null>(null);
    const [loading, setLoading] = useState(false);

    const fetchData = () => {
        setLoading(true);
        api({
            url,
            method,
        })
            .then((response) => {
                const responseData = response.data?.data ?? response.data;

                if (isMounted.current) setData(responseData);
            })
            .catch((error) => {
                if (isMounted.current) setError(error?.response.data);
            })
            .finally(() => setLoading(false));
    };

    useEffect(() => {
        isMounted.current = true;

        return () => {
            isMounted.current = false;
        };
    }, []);

    useEffect(() => {
        if (auto) fetchData();
    }, [url]);

    return {
        data,
        error,
        loading,
        fetchData,
    };
}
