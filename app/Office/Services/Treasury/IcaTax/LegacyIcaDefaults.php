<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Office\Enums\Treasury\IcaTax\ConceptBase;
use App\Office\Enums\Treasury\IcaTax\ConceptRounding;
use App\Office\Enums\Treasury\IcaTax\FormLine;
use App\Office\Models\Treasury\IcaTax\Concept;
use Illuminate\Support\Facades\DB;

/**
 * The concepts that reproduce Financiero's ICA screen (`teso-industria.php`):
 * line 20 from the activities, rounded to the thousand, with the municipal
 * minimum (`tmindustria`) even with no income; avisos y tableros (concept
 * 05) and sobretasa bomberil (concept 06) as a percentage of line 20. Their
 * Financiero codes are Financiero's (`tesoingresos_ica_det.concepto`).
 *
 * They are created inactive: each turns on once Financiero confirms it has
 * accounts for its codes. Installing again updates them in place and adds a
 * rate for the year when it has none.
 */
class LegacyIcaDefaults
{
    /**
     * @param  string  $minimumTax  `tesoparametros.tmindustria`
     * @param  string|null  $billboardPercentage  `tesoingresos_ica_det` concept 05; null when the entity charges none
     * @param  string|null  $fireDepartmentPercentage  concept 06; null when the entity charges none
     * @param  array{industria?: bool, avisos?: bool, bomberil?: bool}  $discountApplies  `desindustria`, `desavisos`, `desbomberil`
     * @param  array{industria?: bool, avisos?: bool, bomberil?: bool}  $interestApplies  `intindustria`, `intavisos`, `intbomberil`
     * @return list<Concept>
     */
    public function install(int $fromYear, string $minimumTax, ?string $billboardPercentage, ?string $fireDepartmentPercentage, array $discountApplies = [], array $interestApplies = []): array
    {
        return DB::transaction(function () use ($fromYear, $minimumTax, $billboardPercentage, $fireDepartmentPercentage, $discountApplies, $interestApplies): array {
            $concepts = [
                $this->concept('industria', 'Impuesto de industria y comercio', FormLine::ICA_TAX, ConceptBase::ACTIVITY_TAX, ['04', 'P14', 'P16'], 10, $discountApplies, $interestApplies, [
                    'rate' => '100', 'divisor' => 100, 'minimum_amount' => $minimumTax, 'minimum_without_base' => true,
                ], $fromYear),
            ];

            if ($billboardPercentage !== null) {
                $concepts[] = $this->concept('avisos', 'Avisos y tableros', FormLine::SIGNS_AND_BILLBOARDS, ConceptBase::ICA_TAX, ['05', 'P15', 'P17'], 20, $discountApplies, $interestApplies, [
                    'rate' => $billboardPercentage, 'divisor' => 100, 'filters' => ['has_signs' => true],
                ], $fromYear);
            }

            if ($fireDepartmentPercentage !== null) {
                $concepts[] = $this->concept('bomberil', 'Sobretasa bomberil', FormLine::FIRE_DEPARTMENT, ConceptBase::ICA_TAX, ['06', 'P10', 'P04'], 30, $discountApplies, $interestApplies, [
                    'rate' => $fireDepartmentPercentage, 'divisor' => 100,
                ], $fromYear);
            }

            return $concepts;
        });
    }

    /**
     * @param  array{0: string, 1: string, 2: string}  $codes  tax, discount and interest codes
     * @param  array<string, bool>  $discountApplies
     * @param  array<string, bool>  $interestApplies
     * @param  array<string, mixed>  $rate
     */
    private function concept(string $code, string $name, FormLine $line, ConceptBase $base, array $codes, int $sortOrder, array $discountApplies, array $interestApplies, array $rate, int $fromYear): Concept
    {
        $concept = Concept::query()->firstOrNew(['code' => $code]);
        $concept->fill([
            'name' => $name,
            'form_line' => $line,
            'base' => $base,
            'rounding' => ConceptRounding::NEAREST_THOUSAND,
            'applies_discount' => $discountApplies[$code] ?? false,
            'applies_interest' => $interestApplies[$code] ?? true,
            'financiero_code' => $codes[0],
            'discount_financiero_code' => $codes[1],
            'interest_financiero_code' => $codes[2],
            'sort_order' => $sortOrder,
        ]);

        if (! $concept->exists) {
            $concept->is_active = false;
        }

        $concept->save();

        if (! $concept->rates()->where('valid_from_year', $fromYear)->exists()) {
            $concept->rates()->create(['valid_from_year' => $fromYear, ...$rate]);
        }

        return $concept;
    }
}
