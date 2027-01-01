import { usePage } from '@inertiajs/react';

export type Brand = { name: string; slogan: string; email: string; onDark: string; onLight: string };
export type Me = { id: number; name: string; email: string; can: string[]; twoStep: boolean; home: string };
type Shared = { brand: Brand; me: Me | null; flash: { success?: string; error?: string; at: number }; status?: string };

export function useShared(): Shared {
    return usePage().props as unknown as Shared;
}

const zone = 'Africa/Johannesburg';
export const day = (iso: string) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: zone }).format(new Date(iso));
export const dayTime = (iso: string) => new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', timeZone: zone }).format(new Date(iso));
export const rand = (value: number) => 'R' + Math.round(value).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
/** Money with cents, for invoices. */
export const exact = (value: number) => `${value < 0 ? '-' : ''}R${Math.abs(value).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',')}`;
/** Whole rand unless there are cents. */
export const money = (value: number) => (Number.isInteger(value) ? rand(value) : exact(value));
