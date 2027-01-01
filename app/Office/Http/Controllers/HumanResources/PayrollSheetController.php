<?php

namespace App\Office\Http\Controllers\HumanResources;

use App\Http\Controllers\Controller;
use App\Office\Enums\HumanResources\PayrollSheetFormat;
use App\Office\Helpers\HumanResources\PayrollSheetFileParser;
use App\Office\Models\EntitySetting;
use App\Office\Models\HumanResources\PayrollSheet;
use App\Office\Services\Financiero\Bridge\BridgeException;
use App\Office\Services\Financiero\Bridge\Messages\PayrollSheetAudit;
use App\Office\Services\Financiero\HumanResources\FinancieroPayroll;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PayrollSheetController extends Controller
{
    protected const INERTIA_PREFIX = 'human-resources/payroll-sheets';

    protected const ROUTE_PREFIX = 'office.payroll_sheets';

    public function __construct(private FinancieroPostingRecorder $postings, private FinancieroPayroll $payroll) {}

    public function index()
    {
        return inertia(static::INERTIA_PREFIX.'/Index', [
            'payrollSheets' => PayrollSheet::withTrashed()->with(['user'])->get()->toArray(),
        ]);
    }

    /**
     * When Financiero does not say which years are open the form opens without
     * them, and cannot be saved.
     */
    public function create()
    {
        try {
            $openYears = $this->payroll->openYears() ?? $this->openYearsOfOldFinanciero();
            $openYearsError = null;
        } catch (BridgeException|HttpClientException $e) {
            report($e);
            $openYears = [];
            $openYearsError = 'No se pudieron consultar las vigencias abiertas en Financiero.';
        }

        $format = PayrollSheetFormat::tryFrom(EntitySetting::current()->payroll_operator) ?? PayrollSheetFormat::SOI;

        return inertia(static::INERTIA_PREFIX.'/Create', [
            'fiscalYears' => array_map(fn (int $year): array => ['value' => $year, 'name' => $year], $openYears),
            'openYearsError' => $openYearsError,
            'format' => $format,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'fiscal_year' => 'required|date_format:Y|after:1970|before:today',
            'month' => 'required|integer|min:1|max:12',
            'file' => 'required|file|mimes:xls,xlsx',
        ]);

        $filename = $data['file']->getClientOriginalName();
        $path = $data['file']->store('payroll-sheets');
        $format = PayrollSheetFormat::tryFrom(EntitySetting::current()->payroll_operator) ?? PayrollSheetFormat::SOI;

        try {
            DB::transaction(function () use ($request, $data, $filename, $path, $format): void {
                $payrollSheet = PayrollSheet::create([
                    'filename' => $filename,
                    'path' => $path,
                    'fiscal_year' => $data['fiscal_year'],
                    'month' => $data['month'],
                    'operator' => $format,
                    'office_user_id' => $request->user()?->id,
                ]);

                $parser = new PayrollSheetFileParser($path, $payrollSheet);
                $parser->resolveAndParse();

                $this->postings->audit($payrollSheet, PayrollSheetAudit::CREATE, $request->user()?->username, $request->ip());
            });
        } catch (\Exception $e) {
            Storage::delete($path);

            return redirect()->back()->withErrors(['parse' => 'Error processing payroll sheet: '.$e->getMessage()]);
        }

        return to_route(static::ROUTE_PREFIX.'.index')->with('office.success', 'Payroll sheet uploaded and processed successfully.');
    }

    public function show(PayrollSheet $payrollSheet)
    {
        return inertia(static::INERTIA_PREFIX.'/Show', [
            'payrollSheet' => $payrollSheet->load(['user', 'entries'])->toArray(),
        ]);
    }

    public function destroy(Request $request, PayrollSheet $payrollSheet)
    {
        try {
            $isApproved = $payrollSheet->is_approved || $this->payroll->isMonthApproved((int) $payrollSheet->fiscal_year, (int) $payrollSheet->month) === true;
        } catch (BridgeException|HttpClientException $e) {
            report($e);

            return back()->with('office.error', 'Financiero no responde. No se puede confirmar si la nómina de ese mes ya está aprobada; intente de nuevo.');
        }

        if ($isApproved) {
            return back()->with('office.error', 'No se puede anular la planilla: la nómina de ese mes ya está aprobada.');
        }

        DB::transaction(function () use ($request, $payrollSheet): void {
            $this->postings->audit($payrollSheet, PayrollSheetAudit::VOID, $request->user()?->username, $request->ip());
            $payrollSheet->delete();
        });

        Storage::delete($payrollSheet->path);

        return to_route(static::ROUTE_PREFIX.'.index')->with('office.success', 'Payroll sheet voided successfully.');
    }

    /**
     * TRANSITIONAL: read from Financiero's own database while the entity's
     * Financiero does not report `open_years`. Goes, with its place in
     * `BridgeBoundaryTest`, once every entity does.
     *
     * @return list<int>
     */
    private function openYearsOfOldFinanciero(): array
    {
        $years = tenant()->legacyDatabase()->table('admbloqueoanio')
            ->where('bloqueado', 'N')
            ->pluck('anio')
            ->map(intval(...))
            ->all();

        tenant()->legacyDatabaseClose();

        return $years;
    }
}
