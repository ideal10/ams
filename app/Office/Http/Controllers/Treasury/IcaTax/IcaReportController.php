<?php

namespace App\Office\Http\Controllers\Treasury\IcaTax;

use App\Http\Controllers\Controller;
use App\Office\Enums\Treasury\IcaTax\FormType;
use App\Office\Enums\Treasury\IcaTax\TaxpayerStatus;
use App\Office\Enums\Treasury\Ledger\LedgerConcept;
use App\Office\Models\Treasury\IcaTax\Declaration;
use App\Office\Models\Treasury\IcaTax\Taxpayer;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Services\Treasury\Ledger\ImputationAllocator;
use App\Office\Services\Treasury\Ledger\LedgerEntry;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * ICA reports for treasury staff: registered taxpayers that did not file
 * the year's annual return, returns in force that still owe, and taxable
 * income and tax by activity as declared.
 */
class IcaReportController extends Controller
{
    /** Returns checked for an open balance on one page of the late payers report. */
    private const int LATE_PAYERS_LIMIT = 2000;

    public function index(Request $request): Response
    {
        return $this->render($request, null, []);
    }

    public function nonFilers(Request $request): Response
    {
        $year = $this->year($request);

        $rows = Taxpayer::query()
            ->with('party')
            ->where('status', TaxpayerStatus::ACTIVE)
            ->whereDate('registered_on', '<=', "{$year}-12-31")
            ->whereDoesntHave('declarations', fn ($query) => $query->where('form_type', FormType::ANNUAL)->where('fiscal_year', $year)->whereNotNull('in_force_key'))
            ->orderBy('registered_on')
            ->limit(5000)
            ->get()
            ->map(fn (Taxpayer $taxpayer) => [
                'id' => $taxpayer->id,
                'identification' => $taxpayer->party->identification_number,
                'name' => $taxpayer->party->name,
                'registration_number' => $taxpayer->registration_number,
                'registered_on' => $taxpayer->registered_on?->toDateString(),
                'regime' => $taxpayer->regime->label(),
            ]);

        return $this->render($request, 'non_filers', $rows->all());
    }

    public function latePayers(Request $request, PaymentSlipService $slips): Response
    {
        $year = $this->year($request);

        $rows = Declaration::query()
            ->whereNotNull('in_force_key')
            ->where('fiscal_year', $year)
            ->orderBy('due_on')
            ->limit(self::LATE_PAYERS_LIMIT)
            ->get()
            ->map(function (Declaration $declaration) use ($slips): ?array {
                $owed = ImputationAllocator::total(array_filter($slips->outstanding($declaration), fn (LedgerEntry $entry) => $entry->concept !== LedgerConcept::CREDIT_BALANCE));

                return $owed->isPositive() ? [
                    'id' => $declaration->id,
                    'identification' => $declaration->taxpayer_identification,
                    'name' => $declaration->taxpayer_name,
                    'number' => $declaration->number,
                    'form_type' => $declaration->form_type->label(),
                    'period' => $declaration->period,
                    'due_on' => $declaration->due_on?->toDateString(),
                    'is_overdue' => $declaration->due_on !== null && $declaration->due_on->toDateString() < LocalDate::today(),
                    'total_payable' => MoneyFactory::toDecimalString($declaration->total_payable),
                    'owed' => MoneyFactory::toDecimalString($owed),
                ] : null;
            })
            ->filter()
            ->values();

        return $this->render($request, 'late_payers', $rows->all());
    }

    public function incomeByActivity(Request $request): Response
    {
        $year = $this->year($request);

        $rows = DB::table('ica_tax_declaration_activities as activity')
            ->join('ica_tax_declarations as declaration', 'declaration.id', '=', 'activity.declaration_id')
            ->whereNotNull('declaration.in_force_key')
            ->where('declaration.form_type', FormType::ANNUAL->value)
            ->where('declaration.fiscal_year', $year)
            ->groupBy('activity.activity_code', 'activity.activity_name')
            ->orderByDesc(DB::raw('SUM(activity.tax)'))
            ->get([
                'activity.activity_code as code',
                'activity.activity_name as name',
                DB::raw('COUNT(DISTINCT declaration.taxpayer_id) as taxpayers'),
                DB::raw('SUM(activity.income) as income'),
                DB::raw('SUM(activity.tax) as tax'),
            ])
            ->map(fn (object $row) => [
                'code' => $row->code,
                'name' => $row->name,
                'taxpayers' => (int) $row->taxpayers,
                'income' => number_format((float) $row->income, 2, '.', ''),
                'tax' => number_format((float) $row->tax, 2, '.', ''),
            ]);

        return $this->render($request, 'income_by_activity', $rows->all());
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function render(Request $request, ?string $report, array $rows): Response
    {
        return Inertia::render('treasury/ica-tax/reports/Index', [
            'report' => $report,
            'year' => $this->year($request),
            'rows' => $rows,
        ]);
    }

    private function year(Request $request): int
    {
        $data = $request->validate(['year' => ['nullable', 'integer', 'min:2000', 'max:'.LocalDate::at()->year]]);

        return (int) ($data['year'] ?? LocalDate::at()->year - 1);
    }
}
