<?php

namespace App\Office\Services\Mipg\InternalAudit;

use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\ControlAttribute;
use App\Office\Exceptions\Mipg\InternalAudit\InternalAuditException;
use App\Office\Models\Mipg\InternalAudit\AuditRisk;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;

/**
 * Writes the risks of an audit and how their controls are designed.
 */
class AuditRiskWriter
{
    private const array STEPS = [AuditStatus::Planning, AuditStatus::Execution];

    public function __construct(private AuditLock $lock) {}

    /**
     * @param  array{description: string, probability: int, impact: int, control: string, design: array<string, string>}  $data
     *
     * @throws InternalAuditException
     */
    public function save(InternalAudit $audit, ?string $riskId, array $data): AuditRisk
    {
        return $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($riskId, $data): AuditRisk {
            $risk = $riskId === null ? new AuditRisk(['internal_audit_id' => $audit->id, 'number' => (int) $audit->risks()->max('number') + 1]) : $audit->risks()->lockForUpdate()->findOrFail($riskId);
            $design = [];

            if ($data['control'] !== '') {
                foreach (ControlAttribute::cases() as $attribute) {
                    $option = $data['design'][$attribute->value] ?? '';

                    if (! isset($attribute->options()[$option])) {
                        throw new InternalAuditException('risk.incomplete_design', ['attribute' => mb_strtolower($attribute->label())]);
                    }

                    $design[$attribute->value] = $option;
                }
            }

            $risk->fill([
                'description' => $data['description'], 'probability' => $data['probability'], 'impact' => $data['impact'], 'control' => $data['control'],
                'design' => $design === [] ? null : $design, 'design_rating' => ControlAttribute::rate($design),
            ])->save();

            return $risk;
        });
    }

    /**
     * @throws InternalAuditException
     */
    public function delete(InternalAudit $audit, string $riskId): void
    {
        $this->lock->team($audit, self::STEPS, function (InternalAudit $audit) use ($riskId): void {
            $risk = $audit->risks()->lockForUpdate()->findOrFail($riskId);

            if ($risk->tests()->exists()) {
                throw new InternalAuditException('risk.with_tests');
            }

            $risk->delete();
        });
    }
}
