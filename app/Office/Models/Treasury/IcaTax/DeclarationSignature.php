<?php

namespace App\Office\Models\Treasury\IcaTax;

use App\Counter\Models\CounterUser;
use App\Office\Enums\Treasury\IcaTax\PortalRole;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How a declaration filed on the Counter was signed: who, in which role,
 * from where, and the hash of the lines they signed. Never changes.
 *
 * @property int $id
 * @property string $declaration_id
 * @property string|null $counter_user_id
 * @property string $method `password`: the Counter user typed his password to sign
 * @property string $signer_name
 * @property string|null $signer_identification
 * @property PortalRole $role
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string $content_hash sha256 of the declaration's lines and totals as signed
 * @property CarbonInterface $signed_at
 * @property Declaration $declaration
 */
class DeclarationSignature extends Model
{
    protected $table = 'ica_tax_declaration_signatures';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'role' => PortalRole::class,
            'signed_at' => 'datetime',
        ];
    }

    public function declaration(): BelongsTo
    {
        return $this->belongsTo(Declaration::class);
    }

    public function counterUser(): BelongsTo
    {
        return $this->belongsTo(CounterUser::class);
    }
}
