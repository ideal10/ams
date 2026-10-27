<?php

namespace Tests\Admin\Unit;

use App\Models\Tenant;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class TenantModelTest extends TestCase
{
    public function test_every_tenants_table_column_is_a_custom_column_so_none_is_written_into_data(): void
    {
        $columns = array_diff(Schema::getColumnListing('tenants'), ['data']);

        $this->assertSame([], array_values(array_diff($columns, Tenant::getCustomColumns())));
    }
}
