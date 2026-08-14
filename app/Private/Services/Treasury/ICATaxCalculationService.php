<?php

namespace App\Private\Services\Treasury;

use App\Private\Calculators\Treasury\ICATax\ActivityCalculationResult;
use App\Private\Calculators\Treasury\ICATax\CalculationContext;
use App\Private\Calculators\Treasury\ICATax\DeclarationCalculationResult;
use App\Private\Calculators\Treasury\ICATax\DeclarationCalculator;
use App\Private\Calculators\Treasury\ICATax\SanctionInput;
use App\Private\Models\Treasury\ICATax\Declaration;
use App\Private\Models\Treasury\ICATax\DeclarationActivityDetail;
use App\Private\Models\Treasury\ICATax\DeclarationSanction;
use App\Private\Models\Treasury\ICATax\DeclarationTaxableBase;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Money\Money;

class ICATaxCalculationService
{
    public function __construct(
        protected DeclarationCalculator $calculator,
    ) {}

    public function calculate(CalculationContext $context): Declaration
    {
        return $this->calculator->calculate($context)->toModel();
    }

    public function calculateAndPersist(CalculationContext $context): Declaration
    {
        return DB::transaction(fn (): Declaration => $this->persist($this->calculator->calculate($context)));
    }

    protected function persist(DeclarationCalculationResult $result): Declaration
    {
        $declaration = $result->toModel();
        $declaration->save();

        if ($result->taxableBaseResult !== null) {
            /** @var DeclarationTaxableBase $base */
            $base = $declaration->taxableBase;
            $base->declaration_id = $declaration->id;
            $base->save();
        }

        $now = now();

        if ($result->activityResults !== []) {
            $rows = [];

            foreach ($declaration->activityDetails as $index => $detail) {
                /** @var ActivityCalculationResult $activityResult */
                $activityResult = $result->activityResults[$index];

                $detail->id = (string) Str::ulid();
                $detail->declaration_id = $declaration->id;
                $detail->created_at = $now;
                $detail->updated_at = $now;
                $detail->exists = true;
                $detail->syncOriginal();

                $rows[] = [
                    'id' => $detail->id,
                    'income' => $this->toDecimalString($activityResult->input->declaredIncome),
                    'rate' => $activityResult->input->rate,
                    'value' => $this->toDecimalString($activityResult->value),
                    'economic_activity_id' => $activityResult->input->economicActivity->id,
                    'declaration_id' => $declaration->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DeclarationActivityDetail::insert($rows);
        }

        if ($result->context->sanctions !== []) {
            $rows = [];

            foreach ($declaration->sanctions as $index => $sanctionModel) {
                /** @var SanctionInput $sanctionInput */
                $sanctionInput = $result->context->sanctions[$index];

                $sanctionModel->id = (string) Str::ulid();
                $sanctionModel->declaration_id = $declaration->id;
                $sanctionModel->created_at = $now;
                $sanctionModel->updated_at = $now;
                $sanctionModel->exists = true;
                $sanctionModel->syncOriginal();

                $rows[] = [
                    'id' => $sanctionModel->id,
                    'value' => $this->toDecimalString($sanctionInput->value),
                    'sanction_id' => $sanctionInput->sanction->id,
                    'declaration_id' => $declaration->id,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            DeclarationSanction::insert($rows);
        }

        return $declaration;
    }

    private function toDecimalString(Money $money): string
    {
        return MoneyFactory::toDecimalString($money);
    }
}
