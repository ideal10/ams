<?php

namespace App\Office\Http\Controllers\HumanResources;

use App\Http\Controllers\Controller;
use App\Office\Enums\HumanResources\PayrollSheetFormat;
use App\Office\Helpers\HumanResources\PayrollSheetFileParser;
use App\Office\Models\EntitySetting;
use App\Office\Models\HumanResources\PayrollSheet;
use App\Office\Services\Financiero\Bridge\Messages\PayrollSheetAudit;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class PayrollSheetController extends Controller
{
    protected const INERTIA_PREFIX = 'human-resources/payroll-sheets';

    protected const ROUTE_PREFIX = 'office.payroll_sheets';

    public function __construct(private FinancieroPostingRecorder $postings) {}

    public function index()
    {
        return inertia(static::INERTIA_PREFIX.'/Index', [
            'payrollSheets' => PayrollSheet::withTrashed()->with(['user'])->get()->toArray(),
        ]);
    }

    public function create()
    {
        $DB = tenant()->legacyDatabase();

        $fiscalYears = $DB->table('admbloqueoanio')
            ->where('bloqueado', 'N')
            ->pluck('anio')
            ->map(fn ($x) => ['value' => $x, 'name' => $x]);

        tenant()->legacyDatabaseClose();

        $format = PayrollSheetFormat::tryFrom(EntitySetting::current()->payroll_operator) ?? PayrollSheetFormat::SOI;

        return inertia(static::INERTIA_PREFIX.'/Create', [
            'fiscalYears' => $fiscalYears,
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
        if ($payrollSheet->is_approved) {
            return redirect()->back()->withErrors(['delete' => 'This payroll sheet cannot be voided because it has already been approved.']);
        }

        DB::transaction(function () use ($request, $payrollSheet): void {
            $this->postings->audit($payrollSheet, PayrollSheetAudit::VOID, $request->user()?->username, $request->ip());
            $payrollSheet->delete();
        });

        Storage::delete($payrollSheet->path);

        return to_route(static::ROUTE_PREFIX.'.index')->with('office.success', 'Payroll sheet voided successfully.');
    }
}
