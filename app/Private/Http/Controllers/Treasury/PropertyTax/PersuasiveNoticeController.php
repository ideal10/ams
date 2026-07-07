<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Exceptions\Treasury\PropertyTaxCalculationException;
use App\Private\Exceptions\Treasury\PropertyTaxInvalidNoticeYearsException;
use App\Private\Models\Treasury\Property;
use App\Private\Models\Treasury\PropertyTax\PersuasiveNotice;
use App\Private\Services\Financiero\Treasury\FinancieroTreasuryParameters;
use App\Private\Services\Treasury\PropertyTaxCalculationService;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Shared\Html;
use Spatie\LaravelPdf\Facades\Pdf;

class PersuasiveNoticeController extends Controller
{
    protected const INERTIA_PREFIX = 'treasury/properties/persuasive-notices';

    protected const ROUTE_PREFIX = 'private.treasury.properties.persuasive_notices';

    public function __construct(
        protected PropertyTaxCalculationService $taxService,
        protected PropertyTaxDocumentGenerationService $documentService,
        protected FinancieroTreasuryParameters $financieroParameters,
    ) {}

    public function index(?Property $property = null): Response
    {
        if ($property) {
            $notices = $property->persuasiveNotices()
                ->withTrashed()
                ->orderByDesc('consecutive')
                ->paginate(15)
                ->withQueryString();

            return Inertia::render(static::INERTIA_PREFIX.'/Index', [
                'property' => $property,
                'notices' => $notices,
            ]);
        }

        $notices = PersuasiveNotice::query()
            ->with('property')
            ->withTrashed()
            ->orderByDesc('consecutive')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('treasury/persuasive-notices/Index', [
            'notices' => $notices,
        ]);
    }

    public function create(Property $property): Response|RedirectResponse
    {
        try {
            $assessments = collect($this->taxService->calculate($property));
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => 'No se pudo calcular la liquidación. ('.$e->getMessage().')']);
        }

        return Inertia::render(static::INERTIA_PREFIX.'/Create', [
            'property' => $property,
            'assessments' => $assessments->map(fn ($assessment) => [
                'fiscal_year' => $assessment->fiscal_year,
                'total_value' => $assessment->total_value,
                'total_interest' => $assessment->total_interest,
                'total' => $assessment->total,
            ])->values(),
        ]);
    }

    public function store(Request $request, Property $property): RedirectResponse
    {
        $validated = $request->validate([
            'years' => 'required|array|min:1',
            'years.*' => 'integer|min:2000|max:2100',
            'notice_date' => 'required|date',
        ]);

        try {
            $notice = $this->documentService->generateAndPersistPersuasiveNoticeForProperty(
                property: $property,
                filter_years: array_map('intval', $validated['years']),
                notice_date: Carbon::parse($validated['notice_date']),
            );
        } catch (PropertyTaxInvalidNoticeYearsException) {
            return back()->withErrors(['error' => 'Las vigencias de la factura persuasiva deben ser consecutivas y comenzar en la vigencia más reciente con deuda; la deuda más antigua se resume como "Años anteriores".']);
        } catch (PropertyTaxCalculationException $e) {
            return back()->withErrors(['error' => 'No se pudo generar la factura persuasiva. ('.$e->getMessage().')']);
        }

        return redirect()->route(static::ROUTE_PREFIX.'.show', [$property, $notice]);
    }

    public function show(Property $property, PersuasiveNotice $persuasiveNotice): Response
    {
        $persuasiveNotice->load('assessments.details');

        return Inertia::render(static::INERTIA_PREFIX.'/Show', [
            'property' => $property,
            'notice' => $persuasiveNotice,
        ]);
    }

    public function download(Property $property, PersuasiveNotice $persuasiveNotice, Request $request): HttpResponse
    {
        return Pdf::view('pdf.treasury.property-tax.PersuasiveNotice', $this->viewData($property, $persuasiveNotice))
            ->driver('dompdf')
            ->name("factura-persuasiva-{$persuasiveNotice->consecutive}.pdf")
            ->toResponse($request);
    }

    public function word(Property $property, PersuasiveNotice $persuasiveNotice): HttpResponse
    {
        $html = view(
            'pdf.treasury.property-tax.PersuasiveNotice',
            $this->viewData($property, $persuasiveNotice) + ['is_word' => true],
        )->render();

        // <body> content only: PhpWord's HTML reader rejects head/style markup.
        $body = preg_match('/<body[^>]*>(.*)<\/body>/s', $html, $matches) ? $matches[1] : $html;

        // The reader parses via DOMDocument::loadXML, so void elements must be self-closed.
        $body = preg_replace('/<(br|hr|img)((?:[^>"\']|"[^"]*"|\'[^\']*\')*?)\s*\/?>/i', '<$1$2/>', $body);

        $document = new PhpWord;
        $section = $document->addSection();
        Html::addHtml($section, $body, fullHTML: false, preserveWhiteSpace: false);

        $temporary = tempnam(sys_get_temp_dir(), 'notice');
        IOFactory::createWriter($document, 'Word2007')->save($temporary);
        $contents = file_get_contents($temporary);
        unlink($temporary);

        return response($contents)
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document')
            ->header(
                'Content-Disposition',
                'attachment; filename="factura-persuasiva-'.$persuasiveNotice->consecutive.'.docx"',
            );
    }

    public function trashedToggle(Property $property, PersuasiveNotice $persuasiveNotice): RedirectResponse
    {
        if ($persuasiveNotice->trashed()) {
            $persuasiveNotice->restore();
        } else {
            $persuasiveNotice->delete();
        }

        return back();
    }

    public function destroy(Property $property, PersuasiveNotice $persuasiveNotice): RedirectResponse
    {
        $persuasiveNotice->forceDelete();

        return redirect()->route(static::ROUTE_PREFIX.'.index', $property);
    }

    /**
     * @return array{notice: PersuasiveNotice, property: Property, latest_record: mixed, main_owner: mixed, owners: mixed, financiero: array{art_predial: string|null, art_notificacion: string|null, treasurer_name: string|null}}
     */
    protected function viewData(Property $property, PersuasiveNotice $persuasiveNotice): array
    {
        $persuasiveNotice->load('assessments.details.rate', 'assessments.record');

        $latestOwnerYear = $property->owners()->max('fiscal_year');

        return [
            'notice' => $persuasiveNotice,
            'property' => $property,
            'latest_record' => $property->records()->latest()->first(),
            'main_owner' => $property->owners()->main()->latest()->first(),
            'owners' => $property->owners()->where('fiscal_year', $latestOwnerYear)->orderBy('order')->get(),
            'financiero' => $this->financieroParameters->get(),
        ];
    }
}
