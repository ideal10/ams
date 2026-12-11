<?php

namespace App\Http\Controllers;

use App\Mail\PrivacyPolicyCodeMail;
use App\Models\AdminUser;
use App\PolicyPublishCode;
use App\Site\Models\PrivacyPolicyVersion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Contacto → Política de datos: the version in force, the history of
 * published versions (each with how many contact messages accepted it) and
 * the draft. "Guardar borrador" only stores the text; "Publicar" turns it
 * into the next version, which the Site's policy page and contact form use
 * from then on, once the publisher accepts a declaration and enters a code
 * sent to their email (PolicyPublishCode). Published versions never change
 * (PrivacyPolicyVersion); the one in force can be withdrawn, confirmed the
 * same way, which leaves no policy in force and closes the contact form.
 */
class PrivacyPolicyController extends Controller
{
    public function index(Request $request): Response
    {
        $current = PrivacyPolicyVersion::current();
        $latest = PrivacyPolicyVersion::latest();
        $draft = PrivacyPolicyVersion::draft();

        $versions = PrivacyPolicyVersion::published()->withCount('contactMessages')->orderByDesc('number')->get();

        return Inertia::render('privacy-policy/Index', [
            'current' => $current?->lifetime(),
            'draft' => $draft ? [
                'updatedAt' => PrivacyPolicyVersion::localDate($draft->updated_at),
                'differs' => $draft->content !== $current?->content,
            ] : null,
            'versions' => $versions->map(fn (PrivacyPolicyVersion $version): array => [
                'id' => $version->id,
                ...$version->lifetime(),
                'accepted' => $version->contact_messages_count,
            ]),
            // The last version, when it was withdrawn and nothing replaced it yet.
            'withdrawn' => $latest?->isWithdrawn() ? $latest->lifetime() : null,
            // "Retirar": what is declared and the code to confirm it.
            'withdrawalDeclaration' => __(PrivacyPolicyVersion::WITHDRAWAL_DECLARATION),
            'hasEmail' => filled(static::user($request)->email),
            'pendingCode' => static::pendingCode($request, PolicyPublishCode::WITHDRAW),
        ]);
    }

    public function show(PrivacyPolicyVersion $version): Response
    {
        abort_unless($version->isPublished(), 404);

        return Inertia::render('privacy-policy/Show', [
            'version' => [
                ...$version->lifetime(),
                'html' => $version->html(),
                'accepted' => $version->contactMessages()->count(),
            ],
        ]);
    }

    public function edit(Request $request): Response
    {
        $draft = PrivacyPolicyVersion::draft();
        // The last version published, even if it was withdrawn: its text is
        // where a correction starts, so nothing has to be pasted again.
        $latest = PrivacyPolicyVersion::latest();

        return Inertia::render('privacy-policy/Edit', [
            // Without a draft, editing starts from the last version.
            'content' => $draft->content ?? $latest->content ?? '',
            'hasDraft' => $draft !== null,
            'draftUpdatedAt' => PrivacyPolicyVersion::localDate($draft?->updated_at),
            'baseNumber' => $latest?->number,
            'baseWithdrawn' => (bool) $latest?->isWithdrawn(),
            'nextNumber' => ($latest->number ?? 0) + 1,
            'datePlaceholder' => PrivacyPolicyVersion::DATE_PLACEHOLDER,
            'declaration' => __(PrivacyPolicyVersion::DECLARATION),
            'hasEmail' => filled(static::user($request)->email),
            'pendingCode' => static::pendingCode($request, PolicyPublishCode::PUBLISH),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->saveDraft($request);

        return to_route('admin.privacy-policy.edit')->with('admin.status', __('Borrador guardado. Aún no está publicado.'));
    }

    public function discard(): RedirectResponse
    {
        PrivacyPolicyVersion::draft()?->delete();

        return to_route('admin.privacy-policy.index')->with('admin.status', __('Borrador descartado.'));
    }

    /**
     * Sends the code that confirms publishing the text being edited (saved
     * as the draft first, so the code is bound to exactly that text).
     */
    public function sendCode(Request $request): RedirectResponse
    {
        $user = static::user($request);

        if (blank($user->email)) {
            throw ValidationException::withMessages([
                'code' => __('Para publicar necesitas un correo en tu cuenta, donde llega el código. Agrégalo en «Mi perfil» o pídeselo a un administrador.'),
            ]);
        }

        $draft = DB::transaction(function () use ($request): PrivacyPolicyVersion {
            $draft = $this->saveDraft($request);
            $this->ensurePublishable($draft);

            return $draft;
        });

        PolicyPublishCode::ensureCanResend($user);
        $code = PolicyPublishCode::issue($user, $draft->content);
        $this->mailCode($user, $code, (int) PrivacyPolicyVersion::published()->max('number') + 1, PolicyPublishCode::PUBLISH);

        return back();
    }

    /**
     * Publishes the draft once its publisher accepted the declaration and
     * entered the code sent to their email for this exact text.
     */
    public function publish(Request $request): RedirectResponse
    {
        $request->validate([
            'declaration' => ['accepted'],
            'code' => ['required', 'string'],
        ], [
            'declaration.accepted' => __('Debes aceptar la declaración para publicar.'),
            'code.required' => __('Escribe el código que te llegó al correo.'),
        ]);

        $user = static::user($request);

        $version = DB::transaction(function () use ($request, $user): PrivacyPolicyVersion {
            $draft = $this->saveDraft($request);
            $this->ensurePublishable($draft);

            $result = PolicyPublishCode::check($user, (string) preg_replace('/\D/', '', $request->string('code')->toString()), $draft->content);

            if (isset($result['error'])) {
                throw ValidationException::withMessages(['code' => $result['error']]);
            }

            return PrivacyPolicyVersion::publish($draft, $user, $result['email'], $request->ip());
        });

        return to_route('admin.privacy-policy.index')
            ->with('admin.status', __('Se publicó la versión :number. Desde ahora es la que se muestra y se acepta en el formulario.', ['number' => $version->number]));
    }

    /**
     * Sends the code that confirms withdrawing the version in force (bound
     * to that version: if another one is published meanwhile, it no longer
     * works).
     */
    public function sendWithdrawCode(Request $request): RedirectResponse
    {
        $user = static::user($request);
        $this->validateWithdrawal($request, withCode: false);
        $current = $this->currentOrFail();

        if (blank($user->email)) {
            throw ValidationException::withMessages([
                'code' => __('Para retirarla necesitas un correo en tu cuenta, donde llega el código. Agrégalo en «Mi perfil» o pídeselo a un administrador.'),
            ]);
        }

        PolicyPublishCode::ensureCanResend($user, PolicyPublishCode::WITHDRAW);
        $code = PolicyPublishCode::issue($user, 'version:'.$current->id, PolicyPublishCode::WITHDRAW);
        $this->mailCode($user, $code, (int) $current->number, PolicyPublishCode::WITHDRAW);

        return back();
    }

    /**
     * Withdraws the version in force once the person accepted the
     * declaration, gave a reason and entered the code sent to their email.
     * It is not deleted: it stays in the history, marked as withdrawn.
     */
    public function withdraw(Request $request): RedirectResponse
    {
        $data = $this->validateWithdrawal($request, withCode: true);
        $user = static::user($request);

        $version = DB::transaction(function () use ($request, $data, $user): PrivacyPolicyVersion {
            $current = $this->currentOrFail();

            $result = PolicyPublishCode::check($user, (string) preg_replace('/\D/', '', $data['code']), 'version:'.$current->id, PolicyPublishCode::WITHDRAW);

            if (isset($result['error'])) {
                throw ValidationException::withMessages(['code' => $result['error']]);
            }

            return $current->withdraw($user, trim($data['reason']), $result['email'], $request->ip());
        });

        return to_route('admin.privacy-policy.index')
            ->with('admin.status', __('Se retiró la versión :number. No hay política vigente y el formulario de contacto está cerrado hasta que se publique una nueva.', ['number' => $version->number]));
    }

    /**
     * @return array{reason: string, declaration: mixed, code?: string}
     */
    private function validateWithdrawal(Request $request, bool $withCode): array
    {
        return $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
            'declaration' => ['accepted'],
            ...($withCode ? ['code' => ['required', 'string']] : []),
        ], [
            'reason.required' => __('Escribe el motivo del retiro.'),
            'declaration.accepted' => __('Debes aceptar la declaración para retirarla.'),
            'code.required' => __('Escribe el código que te llegó al correo.'),
        ]);
    }

