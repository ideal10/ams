<?php

namespace App\Office\Http\Controllers\Treasury\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\IcaTax\SimpleRegimeTransfer;
use App\Office\Services\Treasury\IcaTax\SimpleRegimeTransfers;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The ICA DIAN transferred for SIMPLE regime taxpayers, typed by staff from
 * DIAN's transfer information.
 */
class IcaSimpleRegimeTransferController extends Controller
{
    public function __construct(private SimpleRegimeTransfers $transfers) {}

    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'identification' => ['nullable', 'string', 'max:50'],
            'fiscal_year' => ['nullable', 'integer'],
        ]);

        $transfers = SimpleRegimeTransfer::query()
            ->when($filters['identification'] ?? null, fn (Builder $query, string $identification) => $query->where('identification', 'like', trim($identification).'%'))
            ->when($filters['fiscal_year'] ?? null, fn (Builder $query, int $year) => $query->where('fiscal_year', $year))
            ->orderByDesc('transferred_on')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (SimpleRegimeTransfer $transfer) => [
                'id' => $transfer->id,
                'taxpayer_id' => $transfer->taxpayer_id,
                'identification' => $transfer->identification,
                'name' => $transfer->name,
                'fiscal_year' => $transfer->fiscal_year,
                'period' => $transfer->period,
                'ica_amount' => MoneyFactory::toDecimalString($transfer->ica_amount),
                'signs_amount' => MoneyFactory::toDecimalString($transfer->signs_amount),
                'fire_department_amount' => MoneyFactory::toDecimalString($transfer->fire_department_amount),
                'total' => MoneyFactory::toDecimalString($transfer->total),
                'transferred_on' => $transfer->transferred_on->toDateString(),
                'dian_reference' => $transfer->dian_reference,
            ]);

        return Inertia::render('treasury/ica-tax/simple-transfers/Index', [
            'transfers' => $transfers,
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:999999999999999'];
        $data = $request->validate([
            'identification' => ['required', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:255'],
            'fiscal_year' => ['required', 'integer', 'min:2019', 'max:'.LocalDate::at()->year],
            'period' => ['nullable', 'integer', 'min:1', 'max:12'],
            'ica_amount' => $money,
            'signs_amount' => $money,
            'fire_department_amount' => $money,
            'transferred_on' => ['required', 'date', 'before_or_equal:'.LocalDate::today()],
            'dian_reference' => ['required', 'string', 'max:100'],
        ], [], [
            'identification' => 'identificación',
            'fiscal_year' => 'año gravable',
            'period' => 'periodo',
            'ica_amount' => 'valor de industria y comercio',
            'transferred_on' => 'fecha de transferencia',
            'dian_reference' => 'referencia de la DIAN',
        ]);

        $amount = fn (string $key) => MoneyFactory::fromDecimalString((string) ($data[$key] ?? '0'));

        $this->transfers->record(
            $data['identification'],
            $data['name'] ?? null,
            (int) $data['fiscal_year'],
            isset($data['period']) ? (int) $data['period'] : null,
            $amount('ica_amount'),
            $amount('signs_amount'),
            $amount('fire_department_amount'),
            CarbonImmutable::parse($data['transferred_on']),
            $data['dian_reference'],
            $request->user('office')?->id,
        );

        return back()->with('office.success', 'Transferencia del régimen SIMPLE registrada.');
    }
}
