<?php

namespace App\Http\Controllers\Concerns;

use App\Site\Models\Concerns\HasEditorImages;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Insertar imagen" in the Markdown editor (MarkdownEditor.vue): stores the
 * image on the public disk, in the model's IMAGE_DIRECTORY (see
 * HasEditorImages), and returns the Markdown to insert. Not SVG: an SVG can
 * carry scripts.
 */
trait UploadsEditorImages
{
    /**
     * @param  class-string<Model>  $model  a model using {@see HasEditorImages}
     */
    protected function storeEditorImage(Request $request, string $model): JsonResponse
    {
        $request->validate(
            ['image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048']],
            [
                'image.mimes' => __('La imagen debe ser JPG, PNG o WEBP.'),
                'image.max' => __('La imagen no puede pesar más de 2 MB.'),
            ],
        );

        $file = $request->file('image');
        // A relative URL, so the content works on every host it is served on.
        $url = '/storage/'.$file->store($model::IMAGE_DIRECTORY, 'public');

        // Each upload also tidies up images uploaded earlier but never saved
        // into a record (the scheduled prune does it daily too).
        $model::pruneUnusedImages();

        return response()->json([
            'url' => $url,
            'markdown' => '!['.$this->imageAltText($file->getClientOriginalName()).']('.$url.')',
        ]);
    }

    /**
     * Alt text for an inserted image, from its file name:
     * "tabla_presupuesto-2024.png" → "tabla presupuesto 2024".
     */
    private function imageAltText(string $fileName): string
    {
        $name = pathinfo($fileName, PATHINFO_FILENAME);
        $name = preg_replace('/[\[\]()]+/', '', $name);
        $name = trim((string) preg_replace('/[\s_-]+/u', ' ', (string) $name));

        return $name !== '' ? $name : __('Descripción de la imagen');
    }
}
