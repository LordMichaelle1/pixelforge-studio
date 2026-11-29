import { postJson } from '@/api/http';
import { estimate } from '@/routes/generations';
import type { EstimateRequest, EstimateResponse } from '@/types';

export function fetchEstimate(
    request: EstimateRequest,
    signal: AbortSignal,
): Promise<EstimateResponse> {
    return postJson<EstimateResponse>(estimate.url(), request, signal);
}
