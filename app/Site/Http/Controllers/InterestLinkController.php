<?php

namespace App\Site\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Site\Models\InterestLink;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InterestLinkController extends Controller
{
    public function index(): Response
    {
        $links = InterestLink::active()->ordered()->get();

        return Inertia::render('InterestLinks', [
            'portals' => $links->reject(fn (InterestLink $link): bool => $link->isFile())
                ->map(fn (InterestLink $link): array => [
                    'id' => $link->id,
                    'title' => $link->title,
                    'url' => $link->url,
                    'domain' => $link->domain(),
                ])->values(),
            'files' => $links->filter(fn (InterestLink $link): bool => $link->isFile())
                ->map(fn (InterestLink $link): array => [
                    'id' => $link->id,
                    'title' => $link->title,
                    'url' => route('site.interest-links.download', $link),
                ])->values(),
        ]);
    }

    public function download(InterestLink $interestLink): StreamedResponse
    {
        abort_unless($interestLink->active && $interestLink->isFile(), 404);

        $disk = Storage::disk('public');

        abort_unless($disk->exists($interestLink->file), 404);

        return $disk->download($interestLink->file, $interestLink->original_name ?? basename($interestLink->file));
    }
}
