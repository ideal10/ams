<?php

namespace Tests\Admin\Feature;

use App\Enums\AdminCommandKind;
use App\Enums\AdminCommandRunStatus;
use App\Enums\TenantFeature;
use App\Jobs\RunAdminCommand;
use App\Models\AdminCommandRun;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\Tenant;
use App\Services\CommandRunner\AdminCommandRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

class AdminCommandRunTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['admin.command_runner.users' => []]);
        $this->admin = AdminUser::factory()->create(['username' => 'operator']);
        $this->actingAs($this->admin, 'admin');
    }

    public function test_the_runner_is_on_by_default_for_every_admin_user(): void
    {
        $this->get(route('admin.command-runs.index'))->assertOk();
        $this->get(route('admin.dashboard'))->assertInertia(fn ($page) => $page->where('adminNav.groups', fn ($groups): bool => $this->navLinksTo($groups, route('admin.command-runs.index'))));
    }

    /**
     * @param  iterable<array{items: list<array{href: string}>}>  $groups
     */
    private function navLinksTo(iterable $groups, string $href): bool
    {
        return collect($groups)->pluck('items')->flatten(1)->contains('href', $href);
    }

    public function test_the_runner_is_limited_to_the_listed_users(): void
    {
        config(['admin.command_runner.users' => ['someone-else']]);

        $this->get(route('admin.command-runs.index'))->assertNotFound();
        $this->get(route('admin.dashboard'))->assertInertia(fn ($page) => $page->where('adminNav.groups', fn ($groups): bool => ! $this->navLinksTo($groups, route('admin.command-runs.index'))));

        config(['admin.command_runner.users' => ['someone-else', 'operator']]);

        $this->get(route('admin.command-runs.index'))->assertOk();
    }

    public function test_guests_are_sent_to_the_login(): void
    {
        auth('admin')->logout();

        $this->get(route('admin.command-runs.index'))->assertRedirect();
    }

    public function test_the_index_lists_the_commands_and_the_history(): void
    {
        AdminCommandRun::create(['admin_user_id' => $this->admin->id, 'kind' => 'artisan', 'command' => 'about', 'status' => 'succeeded', 'exit_code' => 0]);

        $this->get(route('admin.command-runs.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('command-runs/Index', false)
                ->where('adminNav.groups', fn ($groups): bool => $this->navLinksTo($groups, route('admin.command-runs.index')))
                ->has('runs.data', 1)
                ->where('runs.data.0.summary', 'artisan about')
                ->where('commands', fn ($commands) => collect($commands)->contains('name', 'tenants:feature')
                    && ! collect($commands)->contains('name', 'tinker')
                    && ! collect($commands)->contains('name', 'queue:work')));
    }

    public function test_a_run_needs_the_users_password(): void
    {
        Process::fake();

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'password' => 'wrong'])
            ->assertSessionHasErrors('password');

        $this->assertSame(0, AdminCommandRun::count());
        Process::assertNothingRan();
    }

    public function test_an_artisan_command_runs_with_its_arguments_and_keeps_its_output(): void
    {
        Process::fake(['*' => Process::result(output: "done\n", exitCode: 0)]);

        $response = $this->post(route('admin.command-runs.store'), [
            'kind' => 'artisan',
            'command' => 'tenants:feature',
            'arguments' => 'tenant-settings --tenant="01 AB" --on',
            'password' => 'password',
        ]);

        $run = AdminCommandRun::sole();
        $response->assertRedirect(route('admin.command-runs.show', $run));

        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, 1) === [
            base_path('artisan'), 'tenants:feature', 'tenant-settings', '--tenant=01 AB', '--on', '--no-interaction',
        ] && $process->path === base_path());

        $this->assertSame(AdminCommandRunStatus::Succeeded, $run->status);
        $this->assertSame(0, $run->exit_code);
        $this->assertSame("done\n", $run->output);
        $this->assertSame($this->admin->id, $run->admin_user_id);
        $this->assertNotNull($run->finished_at);
    }

    public function test_a_failing_command_is_recorded_as_failed(): void
    {
        Process::fake(['*' => Process::result(errorOutput: 'boom', exitCode: 1)]);

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'password' => 'password']);

        $run = AdminCommandRun::sole();
        $this->assertSame(AdminCommandRunStatus::Failed, $run->status);
        $this->assertSame(1, $run->exit_code);
        $this->assertSame("boom\n", $run->output);
    }

    public function test_unknown_or_unavailable_commands_are_rejected(): void
    {
        Process::fake();

        foreach (['does-not-exist', 'tinker', 'queue:work'] as $command) {
            $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => $command, 'password' => 'password'])
                ->assertSessionHasErrors('command');
        }

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'arguments' => '"unclosed', 'password' => 'password'])
            ->assertSessionHasErrors('arguments');

        Process::assertNothingRan();
    }

    public function test_a_php_script_runs_on_standard_input_inside_the_chosen_tenant(): void
    {
        Process::fake(['*' => Process::result(output: '3')]);
        $tenantId = (string) Str::ulid();
        Tenant::withoutEvents(fn () => Tenant::create(['id' => $tenantId, 'name' => 'Script Tenant']));

        $this->post(route('admin.command-runs.store'), [
            'kind' => 'php',
            'code' => "<?php\necho App\\Models\\Tenant::count();",
            'tenant_id' => $tenantId,
            'password' => 'password',
        ])->assertSessionHasNoErrors();

        Process::assertRan(function (PendingProcess $process) use ($tenantId): bool {
            return count($process->command) === 1
                && str_contains($process->input, "require '".base_path('vendor/autoload.php')."';")
                && str_contains($process->input, "tenancy()->initialize(\\App\\Models\\Tenant::findOrFail('{$tenantId}'));")
                && str_contains($process->input, 'echo App\\Models\\Tenant::count();')
                && substr_count($process->input, '<?php') === 1;
        });

        $run = AdminCommandRun::sole();
        $this->assertSame("3\n", $run->output);
        $this->assertSame($tenantId, $run->tenant_id);
    }

    public function test_a_php_script_without_a_tenant_runs_centrally(): void
    {
        Process::fake();

        $this->post(route('admin.command-runs.store'), ['kind' => 'php', 'code' => 'echo 1;', 'password' => 'password'])
            ->assertSessionHasNoErrors();

        Process::assertRan(fn (PendingProcess $process): bool => ! str_contains($process->input, 'tenancy()->initialize'));
    }

    public function test_the_output_is_cut_at_the_limit(): void
    {
        config(['admin.command_runner.max_output_bytes' => 10]);
        Process::fake(['*' => Process::result(output: str_repeat('x', 50))]);

        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'about', 'password' => 'password']);

        $this->assertStringStartsWith(str_repeat('x', 10)."\n[runner] Output cut", AdminCommandRun::sole()->output);
    }

    public function test_the_show_page_carries_the_output(): void
    {
        $run = AdminCommandRun::create(['admin_user_id' => $this->admin->id, 'kind' => 'php', 'code' => 'echo 1;', 'status' => 'running', 'output' => 'partial']);

        $this->get(route('admin.command-runs.show', $run))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('command-runs/Show', false)
                ->where('run.output', 'partial')
                ->where('run.finished', false));
    }

    public function test_the_arguments_are_split_like_a_shell_without_running_one(): void
    {
        $runner = app(AdminCommandRunner::class);

        $this->assertSame(['a', 'b c', 'd"e', '--x=1 2', '$(rm)', ';', '|'], $runner->tokenize(' a  "b c" "d\\"e" --x=\'1 2\' $(rm) ; | '));
        $this->assertSame([], $runner->tokenize('   '));
        $this->assertSame([''], $runner->tokenize('""'));

        $this->expectException(InvalidArgumentException::class);
        $runner->tokenize("'open");
    }

    public function test_real_processes_run_an_artisan_command_and_a_php_script(): void
    {
        $this->post(route('admin.command-runs.store'), ['kind' => 'artisan', 'command' => 'list', 'arguments' => '--raw tenants', 'password' => 'password']);
        $artisan = AdminCommandRun::latest('id')->first();

        $this->assertSame(AdminCommandRunStatus::Succeeded, $artisan->status, (string) $artisan->output);
        $this->assertStringContainsString('tenants:feature', $artisan->output);

        $this->post(route('admin.command-runs.store'), ['kind' => 'php', 'code' => "<?php
echo config('app.name') !== null ? 'booted' : 'not booted';", 'password' => 'password']);
        $php = AdminCommandRun::latest('id')->first();

        $this->assertSame(AdminCommandRunStatus::Succeeded, $php->status, (string) $php->output);
        $this->assertSame('booted', $php->output);
    }

    public function test_script_lines_skip_blanks_and_comments_and_drop_the_artisan_prefix(): void
    {
        $script = "# turn the settings on\r\n\n  about  \nphp artisan tenants:feature tenant-settings --tenant=\"01 AB\" --on\n   # indented comment\nartisan list --raw\n";

        $this->assertSame([
            ['line' => 3, 'text' => 'about', 'command' => 'about', 'arguments' => ''],
            ['line' => 4, 'text' => 'tenants:feature tenant-settings --tenant="01 AB" --on', 'command' => 'tenants:feature', 'arguments' => 'tenant-settings --tenant="01 AB" --on'],
            ['line' => 6, 'text' => 'list --raw', 'command' => 'list', 'arguments' => '--raw'],
        ], app(AdminCommandRunner::class)->scriptLines($script));
    }

    public function test_a_script_is_checked_line_by_line_before_it_runs(): void
    {
        Process::fake();

        $this->post(route('admin.command-runs.store'), [
            'kind' => 'script',
            'script' => "about\n\n# comment\nnope:nothing\nlist \"open\ntinker",
            'password' => 'password',
        ])->assertSessionHasErrors('script');

        $this->assertSame([
            'Línea 4: comando desconocido o no disponible «nope:nothing»',
            'Línea 5: comillas sin cerrar en los argumentos',
            'Línea 6: comando desconocido o no disponible «tinker»',
        ], session('errors')->get('script'));
        // Each line's own key, for the editor to mark it.
        $this->assertSame(['comando desconocido o no disponible «nope:nothing»'], session('errors')->get('script.4'));
        $this->assertSame(['comillas sin cerrar en los argumentos'], session('errors')->get('script.5'));
        $this->assertSame(['comando desconocido o no disponible «tinker»'], session('errors')->get('script.6'));

        $this->post(route('admin.command-runs.store'), ['kind' => 'script', 'script' => "# nothing\n\n", 'password' => 'password'])
            ->assertSessionHasErrors(['script' => 'El script no tiene comandos.']);

        $this->post(route('admin.command-runs.store'), ['kind' => 'script', 'password' => 'password'])
            ->assertSessionHasErrors('script');

        $this->assertSame(0, AdminCommandRun::count());
        Process::assertNothingRan();
    }

    public function test_storing_a_script_queues_one_run(): void
    {
        Queue::fake();

        $this->post(route('admin.command-runs.store'), [
            'kind' => 'script',
            'script' => "about\nlist --raw",
            'password' => 'password',
        ])->assertRedirect();

        $run = AdminCommandRun::sole();
        $this->assertSame(AdminCommandKind::Script, $run->kind);
        $this->assertSame("about\nlist --raw", $run->code);
        $this->assertNull($run->command);
        $this->assertSame(AdminCommandRunStatus::Queued, $run->status);
        $this->assertSame('artisan about +1', $run->summary());
        Queue::assertPushed(RunAdminCommand::class, 1);
    }

    public function test_a_script_runs_every_line_in_order_in_one_run(): void
    {
        Process::fake(['*' => Process::result(output: 'ok')]);

        $this->post(route('admin.command-runs.store'), [
            'kind' => 'script',
            'script' => "# enable\nabout\nphp artisan tenants:feature tenant-settings --tenant=\"01 AB\" --on",
            'password' => 'password',
        ])->assertSessionHasNoErrors();

        $run = AdminCommandRun::sole();
        $this->assertSame(AdminCommandRunStatus::Succeeded, $run->status);
        $this->assertSame(0, $run->exit_code);
        $this->assertSame(
            "\$ artisan about\nok\n\n\$ artisan tenants:feature tenant-settings --tenant=\"01 AB\" --on\nok\n",
            $run->output,
        );

        Process::assertRanTimes(fn (): bool => true, 2);
        Process::assertRan(fn (PendingProcess $process): bool => array_slice($process->command, 1) === [
            base_path('artisan'), 'tenants:feature', 'tenant-settings', '--tenant=01 AB', '--on', '--no-interaction',
        ]);
    }

    public function test_a_script_stops_at_the_first_failing_line(): void
    {
        Process::fake([
            '*list*' => Process::result(errorOutput: 'broken', exitCode: 3),
            '*' => Process::result(output: 'ok'),
        ]);

        $this->post(route('admin.command-runs.store'), [
            'kind' => 'script',
            'script' => "about\nlist --raw\n\nabout\ntenants:feature",
            'password' => 'password',
        ])->assertSessionHasNoErrors();

        $run = AdminCommandRun::sole();
        $this->assertSame(AdminCommandRunStatus::Failed, $run->status);
        $this->assertSame(3, $run->exit_code);
        $this->assertSame(
            "\$ artisan about\nok\n\n\$ artisan list --raw\nbroken\n[runner] Stopped at line 2 (exit code 3); 2 remaining lines skipped.",
            $run->output,
        );
        Process::assertRanTimes(fn (): bool => true, 2);
        Process::assertDidntRun(fn (PendingProcess $process): bool => in_array('tenants:feature', $process->command, true));
    }

    public function test_a_script_that_runs_out_of_time_stops(): void
    {
        config(['admin.command_runner.timeout' => 0]);
        Process::fake();

        $this->post(route('admin.command-runs.store'), ['kind' => 'script', 'script' => "about\nlist", 'password' => 'password']);

        $run = AdminCommandRun::sole();
        $this->assertSame(AdminCommandRunStatus::Failed, $run->status);
        $this->assertNull($run->exit_code);
        $this->assertStringContainsString('[runner] The script ran out of time', $run->output);
        $this->assertStringEndsWith('[runner] Stopped at line 1; 1 remaining line skipped.', $run->output);
        Process::assertNothingRan();
    }

    public function test_command_help_describes_arguments_and_options_without_the_global_ones(): void
    {
        $help = collect(app(AdminCommandRunner::class)->commandHelp())->keyBy('name');

        $this->assertFalse($help->has('tinker'));

        $feature = $help->get('tenants:feature');
        $this->assertSame('List or switch the features each tenant has turned on', $feature['description']);
        $this->assertSame([[
            'name' => 'feature',
            'description' => 'The feature to switch (omit to list every feature)',
            'required' => false,
            'is_array' => false,
            'default' => null,
        ]], $feature['arguments']);

        $options = collect($feature['options'])->keyBy('name');
        $this->assertSame(['tenant', 'on', 'off'], $options->keys()->all());
        $this->assertTrue($options['tenant']['accepts_value']);
        $this->assertTrue($options['tenant']['is_array']);
        $this->assertFalse($options['on']['accepts_value']);
        $this->assertNull($options['on']['shortcut']);

        $everyOption = $help->pluck('options')->flatten(1)->pluck('name');
        foreach (['help', 'quiet', 'verbose', 'version', 'ansi', 'no-ansi', 'no-interaction', 'env'] as $global) {
            $this->assertNotContains($global, $everyOption);
        }
    }

    public function test_the_index_carries_what_the_script_editor_needs(): void
    {
        $tenantId = (string) Str::ulid();
        Tenant::withoutEvents(fn () => Tenant::create(['id' => $tenantId, 'name' => 'Script Tenant']));
        Entity::factory()->create(['tenant_id' => $tenantId, 'name' => 'Alcaldía de Prueba', 'slug' => 'prueba']);
        $run = AdminCommandRun::create(['admin_user_id' => $this->admin->id, 'kind' => 'script', 'code' => "about\nlist", 'status' => 'failed']);

        $this->get(route('admin.command-runs.index', ['rerun' => $run->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('runs.data.0.summary', 'artisan about +1')
                ->where('help', fn ($help) => collect($help)->contains('name', 'tenants:feature'))
                ->where('tenants', fn ($tenants) => collect($tenants)->contains('id', $tenantId))
                ->where('entities', fn ($entities) => collect($entities)->contains(fn ($entity) => $entity['slug'] === 'prueba'
                    && $entity['name'] === 'Alcaldía de Prueba'
                    && $entity['tenant_id'] === $tenantId))
                ->where('features', fn ($features) => collect($features)->contains(fn ($feature) => $feature['value'] === TenantFeature::TenantSettings->value
                    && $feature['label'] === TenantFeature::TenantSettings->label()))
                ->where('rerun.kind', 'script')
                ->where('rerun.script', "about\nlist"));
    }

    public function test_the_index_can_start_a_script_for_a_tenant(): void
    {
        $tenantId = (string) Str::ulid();
        Tenant::withoutEvents(fn () => Tenant::create(['id' => $tenantId, 'name' => 'Script Tenant']));

        $this->get(route('admin.command-runs.index', ['tenant' => $tenantId]))
            ->assertInertia(fn ($page) => $page->where('tenant', ['id' => $tenantId, 'name' => 'Script Tenant']));

        $this->get(route('admin.command-runs.index', ['tenant' => 'nope']))
            ->assertInertia(fn ($page) => $page->where('tenant', null));
        $this->get(route('admin.command-runs.index'))
            ->assertInertia(fn ($page) => $page->where('tenant', null));
    }
}
