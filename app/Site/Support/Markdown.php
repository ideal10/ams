<?php

namespace App\Site\Support;

use Illuminate\Support\Str;

/**
 * Markdown → HTML for content written in the Admin (product modules, the data
 * policy). Raw HTML is stripped and unsafe links dropped, so the result can go
 * into v-html.
 */
class Markdown
{
    public static function render(?string $markdown): string
    {
        return Str::markdown((string) $markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }

    /**
     * Gives each <h2> of rendered HTML an id and lists them, for a table of
     * contents linking to each section (the data policy page).
     *
     * @return array{html: string, toc: list<array{id: string, title: string}>}
     */
    public static function withSectionAnchors(string $html): array
    {
        $toc = [];

        $html = preg_replace_callback('~<h2>(.*?)</h2>~s', function (array $match) use (&$toc): string {
            $title = html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5);
            $base = Str::slug($title) ?: 'seccion';
            $id = $base;

            for ($i = 2; in_array($id, array_column($toc, 'id'), true); $i++) {
                $id = "{$base}-{$i}";
            }

            $toc[] = ['id' => $id, 'title' => $title];

            return '<h2 id="'.$id.'">'.$match[1].'</h2>';
        }, $html);

        return ['html' => $html, 'toc' => $toc];
    }
}
