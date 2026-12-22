<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Creates a tenant from a slug, for local development and staging: the slug
 * is the tenant id and its subdomain (<slug>.APP_DOMAIN), and the rest of the
 * required data gets placeholders. Like Admin, it gives the tenant its entity
 * (active, Office and Counter on). Creating the tenant provisions and
 * migrates its database; seed it afterwards with `tenants:seed`.
 */
class CreateTenant extends Command
{
    protected $signature = 'tenants:create
        {slug : Tenant id and subdomain (lowercase letters, digits and dashes)}
        {--name= : Display name (default: "Entidad de Prueba <Slug>")}';

    protected $description = 'Create a tenant (and its database) from a slug, with placeholder data';

    public function handle(): int
    {
        $slug = (string) $this->argument('slug');

        $validator = Validator::make(['slug' => $slug], [
            'slug' => ['required', 'max:63', 'regex:/^[a-z0-9]([a-z0-9-]*[a-z0-9])?$/', 'unique:tenants,id', 'unique:domains,domain'],
        ], [
            'slug.regex' => 'The slug may only contain lowercase letters, digits and inner dashes.',
            'slug.unique' => "A tenant or domain named [{$slug}] already exists.",
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('slug'));

            return self::FAILURE;
        }

        $name = $this->option('name') ?: 'Entidad de Prueba '.Str::headline($slug);

        $tenant = Tenant::create([
            'id' => $slug,
            'name' => $name,
            'entity' => $name,
            'department' => 'Departamento de Prueba',
            'identification_type' => 'NIT',
            'identification_number' => $this->placeholderNit($slug),
        ]);
        $tenant->createDomain(['domain' => $slug]);
        $tenant->provisionEntity();

        $this->info("Tenant [{$slug}] created: {$name}, NIT {$tenant->identification_number}.");

        return self::SUCCESS;
    }

    /**
     * A NIT-shaped placeholder (9 digits, dash, check digit) derived from the
     * slug, so re-creating the same slug gives the same number.
     */
    private function placeholderNit(string $slug): string
    {
        $digits = str_pad((string) (crc32($slug) % 100_000_000), 8, '0', STR_PAD_LEFT);

        return '9'.$digits.'-'.(array_sum(str_split($digits)) % 10);
    }
}
