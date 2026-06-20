<?php

namespace App\Events;

use App\Private\Models\Treasury\ElectronicPayment;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ElectronicPaymentStatusUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public readonly ElectronicPayment $payment,
    ) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('payment.'.$this->payment->id),
        ];
    }

    public function broadcastWith(): array
    {
        return [
            'id' => $this->payment->id,
            'status' => $this->payment->status,
            'processed_at' => $this->payment->processed_at?->toIso8601String(),
        ];
    }
}
