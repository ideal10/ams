/** Lifecycle of a queued background job; `completed_with_errors` means it finished but some rows failed. */
export type BackgroundJobState = 'pending' | 'processing' | 'completed' | 'completed_with_errors' | 'failed';
