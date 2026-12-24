# Datos, Tenancy y Sistemas Legacy

AMS es multi-tenant. La ubicación de los datos es uno de los lugares donde más
fácilmente se puede introducir un bug serio, por lo que los nuevos
desarrolladores deben entender los datos centrales, los datos tenant y los
datos legacy antes de implementar features.

## Modelo de Tenancy

Modelo tenant:

- `app/Models/Tenant.php`.

El modelo tenant extiende el modelo base de Stancl Tenancy e implementa
`TenantWithDatabase`.

Los campos actuales del tenant incluyen:

- `name`;
- `department`;
- `entity`;
- `identification_number`;
- `identification_type`;
- `slogan`;
- `address`;
- `email`;
- `website`;
- `phone_number`;
- `bank_account`.

Estos campos de negocio de la entidad ya no se leen de la fila central: viven
en la base de datos del tenant (ver "Configuración de la entidad" más abajo) y
las columnas viejas de `tenants` se eliminarán en una migración de limpieza
posterior. La fila central conserva `name`, `is_active`, las marcas de tiempo y
el JSON `data` (credenciales legacy, token de la API de Financiero, id v0.1).

Los tenants tienen dominios a través de `HasDomains` de Stancl Tenancy.

## Base de Datos Central

Los datos centrales pertenecen a la plataforma, no a una base de datos tenant
específica.

Ejemplos de datos centrales:

- tenants;
- dominios de tenants;
- entidades (`entities`, modelo `App\Models\Entity`) y sus niveles
  (`entity_levels`); cada entidad puede apuntar a un tenant (`tenant_id`
  opcional) y define si sus portales Office y Counter están habilitados;
- usuarios admin;
- tablas centrales de auth/sesión/soporte según configuración.

Migración del esquema central:

- `database/migrations/2026_06_02_000000_create_central_schema_tables.php`.

Las rutas Admin operan sobre datos centrales por defecto.

## Bases de Datos Tenant

Los datos tenant pertenecen a un municipio/organización específico.

Ejemplos de datos tenant:

- usuarios de Office (`office_users`);
- usuarios de Counter (`counter_users`);
- predios (properties);
- registros de predios (property records);
- propietarios de predios (property owners);
- configuración del impuesto predial;
- avalúos (assessments);
- facturas (invoices);
- estados de cuenta (account statements);
- pagos electrónicos (tabla `electronic_payments`, respaldada por el modelo
  `ElectronicPayment`);
- planillas de nómina crudas.

### Configuración de la entidad

Los datos de negocio de la entidad y su configuración de pagos tienen una copia
en cada base de datos tenant además de la central. Qué copia se lee y dónde se
edita depende de la función por tenant `tenant-settings` (apagada por defecto,
se cambia con `tenants:feature`). Toda escritura llega a las dos copias, así
que la función se puede encender y volver a apagar en cualquier momento.

- `entity_settings` (modelo `App\Office\Models\EntitySetting`, alias `entity_setting`):
  una sola fila con el nombre legal que se imprime en los documentos (`entity`,
  distinto del nombre para mostrar de la fila central de `entities`),
  departamento, identificación tributaria, datos de contacto, la
  `bank_account` de débito, el `payroll_operator` y la
  `persuasive_invoice_template` (las mismas columnas de la fila central de
  `tenants`).
  - Se lee con `EntitySetting::current()`: las columnas de la fila central
    mientras la función está apagada, la fila del tenant cuando está
    encendida. `EntitySetting::stored()` siempre es la fila del tenant.
  - Se escribe con `EntitySetting::write()`, que guarda la fila del tenant y
    copia los cambios a la fila central. Una edición central (formulario de
    tenant en Admin) se copia a la fila del tenant. Un tenant nuevo recibe su
    fila de `SeedEntitySettings`, a partir de las columnas centrales.
  - Con la función apagada se edita en el formulario de tenant de Admin. Con
    la función encendida, ese formulario solo conserva el nombre y los
    dominios y el personal de la entidad la edita en Office
    (`office.authorization.entity_settings.*`, 404 con la función apagada).
    Financiero también escribe el operador de nómina por su API.
  - Las plantillas PDF la reciben como `$entitySettings` y las páginas
    Inertia como `entity.settings` (Counter solo recibe los campos públicos
    de identidad y contacto).
