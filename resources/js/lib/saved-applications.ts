/**
 * Applications this browser has started, so a parent who comes back to
 * the Apply page can carry on without finding their link. Kept only on
 * their own device.
 */
export type SavedApplication = { token: string; child: string };

const key = (slug: string) => `leseli:applications:${slug}`;

export function savedApplications(slug: string): SavedApplication[] {
    try {
        const list = JSON.parse(localStorage.getItem(key(slug)) ?? '[]');

        return Array.isArray(list) ? list : [];
    } catch {
        return [];
    }
}

export function rememberApplication(
    slug: string,
    saved: SavedApplication,
): void {
    try {
        const others = savedApplications(slug).filter(
            (a) => a.token !== saved.token,
        );
        localStorage.setItem(
            key(slug),
            JSON.stringify([saved, ...others].slice(0, 10)),
        );
    } catch {
        // Private browsing or storage switched off: the link still works.
    }
}

export function forgetApplication(slug: string, token: string): void {
    try {
        localStorage.setItem(
            key(slug),
            JSON.stringify(
                savedApplications(slug).filter((a) => a.token !== token),
            ),
        );
    } catch {
        // Nothing to do.
    }
}
