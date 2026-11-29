export interface TokenRange {
    min: number;
    max: number;
}

/** EstimateController response. Money is a string of nanodollars. */
export interface EstimateResponse {
    charge_min_nano: string;
    charge_max_nano: string;
    markup_bps: number;
    tokens: {
        input_text: TokenRange;
        input_image: TokenRange;
        output: TokenRange;
        reasoning: TokenRange;
    };
    balance_nano: string;
    affordable: boolean;
}

export interface EstimateRequest {
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
}

export interface EstimateBreakdownRow {
    label: string;
    tokens: string;
    exact: boolean;
}

/** What the estimate card shows. */
export interface EstimateView {
    upTo: string;
    asLowAs: string;
    exactMax: string;
    markup: string;
    rows: EstimateBreakdownRow[];
    affordable: boolean;
    balance: string;
    balanceAfter: string;
    shortfallMessage: string | null;
}
