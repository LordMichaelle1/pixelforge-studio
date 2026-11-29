export class ApiError extends Error {
    constructor(
        message: string,
        public readonly status: number,
        public readonly errors: Record<string, string[]> = {},
    ) {
        super(message);
        this.name = 'ApiError';
    }
}

/** The one place a failed request becomes a sentence for a toast. */
export function getApiErrorMessage(
    error: unknown,
    fallback = 'Something went wrong. Please try again.',
): string {
    if (error instanceof ApiError) {
        const firstFieldError = Object.values(error.errors)[0]?.[0];

        return firstFieldError ?? error.message;
    }

    if (error instanceof TypeError) {
        return 'Could not reach the server. Check your connection.';
    }

    return fallback;
}

export function isAbortError(error: unknown): boolean {
    return error instanceof DOMException && error.name === 'AbortError';
}
