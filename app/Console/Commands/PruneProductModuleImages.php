<?php

namespace App\Console\Commands;

use App\Site\Models\ProductModule;
use Illuminate\Console\Command;

/**
 * Deletes the content images uploaded from the product-module editor
 * ("Insertar imagen") that no product module uses, e.g. inserted in a form
 * that was never saved. Each upload also runs it.
 */
class PruneProductModuleImages extends Command
{
    protected $signature = 'site:prune-product-module-images {--hours=24 : Only images older than this}';

    protected $description = 'Delete product-module content images that no product module uses';

    public function handle(): int
    {
        $deleted = ProductModule::pruneUnusedImages((int) $this->option('hours'));

        $this->components->info("Unused images deleted: {$deleted}");

        return self::SUCCESS;
    }
}
