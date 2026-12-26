<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\UploadsEditorImages;
use App\Http\Requests\StorePublicationRequest;
use App\Http\Requests\UpdatePublicationRequest;
use App\Site\Models\Publication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Financiero › Publicaciones: the general publications every entity sees on
 * Financiero's home page (through the bridge), newest first. Whatever is saved
 * shows there within its dates: there are no drafts.
 */
class PublicationController extends Controller
{
    use UploadsEditorImages;

    public function index(): Response
    {
        return Inertia::render('publications/Index', [
            'publications' => Publication::latestFirst()->get()->map(fn (Publication $publication): array => [
                'id' => $publication->id,
                'title' => $publication->title,
                'startsOn' => $this->day($publication->starts_on),
                'endsOn' => $publication->ends_on ? $this->day($publication->ends_on) : null,
                'importance' => $publication->importance,
                'status' => $publication->status(),
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('publications/Form', [
            'publication' => null,
            'today' => Publication::today()->toDateString(),
        ]);
    }

    public function store(StorePublicationRequest $request): RedirectResponse
    {
        $data = $request->safe()->except('image');

        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')->store(Publication::COVER_DIRECTORY, 'public');
            $data['original_name'] = $request->file('image')->getClientOriginalName();
        }

        Publication::create($data);

        return to_route('admin.publications.index')->with('admin.status', __('Publicación creada.'));
    }

    public function edit(Publication $publication): Response
    {
        return Inertia::render('publications/Form', [
            'publication' => [
                ...$publication->only('id', 'title', 'content', 'link', 'importance'),
                'starts_on' => $publication->starts_on->toDateString(),
                'ends_on' => $publication->ends_on?->toDateString(),
                'imageUrl' => $publication->image ? '/storage/'.$publication->image : null,
                'fileName' => $publication->original_name ?? ($publication->image ? basename($publication->image) : null),
            ],
            'today' => Publication::today()->toDateString(),
        ]);
    }

    public function update(UpdatePublicationRequest $request, Publication $publication): RedirectResponse
    {
        $data = $request->safe()->except(['image', 'remove_image']);

        // A new cover replaces the old one; "Quitar imagen" just removes it.
        if ($request->hasFile('image') || $request->boolean('remove_image')) {
            $publication->deleteImageFile();
            $data['image'] = $request->hasFile('image') ? $request->file('image')->store(Publication::COVER_DIRECTORY, 'public') : null;
            $data['original_name'] = $request->hasFile('image') ? $request->file('image')->getClientOriginalName() : null;
        }

        $publication->update($data);

        return to_route('admin.publications.index')->with('admin.status', __('Publicación actualizada.'));
    }

    public function destroy(Publication $publication): RedirectResponse
    {
        $publication->deleteImageFile();
        $publication->delete();

        return to_route('admin.publications.index')->with('admin.status', __('Publicación eliminada.'));
    }

    /** "Insertar imagen" in the content editor. */
    public function uploadImage(Request $request): JsonResponse
    {
        return $this->storeEditorImage($request, Publication::class);
    }

    private function day(Carbon $date): string
    {
        return $date->translatedFormat('j M Y');
    }
}
