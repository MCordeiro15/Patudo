let csrfCookieRequest: Promise<void> | null = null;

export function ensureCsrfCookie(): Promise<void> {
    const request = (csrfCookieRequest ??= fetch('/sanctum/csrf-cookie', {
        credentials: 'same-origin',
    }).then((response) => {
        if (!response.ok) {
            throw new Error('Não foi possível obter o token de segurança.');
        }
    }));

    return request.finally(() => {
        if (csrfCookieRequest === request) {
            csrfCookieRequest = null;
        }
    });
}

export function petsitterApiFetch(
    url: string,
    options: RequestInit = {},
): Promise<Response> {
    const headers = new Headers({
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    });
    const xsrfToken = document.cookie.match(
        /(?:^|;\s*)XSRF-TOKEN=([^;]+)/,
    )?.[1];

    if (xsrfToken) {
        headers.set('X-XSRF-TOKEN', decodeURIComponent(xsrfToken));
    }

    new Headers(options.headers).forEach((value, key) => {
        headers.set(key, value);
    });

    return fetch(url, {
        ...options,
        credentials: 'same-origin',
        headers,
    });
}