- El logo del membrete y la firma de los PDF son archivos, no columnas:
  `storage/app/private/{logo,signature}.{png,jpg}` del tenant, leídos por
  `TreasuryLogoHelper`/`TreasurySignatureHelper`. Se cargan en el formulario
  de tenant de Admin con la función apagada y en la página de configuración
  de Office con la función encendida.
- Configuración de pagos: Admin edita siempre las filas centrales de
  `electronic_payment_settings` (`App\Models\ElectronicPaymentSetting`, con
  `tenant_id`). Cada guardado, borrado y restauración se copia a la tabla
  `electronic_payment_settings` del tenant con el mismo id (sin `tenant_id`;
  se lee con `App\Office\Models\Treasury\EntityElectronicPaymentSetting`).
  `ElectronicPaymentService` lee las filas centrales con la función apagada y
  la copia del tenant con la función encendida.

La migración de tenant `copy_central_settings_into_the_tenant_database` llena
las copias del tenant con los valores centrales cuando corre `tenants:migrate`
(todos los tenants, incluidos los inactivos). Es idempotente, nunca
sobrescribe un valor que el tenant ya tiene, tolera un tenant sin fila central,
y las configuraciones de pago conservan sus ids, fechas y borrado lógico. Las
ediciones centrales posteriores llegan a la copia del tenant por la escritura
doble, así que encender la función no requiere otro paso. Eliminar las columnas y la tabla
centrales es un release posterior, cuando todos los tenants la tengan
encendida.

Migración del esquema tenant:

- `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.

Las rutas del portal Office (funcionarios) y del portal Counter (ciudadanía)
son tenant-aware a través del grupo de middleware `tenancy`. Sus rutas web
además pasan por `EnsurePortalIsEnabled`, que responde 404 si la entidad del
tenant está inactiva, no tiene tenant o tiene ese portal apagado (las APIs no
pasan por este control).

## Inicialización de Tenancy

El grupo de middleware `tenancy`:

- impide el acceso desde dominios centrales;
- inicializa tenancy por subdominio.

Los tenancy bootstrappers hacen tenant-aware a lo siguiente:

- base de datos;
- cache;
- filesystem;
- queue.

No consultar modelos tenant desde rutas central/admin a menos que la feature
inicialice tenancy explícitamente o realice una operación cross-tenant.

## Ciclo de Vida del Tenant

`TenancyServiceProvider` conecta los eventos del ciclo de vida del tenant.

Al crear un tenant:

- se crea la base de datos tenant;
- se migra la base de datos tenant;
- el seeding está actualmente comentado.

Al eliminar un tenant:

- se elimina la base de datos tenant.

En producción, estos pipelines deberían ejecutarse en queue.

Al cambiar el aprovisionamiento de tenants, verificar:

- la nomenclatura de la base de datos tenant;
- las rutas de migración;
- si los seeders del tenant deben ejecutarse;
- la creación de dominios;
- la limpieza al eliminar.

## Nomenclatura de Base de Datos

Los nombres de base de datos tenant usan:

- prefijo: `tenant_`;
- id del tenant;
- sufijo: vacío por defecto.

El generador de ID de tenant es `App\UlidGenerator`.

Se usan ULIDs (`char(26)`) en las primary keys tenant para tenants, predios,
registros de predios, propietarios de predios, statutes y otros modelos del
dominio de impuesto predial. No asumir que todos los IDs son enteros —
revisar la migración antes de agregar una foreign key o condición de join.

Las columnas polimórficas `*_type` guardan alias del morph map (`office_user`,
`counter_user`, `admin_user`, `entity`, ...) y no nombres de clase. El mapa se
aplica con `Relation::enforceMorphMap` en `AppServiceProvider::morphMap()`;
todo modelo Eloquent nuevo debe registrarse ahí.

## Acceso a Base de Datos Legacy

`Tenant::legacyDatabase()` crea una conexión usando:

- la configuración base `database.connections.legacy`;
- las `legacy_database_credentials` específicas del tenant;
- un nombre de conexión generado dinámicamente.

Uso:

```php
$tenant->usingLegacyDB(function ($db) {
    // read from legacy database
});
```

Reglas:

- usar conexiones legacy solo en migration/import/adapters;
- cerrar las conexiones legacy después de usarlas;
- convertir los registros legacy a modelos 0.2 lo antes posible;
- no pasar filas de la base de datos legacy directamente a páginas Vue;
- no mezclar nombres de tablas antiguas en las nuevas APIs de servicio.

## Migraciones de Esquema

El esquema 0.2 está representado por migraciones en lugar de dumps de
snapshot SQL.

Usar estas migraciones para entender y modificar la forma de las tablas:

- central: `database/migrations/2026_06_02_000000_create_central_schema_tables.php`;
- tenant: `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.

