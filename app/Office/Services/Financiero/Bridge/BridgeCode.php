<?php

namespace App\Office\Services\Financiero\Bridge;

use App\Office\Enums\Authorization\Permission;

/**
 * Why a message failed, as both applications name it, with what to do about
 * it. What its prefix means is in `BridgeAnswer`.
 */
enum BridgeCode: string
{
    case UNREACHABLE = 'temporary.unreachable';
    case UNREADABLE = 'temporary.unreadable';
    case RATE_LIMITED = 'temporary.rate_limited';
    case DATABASE_UNAVAILABLE = 'temporary.database_unavailable';
    case INTERNAL = 'temporary.internal';

    case TOKEN_MISSING = 'config.token_missing';
    case TOKEN_INVALID = 'config.token_invalid';
    case TENANT_UNKNOWN = 'config.tenant_unknown';
    case ENDPOINT_MISSING = 'config.endpoint_missing';
    case ACCOUNTS_MISSING = 'config.accounts_missing';

    case PAYLOAD_INVALID = 'data.payload_invalid';
    case AMOUNT_MISMATCH = 'data.amount_mismatch';
    case PAYER_MISSING = 'data.payer_missing';
    case USER_MISSING = 'data.user_missing';
    case PERIOD_CLOSED = 'data.period_closed';
    case YEARS_NOT_OPEN = 'data.years_not_open';
    case DOCUMENT_MISSING = 'data.document_missing';
    case IDEMPOTENCY_CONFLICT = 'data.idempotency_conflict';
    case BOOKING_REVERSED = 'data.booking_reversed';
    case DOCUMENT_NUMBER_TAKEN = 'data.document_number_taken';
    case DOCUMENT_PAID = 'data.document_paid';
    case DOCUMENT_ANNULLED = 'data.document_annulled';
    case INSTALLMENT_NOT_OPEN = 'data.installment_not_open';
    case NOT_LATEST_PAYMENT = 'data.not_latest_payment';
    case RECEIPT_AMBIGUOUS = 'data.receipt_ambiguous';
    case CONFLICT = 'data.conflict';
    case UNCLASSIFIED = 'data.unclassified';

    /**
     * What to do, as staff read it.
     */
    public function advice(): string
    {
        return match ($this) {
            self::UNREACHABLE => 'AMS lo intenta de nuevo por sí solo. Si dura más de una hora, revise que Financiero esté encendido y que su dirección sea la correcta.',
            self::UNREADABLE => 'AMS lo intenta de nuevo por sí solo. Si sigue, algo entre las dos aplicaciones responde en lugar de Financiero: avise a soporte.',
            self::RATE_LIMITED => 'AMS lo intenta de nuevo por sí solo, cuando Financiero lo permita.',
            self::DATABASE_UNAVAILABLE => 'AMS lo intenta de nuevo por sí solo. Si dura más de una hora, revise la base de datos de Financiero.',
            self::INTERNAL => 'AMS lo intenta de nuevo por sí solo. Si sigue, avise a soporte con el número de correlación.',
            self::TOKEN_MISSING, self::TOKEN_INVALID => 'Guarde en AMS y en Financiero el mismo token de la entidad. Los envíos siguen solos al corregirlo.',
            self::TENANT_UNKNOWN => 'Revise el dominio de la entidad en AMS y su registro en Financiero. Los envíos siguen solos al corregirlo.',
            self::ENDPOINT_MISSING => 'Actualice el Financiero de la entidad. El mensaje sale solo cuando pueda recibirlo.',
            self::ACCOUNTS_MISSING => 'Configure en Financiero las cuentas que nombra el mensaje. Los envíos siguen solos al corregirlo.',
            self::PAYLOAD_INVALID => 'Revise los datos del documento que nombra el mensaje, corríjalos y reintente.',
            self::AMOUNT_MISMATCH => 'Las vigencias del documento no suman su total. Si no está pagado, anúlelo y expídalo de nuevo; si ya se pagó, regístrelo a mano en Financiero.',
            self::PAYER_MISSING => 'Asigne el propietario principal del predio, con su identificación. Las facturas salen solas al guardarlo; lo demás se reintenta.',
            self::USER_MISSING => 'Su usuario no tiene el mismo número de identificación en las dos aplicaciones. Corríjalo, o pida a otra persona que reintente.',
            self::PERIOD_CLOSED => 'Abra el periodo en Financiero, o pida a alguien que pueda escribir en él que reintente.',
            self::YEARS_NOT_OPEN => 'Alguna vigencia del documento ya no está abierta. Revise qué la pagó o la cerró antes de reintentar.',
            self::DOCUMENT_MISSING => 'El documento ya no existe donde se buscó. Compruebe su número; si se eliminó, no hay nada que enviar.',
            self::IDEMPOTENCY_CONFLICT => 'Ya se contabilizó con otros valores. Compare los dos antes de hacer nada, y avise a soporte.',
            self::BOOKING_REVERSED => 'Financiero ya lo tiene reversado en este ciclo. Espere la comparación de la noche y apruebe allí que se contabilice de nuevo.',
            self::DOCUMENT_NUMBER_TAKEN => 'Ese número es de otro documento en Financiero. Avise a soporte.',
            self::DOCUMENT_PAID => 'El documento ya tiene otro pago: se cobró dos veces. Decida cuál queda, y anule o devuelva el otro.',
            self::DOCUMENT_ANNULLED => 'El documento está anulado, así que no se puede pagar. Revise el recibo que lo cobró.',
            self::INSTALLMENT_NOT_OPEN => 'Esa cuota ya está pagada o no es del acuerdo. Revise los abonos del acuerdo.',
            self::NOT_LATEST_PAYMENT => 'El acuerdo tiene un abono posterior que sigue activo. Reverse primero ese, y después este.',
            self::RECEIPT_AMBIGUOUS => 'Hay más de un recibo que podría ser. Anule desde AMS el que corresponda.',
            self::CONFLICT, self::UNCLASSIFIED => 'Lea el mensaje, compruebe en Financiero si ya está contabilizado y reintente, o márquelo como registrado.',
        };
    }

    /**
     * What somebody needs in AMS to settle it there; null when it settles by
     * itself, or is set up outside the messages.
     */
    public function permission(): ?Permission
    {
        return str_starts_with($this->value, 'data.') ? Permission::FinancieroPostingsRetry : null;
    }
}
