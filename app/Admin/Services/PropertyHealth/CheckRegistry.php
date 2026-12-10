<?php

namespace App\Admin\Services\PropertyHealth;

use App\Admin\Services\PropertyHealth\Checks\IntegrityChecks;
use App\Admin\Services\PropertyHealth\Checks\OwnerChecks;
use App\Admin\Services\PropertyHealth\Checks\PropertyChecks;
use App\Admin\Services\PropertyHealth\Checks\RecordChecks;
use App\Admin\Services\PropertyHealth\Checks\TextChecks;
use App\Admin\Services\PropertyHealth\Checks\TimestampChecks;

/**
 * Every check the tool offers, in display order.
 */
class CheckRegistry
{
    /** Category key => heading shown to the reviewer. */
    public const CATEGORIES = [
        'properties' => 'Properties',
        'records' => 'Records',
        'owners' => 'Owners',
        'text' => 'Text and encoding',
        'timestamps' => 'Timestamps',
        'integrity' => 'Integrity',
    ];

    /**
     * @return array<string, PropertyCheck> Keyed by check key.
     */
    public function all(): array
    {
        $checks = [];

        foreach ([...PropertyChecks::all(), ...RecordChecks::all(), ...OwnerChecks::all(), ...TextChecks::all(), ...TimestampChecks::all(), ...IntegrityChecks::all()] as $check) {
            $checks[$check->key()] = $check;
        }

        return $checks;
    }

    public function find(string $key): ?PropertyCheck
    {
        return $this->all()[$key] ?? null;
    }
}
