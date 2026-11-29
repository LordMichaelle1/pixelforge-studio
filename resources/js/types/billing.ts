export interface CreditPack {
    value: number;
    label: string;
}

/** The `billing` shared prop. */
export interface Billing {
    balance_nano: string;
    credit_packs: CreditPack[];
}
