<?php

namespace App\Mail;

use App\Site\Models\SupportPhone;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;

/**
 * A mail with the Site's look (resources/views/mail/layout.blade.php): logo,
 * white card on a mint wash, emerald footer with the support phones.
 */
abstract class BrandedMail extends Mailable
{
    /**
     * What the layout needs, merged into each mail's own view data.
     *
     * @return array{siteUrl: string, phones: Collection<int, array<string, mixed>>}
     */
    protected function brandData(): array
    {
        return [
            'siteUrl' => route('site.home'),
            // Same as the Site's footer: who to call if something fails.
            'phones' => SupportPhone::active()->ordered()->get()->map->publicData(),
        ];
    }
}
