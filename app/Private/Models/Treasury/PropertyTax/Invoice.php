<?php

namespace App\Private\Models\Treasury\PropertyTax;

use App\Private\Models\Treasury\Property;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Property Tax Invoice
 *
 * @property string $id
 * @property int $consecutive The consecutive number of the invoice
 * @property int $amount The total amount of the invoice
 * @property array<int> $years Years for which the invoice was generated
 * @property CarbonInterface $due_date Due date for the invoice
 * @property string $barcode_string
 * @property string $barcode_bytes
 * @property Collection $assessments Property tax assessments associated with this invoice
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class Invoice extends Model
{
    use HasFactory, HasUlids, SoftDeletes;

    protected $table = 'property_tax_invoices';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'years' => 'array',
            'due_date' => 'datetime',
            'paid_at' => 'datetime',
            'administrative_charge' => 'decimal:2',
        ];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function massGeneration(): BelongsTo
    {
        return $this->belongsTo(MassInvoiceGeneration::class, 'mass_invoice_generation_id');
    }

    public function assessments(): MorphToMany
    {
        return $this->morphToMany(
            Assessment::class,
            'document',
            'property_tax_assessments_documents',
        );
    }

    /*
        public static function generateBarcode($id, $total_liquidacion, $pague_hasta)
        {
            $DB = tenant()->legacyDatabase();

            $codigo_barras = $DB->table('codigosbarras')
                ->where('estado', 'S')
                ->where('tipo', '01')
                ->first(['codigo', 'codini', 'tipo_barras']);

            tenant()->legacyDatabaseClose();

            if($codigo_barras->tipo_barras == 1){
                $barcode = chr(241) . $codigo_barras->codini . $codigo_barras->codigo . '802001' .
                sprintf('%07d', $id) . '111005001' .
                chr(241) . '3900' . sprintf('%010d', $total_liquidacion) .
                chr(241) . '96' . (new Carbon($pague_hasta))->format('Ymd');

                $barcode_human = '(' . $codigo_barras->codini . ')' . $codigo_barras->codigo . '(8020)01' .
                sprintf('%07d', $id) . '111005001' .
                '(3900)' . sprintf('%010d', $total_liquidacion) .
                '(96)' . (new Carbon($pague_hasta))->format('Ymd');
            }else{
                $barcode = chr(241) . $codigo_barras->codini . $codigo_barras->codigo . '8020' .
                (new Carbon($pague_hasta))->format('Y') .
                sprintf('%04d', $id) .
                chr(241) . '3900' . sprintf('%08d', $total_liquidacion) .
                chr(241) . '96' . (new Carbon($pague_hasta))->format('Ymd');

                $barcode_human = '(' . $codigo_barras->codini . ')' . $codigo_barras->codigo . '(8020)' .
                (new Carbon($pague_hasta))->format('Y') .
                sprintf('%04d', $id) .
                '(3900)' . sprintf('%08d', $total_liquidacion) .
                '(96)' . (new Carbon($pague_hasta))->format('Ymd');
            }

            /* $barcode = chr(241) . $codigo_barras->codini . $codigo_barras->codigo . '802001' .
                sprintf('%07d', $id) . '111005001' .
                chr(241) . '3900' . sprintf('%010d', $total_liquidacion) .
                chr(241) . '96' . (new Carbon($pague_hasta))->format('Ymd');

            $barcode_human = '(' . $codigo_barras->codini . ')' . $codigo_barras->codigo . '(8020)01' .
                sprintf('%07d', $id) . '111005001' .
                '(3900)' . sprintf('%010d', $total_liquidacion) .
                '(96)' . (new Carbon($pague_hasta))->format('Ymd');

            return [
                //'img' => DNS1DFacade::getBarcodePNG($barcode, 'C128'),
                'img' => DNS1DFacade::getBarcodePNG($barcode, 'C128', 2, 80, [0, 0, 0], false),
                'human' => $barcode_human
            ];
        }

        public function pay(): bool
        {
            try {
                OldLiquidacion::set_paid($this);
            } catch (\Exception $e) {
                Log::warning('An exception was raised while trying to pay OldLiquidacion for FacturaPredial(' . $this->id . '): ' . $e->getMessage());
            }

            try {
                DB::update("UPDATE factura_predials SET data = (SELECT JSON_REPLACE(data, '$.factura_pagada', true) FROM factura_predials WHERE id = ?) WHERE id = ?", [$this->id, $this->id]);

                //Log::warning('Factura data: ' . print_r($facturaPredial->data, true));

                $vigencias = collect($this->data['liquidacion']['vigencias'])->pluck('vigencia');

                $predio = Predio::find($this->data['id']);

                $predio
                    ->avaluos()
                    ->whereIn('vigencia', $vigencias)
                    ->update(['pagado' => true]);
            } catch (\Exception $e) {
                Log::error('An exception was raised while trying to pay FacturaPredial(' . $this->id . '): ' . $e->getMessage());
                return false;
            }

            return true;
        }
    */
}
