<?php

namespace Tests\Private\Unit;

use App\Private\Models\HumanResources\PayrollSheet;
use App\Private\Services\Financiero\HumanResources\FinancieroPayrollSheetAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TenantTestCase;

class FinancieroPayrollSheetAuditTest extends TenantTestCase
{
    public function test_post_sends_the_expected_payload(): void
    {
        Http::fake(['*' => Http::response(['ok' => true])]);

        $payrollSheet = new PayrollSheet;
        $payrollSheet->id = 42;

        $request = Request::create('/', 'DELETE', server: ['REMOTE_ADDR' => '203.0.113.9']);

        app(FinancieroPayrollSheetAudit::class)->post($request, 'Void', $payrollSheet);

        Http::assertSent(function ($request) {
            $config = config('services.financiero');
            $subdomain = explode('.', $this->tenant->domains()->value('domain'))[0];
            $expectedUrl = "{$config['scheme']}://{$subdomain}.{$config['host']}:{$config['port']}/api/payroll-sheet-audit";

            return $request->url() === $expectedUrl
                && $request['accion'] === 'Void'
                && $request['payroll_sheet_id'] === 42
                && $request['ip'] === '203.0.113.9';
        });
    }

    public function test_post_does_not_throw_when_the_bridge_is_unreachable(): void
    {
        Http::fake(['*' => Http::response(null, 500)]);

        $payrollSheet = new PayrollSheet;
        $payrollSheet->id = 1;

        $request = Request::create('/', 'DELETE');

        app(FinancieroPayrollSheetAudit::class)->post($request, 'Void', $payrollSheet);

        $this->assertTrue(true);
    }
}
