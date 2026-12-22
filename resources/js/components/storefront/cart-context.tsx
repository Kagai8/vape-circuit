import type { ReactNode } from 'react';
import {
    createContext,
    useCallback,
    useContext,
    useMemo,
    useState,
} from 'react';

interface CartUIContextValue {
    open: boolean;
    setOpen: (open: boolean) => void;
    openCart: () => void;
}

const CartUIContext = createContext<CartUIContextValue | null>(null);

export function CartProvider({ children }: { children: ReactNode }) {
    const [open, setOpen] = useState(false);
    const openCart = useCallback(() => setOpen(true), []);
    const value = useMemo(
        () => ({ open, setOpen, openCart }),
        [open, openCart],
    );

    return (
        <CartUIContext.Provider value={value}>
            {children}
        </CartUIContext.Provider>
    );
}

export function useCartUI(): CartUIContextValue {
    const context = useContext(CartUIContext);

    if (context === null) {
        throw new Error('useCartUI must be used inside a CartProvider.');
    }

    return context;
}
