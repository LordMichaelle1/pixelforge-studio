/** Money is a string of nanodollars throughout. */
export interface ReportTotals {
    generations: number;
    charge_nano: string;
    provider_cost_nano: string;
    profit_nano: string;
}

export interface ReportUserRow extends ReportTotals {
    user_id: number;
    email: string;
}

export interface ReportDay {
    date: string;
    rows: ReportUserRow[];
    total: ReportTotals;
}

export interface ProfitReportData {
    days: ReportDay[];
    total: ReportTotals;
}

export interface UsageNumbers {
    generations: number;
    input_text_tokens: number;
    input_image_tokens: number;
    output_tokens: number;
    reasoning_tokens: number;
    /** Exact, nine decimal places, as Pixelforge writes it. */
    cost_usd: string;
}

export interface ReconciliationDay {
    date: string;
    ours: UsageNumbers;
    pixelforge: UsageNumbers | null;
    matches: boolean;
}

export type Reconciliation =
    | {
          available: true;
          days: ReconciliationDay[];
          matches: boolean;
          mismatched_days: number;
      }
    | { available: false; message: string };

export interface ReportFilters {
    from: string;
    to: string;
    user: number | null;
}

export interface ReportUser {
    id: number;
    email: string;
}
