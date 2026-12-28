import type { InertiaLinkProps } from '@inertiajs/react';
import { clsx } from 'clsx';
import type { ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

export function toUrl(url: NonNullable<InertiaLinkProps['href']>): string {
    return typeof url === 'string' ? url : url.url;
}

/** "2027-01-31" -> "31 January 2027". */
export function formatDay(date: string): string {
    return new Date(`${date}T00:00:00`).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    });
}

/** When a school takes applications (see School::applicationsState). */
export type ApplicationWindow = {
    state: 'open' | 'not_public' | 'switched_off' | 'not_yet' | 'closed';
    open_on: string | null;
    close_on: string | null;
    closed_note: string | null;
};
