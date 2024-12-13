<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'api/*', // Excluye todas las rutas que empiecen con /api/
        // O agrega rutas específicas si necesitas más control
        'local/ecollect/transaction', // Excluir solo esta ruta específica
        '*/pago_confirmado_nuvei', // Excluir solo esta ruta específica
    ];
}
