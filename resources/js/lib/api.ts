export type ApiValidationErrors = Record<string, string[]>;

/**
 * An error thrown by the JSON API, including any Laravel validation errors.
 */
export class ApiError extends Error {
    public readonly status: number;
    public readonly errors: ApiValidationErrors;

    public constructor(
        message: string,
        status: number,
        errors: ApiValidationErrors = {},
    ) {
        super(message);

        this.name = 'ApiError';
        this.status = status;
        this.errors = errors;
    }

    /**
     * Return the first validation message, falling back to the HTTP message.
     */
    public firstError(): string {
        const firstGroup = Object.values(this.errors)[0];

        return firstGroup?.[0] ?? this.message;
    }
}

const API_BASE = '/api/v1';
export const TOKEN_KEY = 'trellis_token';

export function getAuthToken(): string | null {
    return localStorage.getItem(TOKEN_KEY);
}

export function setAuthToken(token: string | null): void {
    if (token === null) {
        localStorage.removeItem(TOKEN_KEY);

        return;
    }

    localStorage.setItem(TOKEN_KEY, token);
}

type QueryValue = string | number | boolean | null | undefined;

type RequestOptions = {
    query?: Record<string, QueryValue>;
};

type ApiPayload = {
    message?: string;
    errors?: ApiValidationErrors;
    data?: unknown;
};

function readCookie(name: string): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(
        new RegExp(`(?:^|;\\s*)${name}=([^;]*)`),
    );

    return match ? decodeURIComponent(match[1] ?? '') : null;
}

function buildUrl(
    path: string,
    query: Record<string, QueryValue> = {},
): string {
    const url = new URL(`${API_BASE}${path}`, window.location.origin);

    for (const [key, value] of Object.entries(query)) {
        if (value !== null && value !== undefined && value !== '') {
            url.searchParams.set(key, String(value));
        }
    }

    return url.toString();
}

async function request<T>(
    method: string,
    path: string,
    body?: unknown,
    options: RequestOptions = {},
): Promise<T> {
    const headers: Record<string, string> = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };

    if (body !== undefined && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json';
    }

    const authToken = getAuthToken();

    if (authToken !== null) {
        headers.Authorization = `Bearer ${authToken}`;
    }

    if (method !== 'GET') {
        const token = readCookie('XSRF-TOKEN');

        if (token !== null) {
            headers['X-XSRF-TOKEN'] = token;
        }
    }

    const response = await fetch(buildUrl(path, options.query), {
        method,
        headers,
        credentials: 'same-origin',
        body:
            body === undefined
                ? undefined
                : body instanceof FormData
                  ? body
                  : JSON.stringify(body),
    });

    if (response.status === 204) {
        return undefined as T;
    }

    const payload = (await response
        .json()
        .catch(() => null)) as ApiPayload | null;

    if (response.status === 401) {
        setAuthToken(null);
        window.dispatchEvent(new CustomEvent('trellis:unauthorized'));
    }

    if (!response.ok) {
        throw new ApiError(
            payload?.message ?? response.statusText ?? 'Request failed',
            response.status,
            payload?.errors ?? {},
        );
    }

    return payload as T;
}

/**
 * Convert any thrown value into a message safe to show in a toast.
 */
export function apiErrorMessage(error: unknown): string {
    if (error instanceof ApiError) {
        return error.firstError();
    }

    if (error instanceof Error && error.message !== '') {
        return error.message;
    }

    return 'Something went wrong. Please try again.';
}

export const api = {
    get: <T>(path: string, options?: RequestOptions) =>
        request<T>('GET', path, undefined, options),
    post: <T>(path: string, body?: unknown) =>
        request<T>('POST', path, body ?? {}),
    patch: <T>(path: string, body?: unknown) =>
        request<T>('PATCH', path, body ?? {}),
    put: <T>(path: string, body?: unknown) =>
        request<T>('PUT', path, body ?? {}),
    delete: <T = void>(path: string, body?: unknown) =>
        request<T>('DELETE', path, body),
    upload: <T>(path: string, formData: FormData) =>
        request<T>('POST', path, formData),
    async fetchBlob(
        path: string,
        query: Record<string, QueryValue> = {},
    ): Promise<Blob> {
        const headers: Record<string, string> = {
            'X-Requested-With': 'XMLHttpRequest',
        };
        const authToken = getAuthToken();

        if (authToken !== null) {
            headers.Authorization = `Bearer ${authToken}`;
        }

        const response = await fetch(buildUrl(path, query), {
            method: 'GET',
            headers,
            credentials: 'same-origin',
        });

        if (response.status === 401) {
            setAuthToken(null);
            window.dispatchEvent(new CustomEvent('trellis:unauthorized'));
        }

        if (!response.ok) {
            throw new ApiError(
                response.statusText || 'Download failed',
                response.status,
            );
        }

        return response.blob();
    },
};