Los archivos dump anteriores incluían la propia tabla `migrations` de Laravel
y filas de historial de migraciones. Estas se omiten intencionalmente de las
migraciones de la aplicación porque Laravel crea y gestiona esa tabla.

Durante la conversión, `property_tax_assessments.record_id` se normalizó a
`char(26)` porque hace referencia a `property_records.id`, que está
respaldado por ULID en el esquema y los modelos actuales.

Los cambios de esquema se agregan como migraciones incrementales nuevas (central
en `database/migrations`, tenant en `database/migrations/tenant`) para que las
bases de datos que ya ejecutaron una migración maestra se actualicen en sitio;
las dos migraciones maestras quedan como línea base. Las migraciones de paquete de Telescope y Pulse son aparte y se
mantienen.

## Seeders y Factories

Seeders actuales:

- `AdminSeeder`;
- `TenantSeeder`;
- `DatabaseSeeder`;
- `Office/Treasury/PropertySeeder`;
- `Office/Treasury/PropertyTaxSeeder`;
- `Office/Treasury/InterestRateSeeder`.

Dirección actual de factories:

- factories de Office bajo `database/factories/Office/Models`
  (incluyendo `OfficeUserFactory` y el subárbol de Treasury);
- factories de Counter bajo `database/factories/Counter/Models`
  (incluyendo `CounterUserFactory`);
- factories centrales (`AdminUserFactory`, `TenantFactory`, `DomainFactory`,
  `EntityFactory`, `EntityLevelFactory`, ...) en la raíz de
  `database/factories`;
- factories de Treasury de Office para modelos de predios y configuración,
  incluyendo `StatuteFactory` (se eliminaron los legacy `EstatutoFactory` y
  `EconomicDestinationCodeFactory`).

Usar factories en los tests en lugar de construir arrays a mano en cada test.
Al agregar una nueva factory, replicar el namespace del modelo bajo
`database/factories/<Portal>/Models/...` (o en la raíz para modelos centrales
de `App\Models`).

## Exposición de Datos Públicos

Las rutas de Counter corren bajo tenancy, pero no son rutas de staff. Deben
exponer únicamente campos seguros para el público.

Tener cuidado con:

- números de identificación de propietarios;
- nombres completos de propietarios;
- registros con soft-delete;
- notas internas;
- metadata del procesador de pagos;
- credenciales del tenant;
- datos crudos legacy.

