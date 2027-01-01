<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Database\Factories\IdentityFinancieroUserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A user of an entity's Financiero, as that Financiero sent it, and the
 * account it belongs to. The link is the person's access: the token names
 * this user, and Financiero checks it still has the same document.
 *
 * @property int $id
 * @property string $entity_id
 * @property int $financiero_user_id `usuarios.id_usu`
 * @property string $document The ID number as Financiero has it.
 * @property string|null $document_number The same, normalized (App\Services\Identity\DocumentNumber); null when it cannot be anyone's.
 * @property string $username
 * @property string $name
 * @property string|null $email
 * @property bool $is_active Could sign in with a password at the last read.
 * @property CarbonInterface $imported_at
 * @property string|null $identity_account_id
 * @property CarbonInterface|null $linked_at
 * @property string|null $linked_by One of the LINKED_BY_* constants.
 */
class IdentityFinancieroUser extends Model
{
    /** @use HasFactory<IdentityFinancieroUserFactory> */
    use CentralConnection, HasFactory;

    /** The person proved it with the user's Financiero password. */
    public const LINKED_BY_PASSWORD = 'password';

    /** An operator approved it in the Admin. */
    public const LINKED_BY_APPROVAL = 'approval';

    protected $fillable = [
        'entity_id',
        'financiero_user_id',
        'document',
        'document_number',
        'username',
        'name',
        'email',
        'is_active',
        'imported_at',
        'identity_account_id',
        'linked_at',
        'linked_by',
    ];

    protected function casts(): array
    {
        return [
            'financiero_user_id' => 'integer',
            'is_active' => 'boolean',
            'imported_at' => 'datetime',
            'linked_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<IdentityAccount, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(IdentityAccount::class, 'identity_account_id');
    }

    /**
     * @return BelongsTo<Entity, $this>
     */
    public function entity(): BelongsTo
    {
        return $this->belongsTo(Entity::class);
    }

    /**
     * What tells an operator who the user is, in one value: it goes with the
     * page they look at and comes back with their approval.
     *
     * @param  array{document: string, username: string, name: string}  $user
     */
    public static function shownAs(array $user): string
    {
        return hash('sha256', json_encode([$user['document'], $user['username'], $user['name']], JSON_THROW_ON_ERROR));
    }

    /**
     * Whether a document Financiero now gives for this user is still the same
     * person's: the one stored, or the number of the account it belongs to
     * (an entity that corrected a wrong number after an approval).
     */
    public function isStillPerson(string $document, ?string $documentNumber): bool
    {
        return $document === $this->document
            || ($documentNumber !== null && in_array($documentNumber, [$this->document_number, $this->account?->document_number], true));
    }
}
