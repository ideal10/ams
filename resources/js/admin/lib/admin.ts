import type { VisitOptions } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import type { InertiaForm } from '@inertiajs/vue3';

/**
 * Double-clicking an Admin table row opens that row's edit page. Ignored
 * when the double-click lands on a control inside the row (edit/delete
 * buttons, reorder arrows, the "active" toggle).
 */
export function openRow(event: MouseEvent, href: string): void {
    if ((event.target as Element | null)?.closest('a, button, form, input')) {
        return;
    }

    router.visit(href);
}

/**
 * Sends an Inertia form. A PUT/PATCH with files goes as a POST with
 * `_method` (PHP only reads multipart bodies on POST).
 */
export function send<TForm extends object>(form: InertiaForm<TForm>, method: 'post' | 'put' | 'patch', url: string, options: Partial<VisitOptions> = {}): void {
    if (method === 'post') {
        form.post(url, options);

        return;
    }

    form
        .transform((data: TForm) => ({ ...data, _method: method }))
        .post(url, { forceFormData: true, ...options });
}
