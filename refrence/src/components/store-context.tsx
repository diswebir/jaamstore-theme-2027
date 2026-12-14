'use client';
import { createContext, useContext, useEffect, useRef, useState, type ReactNode } from 'react';
import { canOrder, type Product } from '@/lib/catalog';

type StoreData = {
  favorites: Product[];
  compare: Product[];
  cart: { product: Product; quantity: number }[];
};
type Store = StoreData & {
  ready: boolean;
  toast: string;
  toggleFavorite: (p: Product) => void;
  toggleCompare: (p: Product) => void;
  addCart: (p: Product) => void;
  changeQuantity: (slug: string, amount: number) => void;
  removeCart: (slug: string) => void;
  clearCart: () => void;
  clearCompare: () => void;
};
const empty: StoreData = { favorites: [], compare: [], cart: [] };
const Context = createContext<Store | null>(null);
const valid = (value: unknown): value is StoreData =>
  !!value &&
  typeof value === 'object' &&
  Array.isArray((value as StoreData).favorites) &&
  Array.isArray((value as StoreData).cart) &&
  Array.isArray((value as StoreData).compare);
const storageKey = 'jaam-store-v1';
export function StoreProvider({ children }: { children: ReactNode }) {
  const [state, update] = useState<StoreData>(empty);
  const [ready, setReady] = useState(false);
  const touched = useRef(false);
  const [toast, notify] = useState('');
  useEffect(() => {
    let active = true;
    async function restore() {
      let local: StoreData | undefined;
      try {
        const cached = JSON.parse(localStorage.getItem(storageKey) || 'null');
        if (valid(cached)) local = cached;
      } catch { /* A browser may have disabled storage. */ }
      const response = await fetch('/api/state', { cache: 'no-store', signal: AbortSignal.timeout(3500) })
        .then((r) => r.json())
        .catch(() => null);
      if (!active) return;
      if (!touched.current) update(local ?? (valid(response?.data) ? response.data : empty));
      setReady(true);
    }
    void restore();
    return () => { active = false; };
  }, []);
  useEffect(() => {
    if (!ready || !touched.current) return;
    try {
      localStorage.setItem(storageKey, JSON.stringify(state));
    } catch {}
    const payload = {
      favorites: state.favorites.map((p) => p.slug),
      compare: state.compare.map((p) => p.slug),
      cart: state.cart.map((i) => ({ slug: i.product.slug, quantity: i.quantity })),
    };
    const timer = setTimeout(() => {
      fetch('/api/state', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload),
      })
        .then((r) => r.json())
        .catch(() => {});
    }, 180);
    return () => clearTimeout(timer);
  }, [ready, state]);
  useEffect(() => {
    if (!toast) return;
    const t = setTimeout(() => notify(''), 2250);
    return () => clearTimeout(t);
  }, [toast]);
  function change(transform: (old: StoreData) => StoreData) {
    touched.current = true;
    update(transform);
  }
  const value: Store = {
    ...state,
    ready,
    toast,
    toggleFavorite(p) {
      const exists = state.favorites.some((i) => i.id === p.id);
      if (!exists && state.favorites.length >= 100) {
        notify('لیست علاقه‌مندی‌ها پر است');
        return;
      }
      change((old) => ({
        ...old,
        favorites: exists ? old.favorites.filter((i) => i.id !== p.id) : [...old.favorites, p],
      }));
      notify(exists ? 'از علاقه‌مندی‌ها حذف شد' : 'به علاقه‌مندی‌ها اضافه شد');
    },
    toggleCompare(p) {
      const exists = state.compare.some((i) => i.id === p.id);
      if (!exists && state.compare.length >= 4) {
        notify('حداکثر ۴ محصول قابل مقایسه است');
        return;
      }
      change((old) => ({
        ...old,
        compare: exists ? old.compare.filter((i) => i.id !== p.id) : [...old.compare, p],
      }));
      notify(exists ? 'از مقایسه حذف شد' : 'به مقایسه اضافه شد');
    },
    addCart(p) {
      if (!canOrder(p)) {
        notify('برای این کالا موجودی را استعلام کنید');
        return;
      }
      change((old) => ({
        ...old,
        cart: old.cart.some((i) => i.product.id === p.id)
          ? old.cart
          : [...old.cart, { product: p, quantity: 1 }],
      }));
      notify('به سبد خرید اضافه شد');
    },
    changeQuantity(slug, amount) {
      change((old) => ({
        ...old,
        cart: old.cart.map((i) =>
          i.product.slug === slug ? { ...i, quantity: Math.max(1, Math.min(20, i.quantity + amount)) } : i,
        ),
      }));
    },
    removeCart(slug) {
      change((old) => ({ ...old, cart: old.cart.filter((i) => i.product.slug !== slug) }));
      notify('از سبد خرید حذف شد');
    },
    clearCart() {
      change((old) => ({ ...old, cart: [] }));
    },
    clearCompare() {
      change((old) => ({ ...old, compare: [] }));
    },
  };
  return <Context.Provider value={value}>{children}</Context.Provider>;
}
export function useStore() {
  const context = useContext(Context);
  if (!context) throw new Error('StoreProvider missing');
  return context;
}
