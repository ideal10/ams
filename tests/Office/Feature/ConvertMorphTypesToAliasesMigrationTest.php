<?php

namespace Tests\Office\Feature;

use App\Office\Models\Authorization\Role;
use App\Office\Models\OfficeUser;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TenantTestCase;

class ConvertMorphTypesToAliasesMigrationTest extends TenantTestCase
{
    private const string LEGACY_PRIVATE_USER = 'App\\Private\\Models\\PrivateUser';

    private function migration(): object
    {
        return require database_path('migrations/tenant/2026_12_06_052031_convert_morph_types_to_aliases.php');
    }

    private function seedLegacyRows(): OfficeUser
    {
        $user = OfficeUser::factory()->create();
        $user->assignRole(Role::create(['name' => 'legacy', 'guard_name' => 'office']));
        $user->createToken('legacy');

        DB::table('activity_log')->delete();
        activity()->performedOn($user)->causedBy($user)->log('legacy');

        DB::table('model_has_roles')->update(['model_type' => self::LEGACY_PRIVATE_USER]);
        DB::table('personal_access_tokens')->update(['tokenable_type' => self::LEGACY_PRIVATE_USER]);
        DB::table('activity_log')->update(['subject_type' => self::LEGACY_PRIVATE_USER, 'causer_type' => self::LEGACY_PRIVATE_USER]);

        return $user;
    }

    public function test_up_replaces_tenant_class_names_with_aliases(): void
    {
        $user = $this->seedLegacyRows();

        $this->migration()->up();
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->assertSame('office_user', DB::table('model_has_roles')->value('model_type'));
        $this->assertSame('office_user', DB::table('personal_access_tokens')->value('tokenable_type'));
        $activity = Activity::sole();
        $this->assertSame('office_user', $activity->subject_type);
        $this->assertSame('office_user', $activity->causer_type);
        $this->assertTrue($activity->subject->is($user));
        $this->assertTrue($user->fresh()->hasRole('legacy'));
    }

    public function test_up_leaves_unknown_types_untouched(): void
    {
        $this->seedLegacyRows();
        DB::table('activity_log')->update(['subject_type' => 'App\\Models\\Unknown']);

        $this->migration()->up();

        $this->assertSame('App\\Models\\Unknown', DB::table('activity_log')->value('subject_type'));
    }

    public function test_down_restores_the_class_names(): void
    {
        $this->seedLegacyRows();

        $migration = $this->migration();
        $migration->up();
        $migration->down();

        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('model_has_roles')->value('model_type'));
        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('personal_access_tokens')->value('tokenable_type'));
        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('activity_log')->value('subject_type'));
        $this->assertSame(self::LEGACY_PRIVATE_USER, DB::table('activity_log')->value('causer_type'));
    }

    public function test_up_and_down_rewrite_the_ledger_and_posting_types_and_keys(): void
    {
        $this->seedLegacyLedgerRows();
        $legacy = $this->ledgerTypesAndKeys();

        $this->migration()->up();

        $this->assertSame([
            'transactions' => [
                ['agreement', 'agreement:01AGREEMENT:charge:0'],
                ['agreement', 'agreement:01AGREEMENT:charge:0:reversal'],
                ['agreement_payment', 'agreement_payment:01PAYMENT:payment:0'],
            ],
            'events' => [['agreement_payment', 'agreement:01AGREEMENT']],
            'postings' => [['agreement_payment', 'agreement_payment:01PAYMENT:voucher:0']],
        ], $this->ledgerTypesAndKeys());

        $this->migration()->down();

        $this->assertSame($legacy, $this->ledgerTypesAndKeys());
    }

    private function seedLegacyLedgerRows(): void
    {
        $agreement = 'App\\Private\\Models\\Treasury\\PropertyTax\\Agreement';
        $payment = 'App\\Private\\Models\\Treasury\\PropertyTax\\AgreementPayment';

        DB::table('taxpayer_accounts')->insert(['id' => '01ACCOUNT', 'taxpayer_identification' => '123', 'tax_type' => 'property_tax']);

        foreach ([
            [$agreement, '01AGREEMENT', 'charge', "{$agreement}:01AGREEMENT:charge:0"],
            [$agreement, '01AGREEMENT', 'reversal', "{$agreement}:01AGREEMENT:charge:0:reversal"],
            [$payment, '01PAYMENT', 'payment', "{$payment}:01PAYMENT:payment:0"],
        ] as $index => [$type, $id, $kind, $key]) {
            DB::table('treasury_transactions')->insert([
                'id' => "01TRANSACTION{$index}", 'consecutive' => $index + 1, 'taxpayer_account_id' => '01ACCOUNT', 'kind' => $kind,
                'source_type' => $type, 'source_id' => $id, 'idempotency_key' => $key, 'amount' => 1000, 'occurred_on' => '2026-12-03',
            ]);
        }

        DB::table('financiero_postings')->insert([
            'id' => '01POSTING', 'postable_type' => $payment, 'postable_id' => '01PAYMENT', 'operation' => 'voucher', 'status' => 'posted',
            'idempotency_key' => "{$payment}:01PAYMENT:voucher:0",
        ]);
        DB::table('treasury_ledger_events')->insert([
            'stream' => "{$agreement}:01AGREEMENT", 'kind' => 'payment', 'source_type' => $payment, 'source_id' => '01PAYMENT', 'occurred_on' => '2026-12-03',
        ]);
    }

    /**
     * @return array<string, list<list<string>>>
     */
    private function ledgerTypesAndKeys(): array
    {
        $read = fn (string $table, string $type, string $key): array => DB::table($table)->orderBy('id')->get([$type, $key])
            ->map(fn (object $row): array => [$row->{$type}, $row->{$key}])->all();

        return [
            'transactions' => $read('treasury_transactions', 'source_type', 'idempotency_key'),
            'events' => $read('treasury_ledger_events', 'source_type', 'stream'),
            'postings' => $read('financiero_postings', 'postable_type', 'idempotency_key'),
        ];
    }
}
