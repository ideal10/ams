<?php

namespace Database\Seeders;

use App\Models\AdminUser;
use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\Property;
use App\Office\Models\Treasury\PropertyTax\Concept;
use App\Office\Models\Treasury\PropertyTax\ConceptRate;
use App\Office\Models\Treasury\PropertyTax\EconomicDestination;
use App\Office\Models\Treasury\PropertyTax\Statute;
use App\Office\Models\Treasury\PropertyType;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\Uid\Ulid;

/**
 * Deterministic data for the Playwright visual-regression suite
 * (`tests/Visual/prepare.sh`). Fixed faker seed, sequential ULIDs, fixed tenant
 * id and domain, and the clock frozen by `VISUAL_FROZEN_NOW`, so rendered pages
 * never drift. The ids pages need are written to `tests/Visual/.fixtures.json`.
 */
class VisualSeeder extends Seeder
{
    public const FAKER_SEED = 20260615;

    public const TENANT_ID = 'visual';

    public function run(): void
    {
        fake()->seed(self::FAKER_SEED);

        $counter = 0;
        Str::createUlidsUsing(function () use (&$counter): Ulid {
            return Ulid::fromString(sprintf('01%024d', ++$counter));
        });

        // Every created row gets its own second, so lists ordered by created_at never tie.
        // The entity settings row (and its audit entry) that the tenant pipeline seeds
        // does not tick, so the rows after it keep the timestamps the baselines show.
        $base = Carbon::parse(config('app.visual_frozen_now'));
        $ticks = 0;
        Event::listen('eloquent.creating: *', function (string $event, array $payload) use ($base, &$ticks): void {
            $model = $payload[0] ?? null;

            if ($model instanceof EntitySetting || ($model instanceof Activity && $model->subject_type === 'entity_setting')) {
                return;
            }

            Carbon::setTestNow($base->copy()->addSeconds(++$ticks));
        });

        AdminUser::factory()->create(['name' => 'Admin', 'username' => 'admin']);

        $this->call(VisualSiteSeeder::class);

        $tenant = Tenant::factory()->create([
            'id' => self::TENANT_ID,
            'name' => 'Municipio de Demostración',
        ]);
        // Made right after the tenant, so the faker draws the letterhead values in the
        // same order as when they were tenant columns and the seeded data does not shift.
        $settings = EntitySetting::factory()->raw([
            'entity' => 'Secretaría de Hacienda',
            'department' => 'Departamento del Meta',
        ]);
        $tenant->domains()->create(['domain' => self::TENANT_ID]);

        $tenant->run(function () use ($tenant, $settings): void {
            // The tenant pipeline seeded the row; a query update adds no audit entry or tick.
            EntitySetting::query()->update($settings);

            $this->call(TenantSeeder::class);

            // The concept list orders by statute and rate year only; distinct years keep its rows from tying.
            ConceptRate::query()->orderBy('id')->get()->each(
                fn (ConceptRate $rate, int $index) => $rate->update(['applies_from_year' => 2025 + $index]),
            );

            $this->writeFixtures($tenant);
        });

        // After the tenant seeders, so its ULID does not shift theirs.
        $tenant->provisionEntity();

        Str::createUlidsNormally();
        Carbon::setTestNow($base);
    }

    private function writeFixtures(Tenant $tenant): void
    {
        $fixtures = [
            'tenant' => $tenant->getKey(),
            'property' => Property::query()->orderBy('id')->value('id'),
            'statute' => Statute::query()->orderBy('id')->value('id'),
            'concept' => Concept::query()->orderBy('id')->value('id'),
            'conceptRate' => ConceptRate::query()->orderBy('id')->value('id'),
            'propertyType' => PropertyType::query()->orderBy('id')->value('id'),
            'economicDestination' => EconomicDestination::query()->orderBy('id')->value('id'),
            'role' => 2,
        ];

        file_put_contents(
            base_path('tests/Visual/.fixtures.json'),
            json_encode($fixtures, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL,
        );
    }
}