Para números de identificación y nombres de propietarios específicamente,
usar `App\Services\PiiRedactor` — etiquetar el campo del modelo con
`HasPiiFields::piiFields()` (ver `PropertyOwner` como precedente) y llamar a
`$this->redactor->redact($data)` en el controlador de Counter antes de enviar la
respuesta. La redacción está activa automáticamente en las rutas de Counter a
través del middleware `RedactPiiOnCounterRoutes`
(`app/Http/Middleware/RedactPiiOnCounterRoutes.php`) y es un no-op en
cualquier otro lugar, por lo que el código de Office/Admin nunca necesita optar por
excluirse. Ver `./brechas.md` §5 para el mecanismo completo y su única
limitación conocida (no es automático — un controlador nuevo debe recordar
llamar a `redact()`).

Si una página de Counter necesita datos de predios, preferir un
DTO/resource/transformer público en lugar de la serialización directa del
modelo.

## Importaciones y Migración DFU

El trabajo de migración DFU puede existir bajo:

- `ams-dfu/`.

Usarlo como fuente de comportamiento de migración, no como una capa
permanente de la aplicación.

Arquitectura de importación esperada:

1. Leer la fuente legacy.
2. Validar la estructura de la fuente.
3. Mapear los campos de la fuente a los nuevos conceptos de dominio.
4. Escribir los nuevos modelos tenant.
5. Almacenar el resultado de la importación y los detalles por fila.
6. Reportar fallos sin dejar estado parcial silencioso.

Modelos destino actuales:

- `PropertyDataImportResult`;
- `PropertyDataImportResultDetail`;
- `Property`;
- `PropertyRecord`;
- `PropertyOwner`;
- modelos de configuración según se necesite.

### El espacio de nombres `dfu:`

El espacio de nombres `dfu:` de Artisan reúne los comandos, herramientas y
utilidades que llevan datos de **Financiero** a AMS. Ya no trata con datos de
v0.1. Las nuevas herramientas de este tipo van aquí (`dfu:<dominio>`): leen la
base de Financiero en solo lectura, escriben con los modelos de AMS de forma
idempotente (por los ids o consecutivos propios de Financiero) y admiten
`--dry-run` y `--tenant`.

| Comando | Lleva |
|---|---|
| `dfu:property-tax-agreements` | Acuerdos de pago, cuotas, abonos y facturas autorizadas de Financiero. El nombre anterior `migrate:dfu-property-tax-agreements` sigue funcionando. |
| `dfu:quality` | Procesos, documentos de calidad y sus archivos ([Documentos de Calidad](./documentos-calidad.md)). Lee por los `api/` de Financiero, por los archivos, y anota allá que los procesos son de AMS. |

Una vez existe el tenant de una entidad, sus datos de Financiero se traen con
los comandos `dfu:`.

### `migrate:dfu` (retirado)

**Retirado el 2026-12-06.** Todos los tenants v0.1 ya se migraron y no quedan
más por migrar. El comando está oculto en `artisan list` y avisa al ejecutarse;
se conserva solo como referencia y para re-ejecuciones de emergencia de un
tenant ya migrado. Las notas siguientes describen cómo funcionaba.

```bash
vendor/bin/sail artisan migrate:dfu \
  --central-db=<base central v0.1> --source-host=<host> --source-user=<usuario> --source-password=<clave>
```

- **Modos.** `--central-db` migra todos los tenants v0.1 (`--only-v1-tenant=<uuid>` lo limita a uno);
  `--tenant=<id v0.2> --source-db=<base del tenant v0.1>` migra un tenant ya creado.
  `--remigrate` / `--remigrate-all` eliminan y recrean primero la(s) base(s) del tenant (piden confirmación,
  o `--force`); la fuente v0.1 se valida antes de eliminar nada.
- **La fuente solo se lee.** Apunta el comando a una copia de las bases v0.1, con un usuario sin permisos de
  escritura. La conexión a la fuente usa sesión UTC. El nombre de la base fuente de cada tenant sale de
  `tenancy_db_name` en su fila central; `--source-db-prefix` es solo un respaldo.
