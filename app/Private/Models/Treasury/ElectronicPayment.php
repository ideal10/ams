<?php

namespace App\Private\Models\Treasury;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Electronic Payment
 *
 * This model represents an electronic payment transaction
 * It is used to store information about electronic payments, including
 *
 * @property string $id
 * @property string $status Transaction status
 * @property int $amount The amount of the payment (service info)
 * @property string|null $currency The requested currency of the payment
 * @property string|null $service_currency The currency of the payment (service info)
 * @property string|null $service_currency_rate The exchange rate used for the payment, if applicable (service info)
 * @property string $payable_id The ID of the payable model
 * @property string $payable_type The type of the payable model
 * @property mixed|null $service_data Additional data returned by the payment service, stored as JSON (service info)
 * @property CarbonInterface|null $processed_at The date and time when the payment was processed (service info)
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $created_at
 */
class ElectronicPayment extends Model
{
    use HasFactory, HasUlids;

    protected $table = 'electronic_payments';

    protected $guarded = [
        'service_currency',
        'service_currency_rate',
        'service_data',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'service_data' => 'array',
            'processed_at' => 'datetime'
        ];
    }

    public static function fromPayable(mixed $payable, array $attributes = [])
    {
        return (new static(['amount' => $payable->amount, ...$attributes]))
            ->payable()
            ->associate($payable);
    }

    /**
     * Update Payment Status
     * @param string $newStatus
     * @return void
     */
    public function updateStatus(string $newStatus)
    {
        $this->status = $newStatus;
        $this->save();
    }

    public function insertServiceData(string $action, mixed $data)
    {
        $service_data = $this->service_data;
        $service_data[] = [
            'action' => $action,
            'timestamp' => now()->toISOString(),
            'data' => $data
        ];
        $this->service_data = $service_data;
        $this->save();
    }

    public function payable(): MorphTo
    {
        return $this->morphTo();
    }
}
