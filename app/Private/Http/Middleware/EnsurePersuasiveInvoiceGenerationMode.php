<?php

namespace App\Private\Http\Middleware;

use App\Private\Models\Treasury\PropertyTax\DocumentSetting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects generating persuasive invoices in a way (`mass` or `manual`) the
 * tenant's document settings do not allow. Viewing, downloading and annulling
 * invoices already issued stays possible whatever the mode.
 */
class EnsurePersuasiveInvoiceGenerationMode
{
    /**
     * @param  Closure(Request): (Response)  $next
     * @param  'mass'|'manual'  $way
     */
    public function handle(Request $request, Closure $next, string $way): Response
    {
        $mode = DocumentSetting::current()->persuasiveInvoiceGenerationMode();

        $allowed = match ($way) {
            'mass' => $mode->allowsMass(),
            'manual' => $mode->allowsManual(),
        };

        abort_unless($allowed, 403, $way === 'mass'
            ? 'La generación masiva de facturas persuasivas no está habilitada en los parámetros de documentos prediales.'
            : 'La generación manual de facturas persuasivas no está habilitada en los parámetros de documentos prediales.');

        return $next($request);
    }
}
