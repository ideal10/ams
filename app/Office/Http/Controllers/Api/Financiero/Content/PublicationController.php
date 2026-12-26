<?php

namespace App\Office\Http\Controllers\Api\Financiero\Content;

use App\Http\Controllers\Controller;
use App\Site\Models\Publication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The general publications Ideal 10 writes in the Admin for the home page of
 * every Financiero. They are central content, the same for every entity.
 * Only the active ones are served: within their dates today.
 */
class PublicationController extends Controller
{
    /** The active publications, newest first. */
    public function index(Request $request): JsonResponse
    {
        $request->user()->tokenCan('content:read') || abort(403);

        return response()->json([
            'data' => Publication::active()->latestFirst()->get()->map(fn (Publication $publication): array => $this->publication($publication)),
        ]);
    }

    /** One active publication; 404 for any other. */
    public function show(Request $request, int $id): JsonResponse
    {
        $request->user()->tokenCan('content:read') || abort(403);

        return response()->json(['data' => $this->publication(Publication::active()->findOrFail($id))]);
    }

    /**
     * @return array{id: int, title: string, date: string, endsOn: string|null, importance: string, imageUrl: string|null, html: string, link: string|null}
     */
    private function publication(Publication $publication): array
    {
        return [
            'id' => $publication->id,
            'title' => $publication->title,
            'date' => $publication->starts_on->toDateString(),
            'endsOn' => $publication->ends_on?->toDateString(),
            'importance' => $publication->importance,
            'imageUrl' => $publication->imageUrl(),
            'html' => $publication->contentHtml(),
            'link' => $publication->link,
        ];
    }
}
