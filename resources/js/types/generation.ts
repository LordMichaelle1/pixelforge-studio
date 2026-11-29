export type GenerationStatus =
    | 'pending'
    | 'queued'
    | 'processing'
    | 'succeeded'
    | 'failed';

export type HistoryFilter = 'all' | 'active' | 'succeeded' | 'failed';

/** GenerationResource. Money is a string of nanodollars. */
export interface Generation {
    uuid: string;
    prompt: string;
    size: string;
    size_label: string;
    quality: string;
    quality_label: string;
    reference_images: string[];
    status: GenerationStatus;
    finished: boolean;
    estimated_charge_min_nano: string;
    estimated_charge_max_nano: string;
    charge_nano: string | null;
    image_url: string | null;
    image_expired: boolean;
    failure_message: string | null;
    created_at: string;
}

/** A Laravel resource collection page. */
export interface Paginated<T> {
    data: T[];
    links: { prev: string | null; next: string | null };
    meta: {
        current_page: number;
        last_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
}

export interface Option {
    value: string;
    label: string;
}

export interface GenerationFormData {
    uuid: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
}

export interface GenerationPrefill {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
}

export interface GenerationLimits {
    prompt: number;
    referenceImages: number;
}
