<?php

namespace App\Console\Commands;

use App\Site\Models\HelpArticle;
use App\Site\Models\ProductModule;
use App\Site\Models\Publication;
use Illuminate\Console\Command;

/**
 * Deletes the images uploaded from the Markdown editor ("Insertar imagen")
 * that no record uses, e.g. inserted in a form that was never saved. Each
 * upload also runs it for its own section.
 */
class PruneEditorImages extends Command
{
    /** The models with editor images (App\Site\Models\Concerns\HasEditorImages). */
    private const MODELS = [ProductModule::class, HelpArticle::class, Publication::class];

    protected $signature = 'site:prune-editor-images {--hours=24 : Only images older than this}';

    protected $description = 'Delete images uploaded from the Markdown editor that no record uses';

    public function handle(): int
    {
        $deleted = 0;

        foreach (self::MODELS as $model) {
            $deleted += $model::pruneUnusedImages((int) $this->option('hours'));
        }

        $this->components->info("Unused images deleted: {$deleted}");

        return self::SUCCESS;
    }
}
