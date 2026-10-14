<?php

namespace App\Private\Models\Treasury;

use App\Helpers\Censor;
use App\Private\Helpers\Treasury\Liquidacion;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\Assessment;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\ClearanceCertificate;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Models\Treasury\PropertyTax\PersuasiveInvoice;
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
    use HasFactory, HasUlids, SoftDeletes;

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
                : $this->records()->with('economic_destination')->latest()->first(),
        );
    }

    protected function latestMainOwner(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->relationLoaded('owners')
                ? $this->owners->sortBy([
                    ['is_main', 'desc'],
                    ['created_at', 'desc'],
                ])->first()
                : $this->owners()->main()->latest()->first(),
        );
    }

    public static function show($id, $sensible = true, $now = null)
    {
        $predio = $id instanceof Predio ? $id : self::find($id);

        if ($predio === null) {
            return null;
        }

        $liquidacion = new Liquidacion;
        $liquidacion->liquidar($predio, null, $now);

        $main_propietario = $predio->main_propietario();
        $latest_info = $predio->latest_informacion();

        $codigo_destino_economico = $latest_info->codigo_destino_economico ?? '';
        if ($codigo_destino_economico !== '') {
            $destino_economico = $codigo_destino_economico->destino_economico?->nombre ??
            'Destino '.$codigo_destino_economico->codigo ?? '';
        } else {
            $destino_economico = '';
        }

        $interes_vigente = Interes::getInteresVigente();

        $documento = $sensible ? Censor::str($main_propietario->documento, -2) : $main_propietario->documento;
        $nombre_propietario = $sensible ? Censor::str($main_propietario->nombre_propietario) : $main_propietario->nombre_propietario;

        return [
            'id' => $predio->id,
            'codigo_catastro' => $predio->codigo_catastro,
            'total' => sprintf('%03d', $predio->total),
            'orden' => sprintf('%03d', $main_propietario->orden),
            'valor_avaluo' => $predio->latest_avaluo()->valor_avaluo ?? 0,
            'documento' => $documento,
            'nombre_propietario' => $nombre_propietario,
            'direccion' => $latest_info->direccion ?? '',
            'hectareas' => $latest_info->hectareas ?? '',
            'metros_cuadrados' => $latest_info->metros_cuadrados ?? '',
            'area_construida' => $latest_info->area_construida ?? '',
            'predio_tipo' => $latest_info->predio_tipo->nombre ?? '',
            'predio_tipo_codigo' => $sensible ? null : substr($predio->codigo_catastro, 0, 2) /* $latest_info->predio_tipo->codigo */,
            'destino_economico' => $destino_economico,
            'codigo_destino_economico' => $sensible ? null : $codigo_destino_economico->codigo ?? '',
            'interes_vigente' => $interes_vigente?->moratorio ?? 0,
            'descuento_vigente' => $liquidacion->descuento_incentivo,
            'liquidacion' => $liquidacion->toArray(),
            'factura_predials' => $predio->factura_predials(),
        ];
    }
}