    private function currentOrFail(): PrivacyPolicyVersion
    {
        return PrivacyPolicyVersion::current() ?? throw ValidationException::withMessages([
            'code' => __('No hay una versión vigente que retirar.'),
        ]);
    }

    /** What any version needs before it can be published. */
    private function ensurePublishable(PrivacyPolicyVersion $draft): void
    {
        // The law asks for the date the policy takes effect (art. 13, Decreto 1377 de 2013).
        if (! PrivacyPolicyVersion::hasDatePlaceholder($draft->content)) {
            throw ValidationException::withMessages([
                'content' => __('Falta la fecha de vigencia: escribe :placeholder donde deba ir (al publicar se reemplaza por la fecha de publicación).', ['placeholder' => PrivacyPolicyVersion::DATE_PLACEHOLDER]),
            ]);
        }

        if ($draft->content === PrivacyPolicyVersion::current()?->content) {
            throw ValidationException::withMessages([
                'content' => __('El texto es igual al de la versión vigente: no hay nada nuevo que publicar.'),
            ]);
        }
    }

    private function saveDraft(Request $request): PrivacyPolicyVersion
    {
        $data = $request->validate(['content' => ['required', 'string', 'max:100000']]);

        $draft = PrivacyPolicyVersion::draft() ?? new PrivacyPolicyVersion;
        $draft->fill(['content' => str_replace("\r\n", "\n", $data['content'])])->save();

        return $draft;
    }

    /** Sends a confirmation code right away (not queued: the person is waiting). */
    private function mailCode(AdminUser $user, string $code, int $number, string $action): void
    {
        try {
            Mail::to($user)->locale($user->locale ?? config('app.locale'))
                ->send(new PrivacyPolicyCodeMail($user, $code, $number, $action));
        } catch (Throwable $e) {
            Log::warning('Privacy policy code mail failed', ['user_id' => $user->id, 'action' => $action, 'error' => $e->getMessage()]);

            throw ValidationException::withMessages([
                'code' => __('No se pudo enviar el correo con el código. Inténtalo de nuevo en unos minutos.'),
            ]);
        }
    }

    /**
     * A code already sent and still valid, so a reload doesn't lose it.
     *
     * @return array{email: string, expiresAt: string, resendIn: int}|null
     */
    private static function pendingCode(Request $request, string $action): ?array
    {
        $pending = PolicyPublishCode::pending(static::user($request), $action);

        return $pending ? [
            'email' => $pending['email'],
            'expiresAt' => now()->setTimestamp($pending['expires'])->setTimezone(config('app.user_timezone'))->format('H:i'),
            'resendIn' => $pending['resendIn'],
        ] : null;
    }

    private static function user(Request $request): AdminUser
    {
        /** @var AdminUser */
        return $request->user('admin');
    }
}
