<?php

namespace App\Site\Support;

/**
 * Layout of the home hero diagram (resources/js/site/components/IntegrationDiagram.vue)
 * for the number of components managed from the admin panel:
 *
 *   - 3–8:  full ring nodes (icon + name). Above 6 the nodes shrink to icons
 *           on phones, where the ring is too small for the names.
 *   - 9–16: compact ring of icon-only nodes; the name shows on hover/focus.
 *   - otherwise (fewer than 3 or more than 16): a plain list, since the
 *           ring looks empty or crowded.
 *
 * The floating status chips only fit next to a ring of up to 6 nodes.
 */
class IntegrationDiagram
{
    /**
     * @return array{mode: 'ring'|'compact'|'list', iconsOnPhones: bool, chips: bool}
     */
    public static function layout(int $count): array
    {
        $mode = match (true) {
            $count < 3, $count > 16 => 'list',
            $count > 8 => 'compact',
            default => 'ring',
        };

        return [
            'mode' => $mode,
            'iconsOnPhones' => $mode === 'ring' && $count > 6,
            'chips' => $mode !== 'list' && $count <= 6,
        ];
    }
}