- **Se puede repetir.** Cada tabla se escribe por clave natural y conserva sus ids (usuarios, predios,
  registros, liquidaciones, configuración), así que una segunda ejecución no cambia ningún conteo ni id. Los
  propietarios y los detalles de liquidación se reemplazan por predio / liquidación porque nada los referencia,
  así que sus ids son nuevos. `dfu_migration_log` solo crece; cada ejecución marca sus filas con un `run_id`.
  Solo puede haber una ejecución activa a la vez (un candado de caché).
- **Antes de la primera ejecución.** Para un solo tenant pasa siempre `--tenant` (sin tenancy el comando se
  niega a correr, así que nunca escribe en la base central). Dentro de Sail el host de la fuente es `mariadb`,
  no el `127.0.0.1` por defecto. Prefiere la variable de entorno `DFU_SOURCE_PASSWORD` a `--source-password`,
  que se ve en la lista de procesos. `--dry-run` lee la fuente y recorre todas las secciones sin escribir, pero
  necesita un tenant que ya exista. `--continue-on-error` sigue tras una sección fallida;
  `--copy-legacy-credentials` copia las credenciales de Financiero de cada tenant v0.1 (apagado por defecto);
  `--batch-size` fija las filas por bloque. Orden sugerido para staging: `--dry-run`, la ejecución real y luego
  leer `dfu_migration_log` (`WARN` significa migrado con advertencias; cada una se explica en su `message`).
- **Resultado y código de salida.** Una ejecución central imprime una línea por tenant (`OK`, `WARN`, `FAILED`,
  `SKIPPED`) y `--json=<ruta>` escribe lo mismo. Código `0` limpio, `2` todo migró pero hay advertencias
  (`dfu_migration_log`), `1` una sección falló o un tenant falló o se omitió. El fallo de un tenant nunca detiene
  a los demás.
- **Marcas de tiempo.** v0.1 escribió hora local de Bogotá hasta la migración de servidor del 2025-03-04/05,
  UTC real hasta el 2026-05-08, y hora local de Bogotá de nuevo desde el 2026-05-09. Las marcas de evento se
  convierten según la época en que caen; una factura que demuestra otro desfase con su propio `pague_hasta`
  usa ese. Las fechas de negocio del IGAC (propietarios) se conservan como fechas. Los plazos (`due_date`,
  `valid_until` del paz y salvo) se guardan como el fin del día en Bogotá.
- **Conversiones que no son 1:1** (acordadas con el propietario): la configuración eliminada en v0.1 se importa
  inactiva; el descuento nacional de intereses aplica desde el año en que v0.1 lo puso en vigor y se elige por
  el año del cálculo; las facturas cubren solo las vigencias que v0.1 marcó `selected`; el cobro administrativo
  queda fuera de los totales de las liquidaciones; el historial de pagos se importa solo como referencia y nunca
  cambia el estado de pago; las notificaciones persuasivas se importan solo para funcionarios y sin fecha límite,
  resumen de años anteriores, código de barras ni cobro administrativo; los paz y salvos y las prescripciones
  conservan su numeración v0.1; los topes de ley llevan los destinos exentos (`R`, `S`) en sus valores, de modo
  que cambiar la lista es editar datos.

## Lista de Verificación para Cambios de Datos

Antes de cambiar la forma de la base de datos:

1. ¿Estos datos son central o tenant?
2. ¿La tabla ya existe en las migraciones de esquema?
3. ¿La primary key es entero o ULID?
4. ¿Se requiere comportamiento de soft delete?
5. ¿Las factories necesitan actualizarse?
6. ¿Los seeders necesitan actualizarse?
7. ¿Los tipos de TypeScript necesitan actualizarse?
8. ¿Counter recibe este modelo en algún lugar?
9. ¿El mapeo de importación legacy necesita actualizarse?
10. ¿Existe una ruta de migración para las bases de datos tenant existentes?
