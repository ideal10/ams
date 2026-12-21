<?php

namespace App\Counter\Http\Controllers\Page\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\IcaTax\DeclarationStatus;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Support\Money\MoneyFactory;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Where the QR on a declaration's PDF leads: anyone holding the paper can
 * check it is a real filed declaration and whether it is still the one in
 * force. The code is random, so declarations cannot be listed by guessing,
 * and the page shows the taxpayer's name and identification masked.
 */
class IcaTaxVerificationController extends Controller
{
    public function show(string $code): Response
    {
        $declaration = preg_match('/^[a-f0-9]{20}$/', $code) === 1
            ? Declaration::query()->where('verification_code', $code)->first()
            : null;

        return Inertia::render('ica-tax/Verify', [
            'declaration' => $declaration === null ? null : [
                'number' => $declaration->number,
                'form_type' => $declaration->form_type->label(),
                'fiscal_year' => $declaration->fiscal_year,
                'period' => $declaration->period,
                'version' => $declaration->version,
                'taxpayer_name' => self::mask($declaration->taxpayer_name),
                'taxpayer_identification' => self::mask($declaration->taxpayer_identification, 3),
                'filed_on' => $declaration->filed_on?->toDateString(),
                'total_payable' => MoneyFactory::toDecimalString($declaration->total_payable),
                'status_label' => $declaration->status->label(),
                'is_in_force' => $declaration->in_force_key !== null,
                'is_voided' => $declaration->status === DeclarationStatus::VOIDED,
            ],
        ]);
    }

    /**
     * Keeps the first letters of each word (or the last digits of a number).
     */
    public static function mask(string $value, ?int $lastDigits = null): string
    {
        if ($lastDigits !== null) {
            return str_repeat('*', max(0, mb_strlen($value) - $lastDigits)).mb_substr($value, -$lastDigits);
        }

        return collect(preg_split('/\s+/', trim($value)) ?: [])
            ->map(fn (string $word) => mb_strlen($word) <= 2 ? $word : mb_substr($word, 0, 2).str_repeat('*', mb_strlen($word) - 2))
            ->implode(' ');
    }
}
