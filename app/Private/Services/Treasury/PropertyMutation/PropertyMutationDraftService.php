<?php

namespace App\Private\Services\Treasury\PropertyMutation;

use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Exceptions\Treasury\PropertyMutationException;
use App\Private\Models\PrivateUser;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLineOwner;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Creates, edits and discards property mutation drafts. Drafts may hold
 * incomplete or invalid lines; PropertyMutationValidator reports what is wrong
 * and PropertyMutationApplier refuses until it is fixed. Any edit discards the
 * previous validation, so the draft must be validated again before applying.
 *
 * @phpstan-type OwnerInput array{order: int, name: string|null, identification_type: string, identification_number: string|null, is_main: bool}
 * @phpstan-type LineInput array{operation: string, cadastral_code: string, fiscal_year: int, address?: string|null, appraisal_value?: string|null, hectares?: string|null, square_meters?: string|null, built_area?: string|null, stratum?: int|null, rate_per_mille?: string|null, property_type_id?: int|null, economic_destination_code?: string|null, economic_destination_id?: int|null, owners?: list<OwnerInput>}
 */
class PropertyMutationDraftService
{
    public const DOCUMENT_DIRECTORY = 'property-mutation-proofs';

    /**
     * @param  list<LineInput>  $lines
     */
    public function create(array $lines, UploadedFile $document, PrivateUser $user, ?string $ip): PropertyMutation
    {
        $documentPath = $document->store(self::DOCUMENT_DIRECTORY);

        try {
            return DB::transaction(function () use ($lines, $document, $documentPath, $user, $ip): PropertyMutation {
                $mutation = PropertyMutation::create([
                    'consecutive' => PropertyMutation::nextConsecutive(),
                    'status' => PropertyMutationStatus::DRAFT,
                    'document_path' => $documentPath,
                    'document_filename' => $document->getClientOriginalName(),
                    'ip' => $ip,
                    'created_by' => $user->id,
                ]);

                $this->syncLines($mutation, $lines);

                return $mutation;
            });
        } catch (Throwable $e) {
            Storage::delete($documentPath);

            throw $e;
        }
    }

    /**
     * @param  list<LineInput>  $lines
     *
     * @throws PropertyMutationException
     */
    public function update(PropertyMutation $mutation, array $lines, ?UploadedFile $document): PropertyMutation
    {
        $this->assertDraft($mutation);

        $documentPath = $document?->store(self::DOCUMENT_DIRECTORY);
        $previousDocumentPath = $mutation->document_path;

        try {
            DB::transaction(function () use ($mutation, $lines, $document, $documentPath): void {
                PropertyMutation::query()->whereKey($mutation->id)->lockForUpdate()->first();
                $this->assertDraft($mutation->refresh());

                if ($documentPath !== null) {
                    $mutation->document_path = $documentPath;
                    $mutation->document_filename = $document->getClientOriginalName();
                }

                $mutation->validated_at = null;
                $mutation->save();
                $mutation->issues()->delete();

                $this->syncLines($mutation, $lines);
            });
        } catch (Throwable $e) {
            if ($documentPath !== null) {
                Storage::delete($documentPath);
            }

            throw $e;
        }

        if ($documentPath !== null && $previousDocumentPath !== null) {
            Storage::delete($previousDocumentPath);
        }

        return $mutation;
    }

    /**
     * @throws PropertyMutationException
     */
    public function discard(PropertyMutation $mutation): void
    {
        $this->assertDraft($mutation);

        $mutation->delete();
    }

    /**
     * Replaces the draft's lines. Removed lines and owners are deleted one by
     * one so the audit trail shows every edit.
     *
     * @param  list<LineInput>  $lines
     */
    protected function syncLines(PropertyMutation $mutation, array $lines): void
    {
        $mutation->lines()->with('owners')->get()->each(function (PropertyMutationLine $line): void {
            $line->owners->each(fn (PropertyMutationLineOwner $owner) => $owner->delete());
            $line->delete();
        });

        foreach (array_values($lines) as $index => $input) {
            $operation = PropertyMutationOperation::from($input['operation']);
            $inscribes = $operation === PropertyMutationOperation::INSCRIBE;
            $cadastralCode = trim($input['cadastral_code']);

            /** @var PropertyMutationLine $line */
            $line = $mutation->lines()->create([
                'position' => $index + 1,
                'operation' => $operation,
                'cadastral_code' => $cadastralCode,
                'fiscal_year' => (int) $input['fiscal_year'],
                'property_id' => Property::withTrashed()->where('cadastral_code', $cadastralCode)->value('id'),
                ...collect([
                    'address', 'appraisal_value', 'hectares', 'square_meters', 'built_area', 'stratum', 'rate_per_mille',
                    'property_type_id', 'economic_destination_code', 'economic_destination_id',
                ])->mapWithKeys(fn (string $field): array => [$field => $inscribes ? ($input[$field] ?? null) : null])->all(),
            ]);

            if (! $inscribes) {
                continue;
            }

            foreach ($input['owners'] ?? [] as $owner) {
                $line->owners()->create([
                    'order' => (int) $owner['order'],
                    'name' => trim((string) ($owner['name'] ?? '')),
                    'identification_type' => $owner['identification_type'],
                    'identification_number' => trim((string) ($owner['identification_number'] ?? '')),
                    'is_main' => (bool) ($owner['is_main'] ?? false),
                ]);
            }
        }
    }

    /**
     * @throws PropertyMutationException
     */
    protected function assertDraft(PropertyMutation $mutation): void
    {
        if (! $mutation->isDraft()) {
            throw new PropertyMutationException('exceptions.private.treasury.property_mutation.not_draft');
        }
    }
}
