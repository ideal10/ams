<?php

namespace App\Http\Controllers;

use App\AdminActivity;
use App\Http\Controllers\Concerns\ReordersRecords;
use App\Http\Requests\StoreInterestLinkRequest;
use App\Http\Requests\UpdateInterestLinkRequest;
use App\Site\Models\InterestLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Contenido → Enlaces de interés: external links and downloadable files
 * (up to 200 MB) listed on the Site's "Enlaces de interés" page.
 */
class InterestLinkController extends Controller
{
    use ReordersRecords;

    public function index(): Response
    {
        return Inertia::render('interest-links/Index', [
            'links' => InterestLink::ordered()->get()->map(fn (InterestLink $link): array => [
                'id' => $link->id,
                'title' => $link->title,
                'isFile' => $link->isFile(),
                'active' => (bool) $link->active,
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('interest-links/Form', ['link' => null]);
    }

    public function store(StoreInterestLinkRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['title']);
        $data['active'] = $request->boolean('active', true);

        if ($request->input('link_type') === 'file') {
            $data['file'] = $request->file('file')->store('interest-links', 'public');
            $data['original_name'] = $request->file('file')->getClientOriginalName();
        } else {
            $data['url'] = $request->input('url');
        }

        InterestLink::create($data);

        return to_route('admin.interest-links.index')->with('admin.status', __('Enlace creado.'));
    }

    public function edit(InterestLink $interestLink): Response
    {
        $isFile = $interestLink->isFile();

        return Inertia::render('interest-links/Form', [
            'link' => [
                'id' => $interestLink->id,
                'title' => $interestLink->title,
                'url' => $isFile ? '' : $interestLink->url,
                'isFile' => $isFile,
                'active' => (bool) $interestLink->active,
                'fileName' => $isFile ? ($interestLink->original_name ?? basename($interestLink->file)) : null,
                // The download is a Site route, so there is none while the Site is dark.
                'downloadUrl' => $isFile && Route::has('site.interest-links.download') ? route('site.interest-links.download', $interestLink) : null,
            ],
        ]);
    }

    public function update(UpdateInterestLinkRequest $request, InterestLink $interestLink): RedirectResponse
    {
        $data = $request->safe()->only(['title']);
        $data['active'] = $request->boolean('active', true);

        if ($request->input('link_type') === 'file') {
            // Without a new upload the current file stays.
            if ($request->hasFile('file')) {
                $interestLink->deleteFile();
                $data['file'] = $request->file('file')->store('interest-links', 'public');
                $data['url'] = null;
                $data['original_name'] = $request->file('file')->getClientOriginalName();
            }
        } else {
            $interestLink->deleteFile();
            $data['url'] = $request->input('url');
            $data['file'] = null;
            $data['original_name'] = null;
        }

        $interestLink->update($data);

        return to_route('admin.interest-links.index')->with('admin.status', __('Enlace actualizado.'));
    }

    public function destroy(InterestLink $interestLink): RedirectResponse
    {
        $interestLink->deleteFile();
        $interestLink->delete();

        return to_route('admin.interest-links.index')->with('admin.status', __('Enlace eliminado.'));
    }

    public function toggle(InterestLink $interestLink): RedirectResponse
    {
        $interestLink->update(['active' => ! $interestLink->active]);

        return to_route('admin.interest-links.index');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $this->saveManualOrder($request, InterestLink::class);

        return to_route('admin.interest-links.index');
    }

    /** Orders every link by title (A–Z or Z–A), logged as one reorder. */
    public function sortByTitle(Request $request): RedirectResponse
    {
        $direction = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $ids = InterestLink::query()->orderByRaw("LOWER(title) {$direction}")->orderBy('id')->pluck('id');

        DB::transaction(function () use ($ids): void {
            foreach ($ids->values() as $position => $id) {
                InterestLink::query()->whereKey($id)->update(['order' => $position + 1]);
            }
        });

        AdminActivity::section('reordered', InterestLink::class, $direction === 'desc' ? 'Alfabético (Z–A)' : 'Alfabético (A–Z)', $request->user());

        return to_route('admin.interest-links.index')->with('admin.status', __('Enlaces ordenados alfabéticamente.'));
    }
}
