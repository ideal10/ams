<?php

namespace App\Private\Http\Controllers\HumanResources;

use App\Http\Controllers\Controller;
use App\Private\Enums\HumanResources\PayrollSheetFormat;
use App\Private\Helpers\HumanResources\PayrollSheetFileParser;
use App\Private\Models\HumanResources\PayrollSheet;
use App\Private\Services\Financiero\HumanResources\FinancieroPayrollSheetAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PayrollSheetController extends Controller
{
    protected const INERTIA_PREFIX = 'human-resources/payroll-sheets';

    protected const ROUTE_PREFIX = 'private.payroll_sheets';

    public function __construct(private FinancieroPayrollSheetAudit $auditoria) {}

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

        $format = PayrollSheetFormat::tryFrom(tenant('payroll_operator')) ?? PayrollSheetFormat::SOI;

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
        $format = PayrollSheetFormat::tryFrom(tenant('payroll_operator')) ?? PayrollSheetFormat::SOI;

        $payrollSheet = PayrollSheet::create([
            'filename' => $filename,
            'path' => $path,
            'fiscal_year' => $data['fiscal_year'],
            'month' => $data['month'],
            'operator' => $format,
            'private_user_id' => $request->user()?->id,
        ]);

        try {
            $parser = new PayrollSheetFileParser($path, $payrollSheet);
            $parser->resolveAndParse();

            $this->auditoria->post($request, 'Create', $payrollSheet);
        } catch (\Exception $e) {
            Storage::delete($path);
            $payrollSheet->entries()->delete();
            $payrollSheet->forceDelete();

            return redirect()->back()->withErrors(['parse' => 'Error processing payroll sheet: '.$e->getMessage()]);
        }

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Payroll sheet uploaded and processed successfully.');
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

        $this->auditoria->post($request, 'Void', $payrollSheet);

        Storage::delete($payrollSheet->path);
        $payrollSheet->delete();

        return to_route(static::ROUTE_PREFIX.'.index')->with('private.success', 'Payroll sheet voided successfully.');
    }
}
