<?php

namespace App\Private\Models\Treasury;

use App\Models\Concerns\AuditsChanges;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Private\Models\Treasury\PropertyTax\Exemption;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
use App\Traits\SearchesByProperty;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * Property
 *
 * @property string $id
 * @property string|null $registration_number
 * @property string $cadastral_code
 * @property Collection $records The records associated with this property.
 * @property Collection $owners The owners associated with this property.
 * @property Collection $assessments The assessments associated with this property.
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Property extends Model
{
    use AuditsChanges, HasFactory, HasUlids, SearchesByProperty, SoftDeletes;

    protected $fillable = [];

    protected $appends = ['latest_record', 'latest_main_owner'];

    public function records(): HasMany
    {
        return $this->hasMany(PropertyRecord::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function accountStatements(): HasMany
    {
        return $this->hasMany(AccountStatement::class);
    }

    public function persuasiveInvoices(): HasMany
    {
        return $this->hasMany(PersuasiveInvoice::class, 'property_id');
    }

    public function clearanceCertificates(): HasMany
    {
        return $this->hasMany(ClearanceCertificate::class);
    }

    public function forgiveness(): HasMany
    {
        return $this->hasMany(Forgiveness::class);
    }

    public function exemptions(): HasMany
    {
        return $this->hasMany(Exemption::class);
    }

    public function agreements(): HasMany
    {
        return $this->hasMany(Agreement::class);
    }

    public function authorizedInvoices(): HasMany
    {
        return $this->hasMany(AuthorizedInvoice::class);
    }

    public function assessments(): HasManyThrough
    {
        return $this->hasManyThrough(Assessment::class, PropertyRecord::class, secondKey: 'record_id');
    }

    public function owners(): HasMany
    {
        return $this->hasMany(PropertyOwner::class);
    }

    protected function latestRecord(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->relationLoaded('records')
                ? $this->records->sortByDesc('fiscal_year')->first()
                : $this->records()->with('economic_destination')->orderByDesc('fiscal_year')->first(),
        );
    }

    protected function latestMainOwner(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->relationLoaded('owners')
                ? $this->owners->sortBy([
                    ['is_main', 'desc'],
                    ['fiscal_year', 'desc'],
                    ['created_at', 'desc'],
                ])->first()
                : $this->owners()->main()->orderByDesc('fiscal_year')->latest()->first(),
        );
    }
}
