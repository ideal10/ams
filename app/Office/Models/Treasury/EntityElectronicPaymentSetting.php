<?php

namespace App\Office\Models\Treasury;

use App\Models\ElectronicPaymentSetting;

/**
 * Entity Electronic Payment Setting
 *
 * The tenant database's copy of the entity's gateway settings (eCollect,
 * Wompi). Admin still writes the central `electronic_payment_settings` rows;
 * every write is copied here under the same id (see
 * {@see ElectronicPaymentSetting::copyToEntityDatabase()}), and the payment
 * code reads this copy once the tenant turns on `tenant-settings`. The
 * tenant table has no `tenant_id`. Read only: it is never saved itself.
 */
class EntityElectronicPaymentSetting extends ElectronicPaymentSetting
{
    protected $table = 'electronic_payment_settings';
}
