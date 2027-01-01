<?php

namespace App;

use App\Models\AdminUser;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Spatie\Activitylog\Models\Activity;

/**
 * The central audit log as the Admin shows it (Sistema → Auditoría; ported
 * from ideal-10.com's `AuditLog`): the actions and sections it names, and
 * the activities for actions on a whole section, which no model event sees
 * (reordering a list).
 *
 * The labels are Spanish and double as translation keys: they are
 * translated when shown.
 */
class AdminActivity
{
    public const EVENTS = [
        'created' => 'Creó',
        'updated' => 'Editó',
        'deleted' => 'Eliminó',
        'published' => 'Publicó',
        'withdrawn' => 'Retiró',
        'reordered' => 'Reordenó',
        'login' => 'Inició sesión',
        'logout' => 'Cerró sesión',
        'login_failed' => 'Intento de acceso fallido',
        'support_entry' => 'Entró soporte a Financiero',
        'support_granted' => 'Creó la cuenta de soporte',
        'support_link_sent' => 'Envió el enlace de la cuenta de soporte',
        'support_revoked' => 'Retiró la cuenta de soporte',
        'access_unlinked' => 'Deshizo un vínculo de Financiero',
        'access_refused' => 'Rechazó una solicitud de acceso',
        'number_changed' => 'Cambió un número de identificación',
        'access_linked' => 'Vinculó un usuario de Financiero',
        'number_registered' => 'Registró su número de identificación',
    ];

    /** Section shown for each audited model, by morph alias. */
    public const MODULES = [
        'service' => 'Servicios',
        'client' => 'Clientes',
        'entity' => 'Entidades',
        'entity_link' => 'Subentidades',
        'entity_level' => 'Niveles de entidad',
        'tenant' => 'Tenants',
        'product_module' => 'Componentes',
        'interest_link' => 'Enlaces de interés',
        'support_phone' => 'Teléfonos de contacto',
        'help_module' => 'Módulos de ayuda',
        'help_article' => 'Artículos de ayuda',
        'publication' => 'Publicaciones',
        'privacy_policy_version' => 'Política de datos',
        // Only deletions: messages come from visitors.
        'contact_message' => 'Mensajes de contacto',
        'admin_user' => 'Usuarios',
        'identity_account' => 'Cuentas IDEAL.10',
        'role' => 'Roles',
    ];

    /** The log the Site content changes go to (AuditsChanges::auditLogName()). */
    private const SECTION_LOG = 'site_content';

    /**
     * An action on a whole section rather than one record, e.g. a reorder:
     * the activity names the model's section (subject type, no id) and a
     * fixed Spanish label ("Orden manual"), translated when shown.
     *
     * @param  class-string<Model>  $model
     */
    public static function section(string $event, string $model, string $label, ?AdminUser $causer = null): ?Activity
    {
        $alias = Relation::getMorphAlias($model);

        /** @var Activity|null */
        return activity(self::SECTION_LOG)
            ->event($event)
            ->causedBy($causer ?? auth('admin')->user())
            ->withProperties(['label' => $label])
            ->tap(function (Activity $activity) use ($alias): void {
                $activity->subject_type = $alias;
                $activity->subject_id = null;
            })
            ->log($event);
    }
}
