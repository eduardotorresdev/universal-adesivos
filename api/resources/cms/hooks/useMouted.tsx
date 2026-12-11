import { useCallback, useEffect } from "react";
import { useRef } from "react"

export const useMounted = () => {
    const isMounted = useRef(false);

    useEffect(() => {
        isMounted.current = true;

        return () => {
            isMounted.current = false;
        }
    });

    return useCallback(() => isMounted.current, [])
}