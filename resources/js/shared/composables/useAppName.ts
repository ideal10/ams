export function useAppName(): string {
    return window.AppConfig?.name || 'FinancieroAMS';
}
