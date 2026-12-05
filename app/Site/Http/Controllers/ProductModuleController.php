<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Site\Models\ProductModule;
use Inertia\Inertia;
use Inertia\Response;

class ProductModuleController extends Controller
{
    public function show(ProductModule $productModule): Response
    {
        $productModules = ProductModule::ordered()->get();
        $position = $productModules->search(fn (ProductModule $module): bool => $module->is($productModule)) + 1;

        return Inertia::render('ProductModules/Show', [
            'current' => $productModule->publicData(),
            'position' => $position,
            'productModules' => $productModules->map->publicData(),
            // The Markdown, rendered and sanitized on the server.
            'renderedContent' => ProductModule::renderMarkdown($productModule->content),
        ]);
    }
}
