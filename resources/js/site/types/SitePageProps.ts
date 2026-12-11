import type { SharedPageProps } from '@/shared/types/SharedPageProps';

/** A support phone as the Site shows it (App\Site\Models\SupportPhone::publicData). */
export interface SitePhone {
    id: number;
    href: string;
    number: string;
    label: string;
    isWhatsapp: boolean;
}

/** A product module ("componente") as the Site shows it (ProductModule::publicData). */
export interface SiteProductModule {
    slug: string;
    name: string;
    shortName: string;
    body: string | null;
    wide: boolean;
    iconSvg: string;
}

export interface SiteClient {
    id: number;
    name: string;
    img: string | null;
}

/** Home hero diagram layout (App\Site\Support\IntegrationDiagram). */
export interface DiagramLayout {
    mode: 'ring' | 'compact' | 'list';
    iconsOnPhones: boolean;
    chips: boolean;
}

/** Props shared with every Site page (App\Site\Http\Middleware\HandleInertiaRequests). */
export interface SitePageProps extends SharedPageProps {
    location: string;
    origin: string;
    supportPhones: SitePhone[];
    /** A data policy is in force: the footer links to it. */
    hasPrivacyPolicy: boolean;
}

/** One section of the data policy page's index (App\Site\Support\Markdown::withSectionAnchors). */
export interface PolicySection {
    id: string;
    title: string;
}
