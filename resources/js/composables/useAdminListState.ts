export function getAdminListParams(path: string, fallbackUrl = path): URLSearchParams {
    if (typeof window === 'undefined') {
        return new URL(fallbackUrl, 'http://localhost').searchParams;
    }

    const currentUrl = new URL(window.location.href);
    const storageKey = `patudo:admin-list:${path}`;
    let savedQuery: string | null = null;

    try {
        savedQuery = window.sessionStorage.getItem(storageKey);
    } catch {
        // A URL query still preserves the filters if session storage is unavailable.
    }

    if (currentUrl.pathname === path && currentUrl.search) {
        return currentUrl.searchParams;
    }

    if (savedQuery !== null) {
        return new URLSearchParams(savedQuery);
    }

    return currentUrl.pathname === path
        ? currentUrl.searchParams
        : new URL(fallbackUrl, currentUrl.origin).searchParams;
}

export function saveAdminListParams(path: string, params: URLSearchParams): void {
    if (typeof window === 'undefined') return;

    const query = params.toString();
    try {
        window.sessionStorage.setItem(`patudo:admin-list:${path}`, query);
    } catch {
        // The filters remain in the URL while this page is open.
    }

    const currentUrl = new URL(window.location.href);
    if (currentUrl.pathname !== path) return;

    const url = `${path}${query ? `?${query}` : ''}${currentUrl.hash}`;
    if (`${currentUrl.pathname}${currentUrl.search}${currentUrl.hash}` !== url) {
        window.history.replaceState(window.history.state, '', url);
    }
}