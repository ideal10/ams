/** What to tell the person about a refused request, when its status alone says why. */
export function failureMessage(status: number): string | null {
    switch (status) {
        case 401:
        case 419:
            return 'La sesión terminó. Vuelva a ingresar.';
        case 403:
            return 'No tiene permiso para hacerlo.';
        case 413:
            return 'Los archivos pesan más de lo que recibe el servidor.';
        default:
            return null;
    }
}

export const REQUEST_FAILED = 'No se pudo completar. Intente de nuevo.';

export const SERVER_UNREACHABLE = 'No se pudo comunicar con el servidor.';
