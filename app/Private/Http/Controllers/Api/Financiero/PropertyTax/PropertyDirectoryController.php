<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Models\Treasury\PropertyRecord;
use App\Private\Models\Treasury\PropertyTax\Exemption;
use App\Private\Models\Treasury\PropertyTax\Forgiveness;
use App\Private\Services\Financiero\PropertyTax\BridgePresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Properties as Financiero's pickers, property listings, collection letters
 * and history page read them, replacing its `tesopredios*` reads: a filtered
 * directory, a batch lookup by cadastral code with each fiscal year's state,
 * and one property's history.
 */
class PropertyDirectoryController extends Controller
{
    private const MAX_LOOKUP = 5000;

    public function __construct(protected BridgePresenter $presenter) {}

    /**
     * Properties matching the filters, in code order, cursor-paginated. No
     * filter lists every property (the property master report).
     */
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'cadastral_code' => 'nullable|string',
            'owner_name' => 'nullable|string',
            'owner_identification' => 'nullable|string',
            'address' => 'nullable|string',
            'code_from' => 'nullable|string',
            'code_to' => 'nullable|string',
            'per_page' => 'nullable|integer|min:1|max:500',
        ]);

        $page = Property::query()
            ->with(BridgePresenter::PROPERTY_RELATIONS)
            ->when(filled($validated['cadastral_code'] ?? null), fn (Builder $query) => $query->where('cadastral_code', 'like', "%{$validated['cadastral_code']}%"))
            ->when(filled($validated['code_from'] ?? null), fn (Builder $query) => $query->where('cadastral_code', '>=', $validated['code_from']))
            ->when(filled($validated['code_to'] ?? null), fn (Builder $query) => $query->where('cadastral_code', '<=', $validated['code_to']))
            ->when(filled($validated['owner_name'] ?? null), fn (Builder $query) => $query->whereHas('owners', fn (Builder $owners) => $owners->where('name', 'like', "%{$validated['owner_name']}%")))
            ->when(filled($validated['owner_identification'] ?? null), fn (Builder $query) => $query->whereHas('owners', fn (Builder $owners) => $owners->where('identification_number', 'like', "%{$validated['owner_identification']}%")))
            ->when(filled($validated['address'] ?? null), fn (Builder $query) => $query->whereHas('records', fn (Builder $records) => $records->where('address', 'like', "%{$validated['address']}%")))
            ->orderBy('cadastral_code')
            ->orderBy('id')
            ->cursorPaginate($validated['per_page'] ?? 100);

        return response()->json([
            'data' => collect($page->items())->map(fn (Property $property) => $this->presenter->property($property))->values(),
            'next_cursor' => $page->nextCursor()?->encode(),
        ]);
    }

    /**
     * Many properties by cadastral code, each with the state of its fiscal
     * years (all of them, or only `fiscal_years`). Unknown codes are listed
     * apart.
     */
    public function lookup(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate([
            'cadastral_codes' => 'required|array|max:'.self::MAX_LOOKUP,
            'cadastral_codes.*' => 'string',
            'fiscal_years' => 'nullable|array',
            'fiscal_years.*' => 'integer',
        ]);

        $codes = array_values(array_unique($validated['cadastral_codes']));
        $fiscalYears = $validated['fiscal_years'] ?? null;

        $properties = Property::query()
            ->with(BridgePresenter::PROPERTY_RELATIONS)
            ->whereIn('cadastral_code', $codes)
            ->orderBy('cadastral_code')
            ->get();

        return response()->json([
            'data' => $properties->map(fn (Property $property) => $this->presenter->property($property) + [
                'years' => $this->newestRecordPerYear($property)
                    ->when($fiscalYears !== null, fn ($records) => $records->whereIn('fiscal_year', $fiscalYears))
                    ->map(fn (PropertyRecord $record) => $this->presenter->recordYear($record))
                    ->values(),
            ])->values(),
            'missing' => array_values(array_diff($codes, $properties->pluck('cadastral_code')->all())),
        ]);
    }

    /**
     * One property's history: every version of every fiscal year's record,
     * its owners per year, the IGAC mutations applied to it and the
     * forgiveness and exemptions that settled its years.
     */
    public function history(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $validated = $request->validate(['cadastral_code' => 'required|string']);

        $property = Property::withTrashed()
            ->with(BridgePresenter::PROPERTY_RELATIONS)
            ->where('cadastral_code', $validated['cadastral_code'])
            ->firstOrFail();

        $records = PropertyRecord::withTrashed()
            ->with(['property_type', 'economic_destination'])
            ->where('property_id', $property->id)
            ->orderByDesc('fiscal_year')
            ->orderByDesc('created_at')
            ->get();

        $mutations = PropertyMutationLine::query()
            ->with('mutation')
            ->where('cadastral_code', $property->cadastral_code)
            ->whereHas('mutation', fn (Builder $mutation) => $mutation->whereNotNull('applied_at'))
            ->orderByDesc('fiscal_year')
            ->get();

        return response()->json([
            'property' => $this->presenter->property($property),
            'records' => $records->map(fn (PropertyRecord $record) => $this->presenter->recordYear($record) + [
                'created_at' => $record->created_at?->toDateTimeString(),
                'deleted_at' => $record->deleted_at?->toDateTimeString(),
            ])->values(),
            'owners' => $property->owners->sortByDesc('fiscal_year')->sortBy('order')->groupBy('fiscal_year')
                ->sortKeysDesc()
                ->map(fn ($owners, $year) => [
                    'fiscal_year' => (int) $year,
                    'owners' => $owners->map(fn ($owner) => [
                        'identification_type' => $owner->identification_type,
                        'identification_number' => $owner->identification_number,
                        'name' => $owner->name,
                        'order' => $owner->order,
                        'is_main' => (bool) $owner->is_main,
                    ])->values(),
                ])->values(),
            'mutations' => $mutations->map(fn (PropertyMutationLine $line) => [
                'consecutive' => $line->mutation->consecutive,
                'operation' => $line->operation->value,
                'fiscal_year' => $line->fiscal_year,
                'applied_at' => $line->mutation->applied_at?->toDateTimeString(),
                'annulled_at' => $line->mutation->annulled_at?->toDateTimeString(),
            ])->values(),
            'settlements' => Forgiveness::withTrashed()->with(['property', 'property.records', 'assessments.details', 'assessments.record'])->where('property_id', $property->id)->get()
                ->concat(Exemption::withTrashed()->with(['property', 'property.records', 'assessments.details', 'assessments.record'])->where('property_id', $property->id)->get())
                ->map(fn ($settlement) => $this->presenter->settlement($settlement))
                ->values(),
        ]);
    }

    /**
     * The newest version of each fiscal year's record, oldest year first.
     */
    private function newestRecordPerYear(Property $property)
    {
        return $property->records
            ->sortByDesc(fn (PropertyRecord $record) => $record->created_at?->format('YmdHis'))
            ->unique('fiscal_year')
            ->sortBy('fiscal_year')
            ->values();
    }
}
