<?php

namespace App;

/**
 * A temporary password an admin can read out or type for someone, e.g.
 * "verde-4827": a short lowercase word, a dash and four digits. It only has
 * to last until the first sign-in, when the panel asks for a new one.
 */
class TemporaryPassword
{
    private const WORDS = [
        'agua', 'arbol', 'azul', 'barco', 'brisa', 'campo', 'cielo', 'coral',
        'faro', 'flor', 'fruta', 'gato', 'hoja', 'isla', 'lago', 'lima',
        'luna', 'mango', 'mar', 'monte', 'nube', 'oro', 'palma', 'perla',
        'piedra', 'playa', 'puma', 'rio', 'roble', 'rojo', 'sol', 'trebol',
        'valle', 'verde', 'viento', 'zafiro',
    ];

    public static function generate(): string
    {
        return self::WORDS[random_int(0, count(self::WORDS) - 1)]
            .'-'.str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT);
    }
}
