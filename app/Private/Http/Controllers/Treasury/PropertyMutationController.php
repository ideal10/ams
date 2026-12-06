<?php

namespace App\Private\Http\Controllers\Treasury;

use App\Enums\IdType;
use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\PropertyMutationOperation;
use App\Private\Enums\Treasury\PropertyMutationStatus;
use App\Private\Exceptions\Treasury\PropertyMutationException;
use App\Private\Http\Requests\Treasury\StorePropertyMutationRequest;
use App\Private\Http\Requests\Treasury\UpdatePropertyMutationRequest;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutation;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationEffect;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLine;
use App\Private\Models\Treasury\PropertyMutation\PropertyMutationLineOwner;
use App\Private\Models\Treasury\PropertyTax\EconomicDestination;
use App\Private\Models\Treasury\PropertyType;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationAnnuller;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationApplier;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationDraftService;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationLookup;
use App\Private\Services\Treasury\PropertyMutation\PropertyMutationValidator;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Database\Eloquent\Relations\Relation;

class PropertyMutationController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/property-mutations';

    protected const ROUTE_PREFIX = 'private.treasury.property_mutations';

    public function __construct(
        protected PropertyMutationDraftService $draftService,
        protected PropertyMutationValidator $validator,
        protected PropertyMutationApplier $applier,
        protected PropertyMutationAnnuller $annuller,
        protected PropertyMutationLookup $lookup,
    ) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(PropertyMutationStatus::class)],
        ]);

        $mutations = PropertyMutation::query()
            ->with(['creator:id,name', 'applier:id,name'])
            ->withCount('lines')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('consecutive')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render(static::INERTIA_PREFIX.'/Index', [
            'mutations' => $mutations,
            'filters' => $filters,
            'statuses' => $this->enumOptions(PropertyMutationStatus::cases()),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render(static::INERTIA_PREFIX.'/Create', $this->formOptions());
    }

    public function store(StorePropertyMutationRequest $request): RedirectResponse
    {
        $mutation = $this->draftService->create(
            $request->validated('lines'),
            $request->file('document'),
            $request->user('private'),
            $request->ip(),
        );

        return to_route(static::ROUTE_PREFIX.'.show', $mutation)
            ->with('private.success', "Borrador #{$mutation->consecutive} guardado. Valídelo para revisar errores y advertencias.");
    }

    public function show(PropertyMutation $mutation): Response
    {
        $mutation->load([
            'creator:id,name', 'applier:id,name', 'annuller:id,name',
            'lines.owners', 'lines.property_type:id,name,code', 'lines.economic_destination:id,name',
            'lines.effects.subject', 'issues',
        ]);

        // Once applied, what a year held is what its Cancela line removed; an Inscribe line shows its pair's.
        $cancelLines = $mutation->lines
            ->where('operation', PropertyMutationOperation::CANCEL)
            ->keyBy(fn (PropertyMutationLine $line): string => $this->validator->yearKey($line));

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'mutation' => [
                ...$mutation->only([
                    'id', 'consecutive', 'document_filename', 'document_path', 'ip',
                    'applied_at', 'annulled_at', 'validated_at', 'created_at',
                ]),
                'status' => $mutation->status->value,
                'status_label' => $mutation->status->label(),
                'creator' => $mutation->creator?->only(['id', 'name']),
                'applier' => $mutation->applier?->only(['id', 'name']),
                'annuller' => $mutation->annuller?->only(['id', 'name']),
            ],
            'lines' => $mutation->lines->map(fn (PropertyMutationLine $line): array => [
                ...$this->lineToArray($line),
                'property_type' => $line->property_type?->only(['id', 'name', 'code']),
                'economic_destination' => $line->economic_destination?->only(['id', 'name']),
                'before' => $mutation->isDraft()
                    ? $this->lookup->current($line->cadastral_code, $line->fiscal_year)
                    : $this->lookup->cancelled($cancelLines->get($this->validator->yearKey($line)) ?? $line),
                'effects' => $line->effects->map(fn (PropertyMutationEffect $effect): array => [
                    'id' => $effect->id,
                    'action' => $effect->action->value,
                    'action_label' => $effect->action->label(),
                    'subject' => __('private.audit.subjects.'.str(class_basename(Relation::getMorphedModel($effect->subject_type) ?? $effect->subject_type))->snake()),
                    'subject_id' => $effect->subject_id,
                    'from_record_id' => $effect->from_record_id,
                ])->all(),
            ])->all(),
            'issues' => $mutation->issues->map->only(['id', 'line_id', 'severity', 'code', 'message', 'acknowledged_at'])->all(),
            'annulBlockers' => $mutation->status === PropertyMutationStatus::APPLIED ? $this->annuller->blockers($mutation) : [],
        ]);
    }

    public function edit(PropertyMutation $mutation): Response|RedirectResponse
    {
        if (! $mutation->isDraft()) {
            return to_route(static::ROUTE_PREFIX.'.show', $mutation)
                ->withErrors(['error' => __('exceptions.private.treasury.property_mutation.not_draft')]);
        }

        $mutation->load('lines.owners');

        return Inertia::render(static::INERTIA_PREFIX.'/Edit', [
            ...$this->formOptions(),
            'mutation' => $mutation->only(['id', 'consecutive', 'document_filename']),
            'lines' => $mutation->lines->map(fn (PropertyMutationLine $line): array => $this->lineToArray($line))->all(),
        ]);
    }

    public function update(UpdatePropertyMutationRequest $request, PropertyMutation $mutation): RedirectResponse
    {
        try {
            $this->draftService->update($mutation, $request->validated('lines'), $request->file('document'));
        } catch (PropertyMutationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return to_route(static::ROUTE_PREFIX.'.show', $mutation)
            ->with('private.success', 'Borrador actualizado. Valídelo de nuevo antes de aplicarlo.');
    }

    public function destroy(PropertyMutation $mutation): RedirectResponse
    {
        try {
            $this->draftService->discard($mutation);
        } catch (PropertyMutationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return to_route(static::ROUTE_PREFIX.'.index')
            ->with('private.success', "Borrador #{$mutation->consecutive} descartado.");
    }

    public function validateDraft(PropertyMutation $mutation): RedirectResponse
    {
        if (! $mutation->isDraft()) {
            return back()->withErrors(['error' => __('exceptions.private.treasury.property_mutation.not_draft')]);
        }

        $validation = $this->validator->validateAndStore($mutation);
        $errors = count($validation->errors());
        $warnings = count($validation->warnings());

        return back()->with(...match (true) {
            $errors > 0 => ['private.error', "Validación con {$errors} error(es) y {$warnings} advertencia(s). Corrija los errores para poder aplicar."],
            $warnings > 0 => ['private.warning', "Validación sin errores y con {$warnings} advertencia(s). Revíselas antes de aplicar."],
            default => ['private.success', 'Validación sin errores ni advertencias. La mutación se puede aplicar.'],
        });
    }

    public function apply(Request $request, PropertyMutation $mutation): RedirectResponse
    {
        $validated = $request->validate([
            'acknowledge_warnings' => ['boolean'],
        ]);

        try {
            $this->applier->apply($mutation, $request->user('private'), (bool) ($validated['acknowledge_warnings'] ?? false));
        } catch (PropertyMutationException $e) {
            // Show the user the issues as they are now, not as they were when last validated.
            if ($mutation->refresh()->isDraft()) {
                $this->validator->validateAndStore($mutation);
            }

            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('private.success', "Mutación #{$mutation->consecutive} aplicada.");
    }

    public function annul(Request $request, PropertyMutation $mutation): RedirectResponse
    {
        try {
            $this->annuller->annul($mutation, $request->user('private'));
        } catch (PropertyMutationException $e) {
            return back()->withErrors(['error' => $e->getMessage()]);
        }

        return back()->with('private.success', "Mutación #{$mutation->consecutive} anulada; los registros anteriores fueron restaurados.");
    }

    public function lookup(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'cadastral_code' => ['required', 'string', 'max:30'],
            'fiscal_year' => ['required', 'integer', 'digits:4'],
        ]);

        return response()->json($this->lookup->current($validated['cadastral_code'], (int) $validated['fiscal_year']));
    }

    public function downloadDocument(PropertyMutation $mutation): StreamedResponse
    {
        abort_if($mutation->document_path === null, 404);

        return Storage::download($mutation->document_path, $mutation->document_filename);
    }

    /**
     * @return array<string, mixed>
     */
    protected function formOptions(): array
    {
        return [
            'operations' => $this->enumOptions(PropertyMutationOperation::cases()),
            'idTypes' => collect(IdType::cases())->map(fn (IdType $type): array => [
                'value' => $type->value,
                'label' => $type === IdType::BLANK ? 'Sin documento' : mb_strtoupper(str_replace('_', ' ', $type->value)),
            ])->all(),
            'propertyTypes' => PropertyType::query()->orderBy('code')->get(['id', 'name', 'code']),
            'economicDestinations' => EconomicDestination::query()->orderBy('name')->get(['id', 'name']),
        ];
    }

    /**
     * @param  list<PropertyMutationStatus|PropertyMutationOperation>  $cases
     * @return list<array{value: string, label: string}>
     */
    protected function enumOptions(array $cases): array
    {
        return array_map(fn ($case): array => ['value' => $case->value, 'label' => $case->label()], $cases);
    }

    /**
     * @return array<string, mixed>
     */
    protected function lineToArray(PropertyMutationLine $line): array
    {
        return [
            'id' => $line->id,
            'position' => $line->position,
            'operation' => $line->operation->value,
            'operation_label' => $line->operation->label(),
            'cadastral_code' => $line->cadastral_code,
            'fiscal_year' => $line->fiscal_year,
            'property_id' => $line->property_id,
            'address' => $line->address,
            'appraisal_value' => $line->appraisal_value === null ? null : MoneyFactory::toDecimalString($line->appraisal_value),
            'hectares' => $line->hectares,
            'square_meters' => $line->square_meters,
            'built_area' => $line->built_area,
            'stratum' => $line->stratum,
            'rate_per_mille' => $line->rate_per_mille,
            'property_type_id' => $line->property_type_id,
            'economic_destination_code' => $line->economic_destination_code,
            'economic_destination_id' => $line->economic_destination_id,
            'owners' => $line->owners->map(fn (PropertyMutationLineOwner $owner): array => [
                'order' => $owner->order,
                'name' => $owner->name,
                'identification_type' => $owner->identification_type->value,
                'identification_number' => $owner->identification_number,
                'is_main' => $owner->is_main,
            ])->all(),
        ];
    }
}
