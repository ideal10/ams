# Historial de Refactorización — v0.1 → v0.2

Este documento registra las decisiones estructurales significativas y las
migraciones de funcionalidad realizadas durante la refactorización 0.2 de AMS.
Es intencionalmente histórico — explica qué cambió y por qué, no el estado
actual de cada archivo. Para la instantánea actual, ver `estado-actual.md`.
Para las brechas de implementación pendientes, ver `brechas.md`.

---

## Bootstrap de la Aplicación

**v0.1:** Patrón estándar de Laravel con
`app/Providers/RouteServiceProvider.php` y `app/Http/Kernel.php`.

**v0.2:** `bootstrap/app.php` de Laravel 13 consolida el registro de rutas y
los grupos de middleware. Todas las rutas de las subapps (`admin`, `private`,
`public`) se registran aquí. Todos los grupos de middleware (`admin.web`,
`private.web`, `public.web`, `private.api`, `public.api`, `tenancy`) se
declaran aquí.

---

## División en Subapps

**v0.1:** Un único namespace de aplicación (`App\Http\Controllers\*`) servía
todas las superficies de usuario. Admin central, funcionarios tenant y
ciudadanos públicos compartían el mismo grupo de rutas, middleware y raíz
Blade. Se usaban prefijos de namespace en español en todas partes
(`App\Http\Controllers\Tesoreria`, etc.).

**v0.2:** Tres subapps distintas con límites estrictos:

| Subapp | Namespace | Rutas | Guard de Auth | Raíz de Inertia |
|--------|-----------|--------|-----------|--------------|
| Admin | `App\Admin` | `routes/admin` | `admin` | `admin.blade.php` |
| Private | `App\Private` | `routes/private` | `private` | `private.blade.php` |
| Public | `App\Public` | `routes/public` | `public` | `public.blade.php` |

Cada subapp tiene su propio entry de Vite, middleware de Inertia y árbol de
frontend. Las rutas Admin se registran solo en los dominios centrales. Las
rutas Private y Public son tenant-aware.

### Portales y entidades (feature/entity-portals)

La división en subapps se renombró y amplió después:

- `Private` pasó a ser el portal **Office** y `Public` el portal **Counter**:
  `App\Office` / `App\Counter`, `routes/office` / `routes/counter`,
  `resources/js/office` / `resources/js/counter`, guards `office` / `counter`,
  nombres de ruta `office.*` / `counter.*`, tablas `office_users` /
  `counter_users`. Las URLs de Office pasaron de `/private` a `/office`; Counter
  sigue sin prefijo. Solo queda el alias de webhooks ecollect `/private/api/v1`.
- `App\Admin` se aplanó en `app/Models` y `app/Http`, porque el código de Admin
  (tenants, usuarios admin, puente financiero) lo usan todas las partes de la app.
- Las columnas polimórficas `*_type` guardan alias del morph map en lugar de
  nombres de clase, así que los renombres futuros no requieren reescribir datos.
- Una tabla central `entities` (con `entity_levels`) registra cada organización
  atendida. Una entidad puede tener un tenant y enciende o apaga los portales
  Office y Counter; los módulos de Office son features de Pennant por entidad.
  Admin gestiona las entidades y la página central de bienvenida las lista.
- `migrate:dfu` queda retirado: todos los tenants v0.1 ya se migraron. El
  espacio de nombres `dfu:` reúne ahora las herramientas que llevan datos de
  Financiero a AMS (`migrate:dfu-property-tax-agreements` pasó a ser
  `dfu:property-tax-agreements`, con el nombre anterior como alias).

Ver `docs/plans/entity-portals.md` para el despliegue.

---

## Autenticación

**v0.1:** Los funcionarios tenant se autenticaban mediante el modelo
`FinancieroUser`. No existía un guard separado para usuarios públicos frente
a funcionarios.

**v0.2:**

- `AdminUser` — mantenedores de la plataforma, solo dominio central.
- `PrivateUser` — funcionarios tenant, autenticados mediante el guard
  `private`.
- `PublicUser` — ciudadanos tenant, autenticados mediante el guard `public`.

`FinancieroUser` ha sido eliminado. El comportamiento de redirección
consciente de la subapp se maneja vía `Authenticate::redirectUsing()` en el
service provider.

---

## Esquema de Base de Datos

**v0.1:** Nombres de columna legacy mezclados en español/inglés. Sin claves
primarias ULID. Muchos modelos usaban PKs enteras autoincrementales. Sin
separación entre esquema central y esquema tenant.

**v0.2:**

- Esquema central en
  `database/migrations/2026_06_02_000000_create_central_schema_tables.php`.
- Esquema tenant en
  `database/migrations/tenant/2026_06_02_000000_create_tenant_schema_tables.php`.
- El dominio de Treasury y Property Tax usa claves primarias ULID en su
  totalidad.
- Nombres de columna en inglés en todos los modelos nuevos.
- Las tablas de Telescope y Pulse se incluyen como migraciones de aplicación
  de primera clase (no generadas por paquete de forma separada).

---

## Tenancy

**v0.1:** La inicialización de tenancy era implícita e inconsistente. Algunas
rutas corrían sin contexto tenant.

**v0.2:** El tenancy se aplica mediante el grupo de middleware `tenancy`, que
impide el acceso desde dominios centrales e inicializa el tenancy por
subdominio. Los grupos de rutas Private y Public incluyen este middleware.
Admin, los comandos de consola y los jobs en cola deben inicializar
explícitamente un contexto tenant al consultar modelos tenant.

---

## Dominio de Property Tax

**v0.1:** `app/Helpers/Tesoreria/Liquidacion.php` era el monolito de
cálculo — una clase con estado que acumulaba totales a través de años
fiscales, intereses, topes y descuentos por incentivo en un único flujo
imperativo. Nombres en español en todas partes (`predios`, `avaluos`,
`liquidacion`, `estatutos`, etc.).

**v0.2:** El dominio se reestructura en capas diferenciadas:

- **Modelos:** `Property`, `PropertyRecord`, `PropertyOwner`, `Assessment`,
  `AssessmentDetail`, `Invoice`, `AccountStatement`,
  `MassAccountStatementGeneration`, `PersuasiveInvoiceGeneration` (renombrado
  desde `MassInvoiceGeneration` el 2026-07-08 — no existe una funcionalidad
  separada de "factura masiva regular"; el modelo siempre fue el lote de
  facturas persuasivas/de cobro, solo que estaba mal nombrado al principio),
  `Statute`, `RateSetting`, `IncentiveDiscount`, `InterestDiscount`,
  `PropertyType`, `FiscalUnit`, `FiscalUnitValue`, `InterestRate`, `RateCap`,
  `RateFilter`.
- **Calculators** (`app/Private/Calculators/Treasury/PropertyTax/`): puros,
  sin estado, reciben objetos de contexto y retornan objetos de resultado.
- **Services** (`app/Private/Services/Treasury/`):
  - `PropertyTaxCalculationContextResolver` — resuelve las configuraciones de
    tarifa aplicables, el calculador de intereses, los descuentos y el
    assessment previo para un registro dado.
  - `PropertyTaxCalculationService` — orquesta el cálculo a través de todos
    los registros impagos de un predio.
  - `PropertyTaxDocumentGenerationService` — genera y persiste los modelos
    `Invoice` y `AccountStatement`.
  - `PropertyTaxDueDateResolver` — deriva las fechas de vencimiento a partir
    de la configuración del statute (deuda previa, fin del descuento por
    incentivo, o mes de inicio de interés).
- **Callables** (`app/Private/Callables/Treasury/PropertyTax/`): lógica
  enumerable de filtros y topes (`RateFilterCallables`, `RateCapCallables`)
  conectada mediante los enums `RateFilterType` y `RateCapType`.

**Cambios clave de cálculo respecto a v0.1:**

- Los topes se aplican antes de los descuentos por incentivo (v0.1 los
  aplicaba después).
- `gross_value` y `net_value` reemplazan el concepto `uncapped_value` en
  `AssessmentDetail` — `gross_value` es previo al tope, `net_value` es
  posterior al tope y sirve como base de interés.
- Los topes de tarifa (`law44of1990`, `law1995of2019`) detectan construcción
  nueva vía `isNewConstruction()` y omiten el tope; `law1995of2019` también
  se omite para los destinos económicos `'R'` y `'S'`.
- Se elimina la búsqueda retrospectiva recursiva multianual (ver `brechas.md`
  para la justificación).
- `interest_start_month` se establece explícitamente en el statute en lugar
  de derivarse de la fecha de fin del último período de descuento por
  incentivo.
- Las fechas de vencimiento las calcula `PropertyTaxDueDateResolver` usando
  la configuración del statute.

---

## Generación de Documentos

**v0.1:** `FacturaPredialController` generaba facturas en línea con códigos
de barras GS1-128. `EstadoCuentaController` generaba estados de cuenta con
exportación CSV. `PazYSalvoController` manejaba los certificados de
clearance. `FacturaMasivaController` manejaba la generación masiva de lotes
de facturas. Toda la salida PDF usaba DomPDF.

**v0.2:**

- La salida PDF usa DOMPDF vía `Pdf::view()->driver('dompdf')`.
- `InvoiceController::download()` transmite en streaming el render DOMPDF de
  `pdf.treasury.property-tax.Invoice`.
- `AccountStatementController::download()` transmite en streaming el render
  DOMPDF de `pdf.treasury.property-tax.AccountStatement`.
- `MassAccountStatementGenerationController` y
  `PersuasiveInvoiceGenerationController` (renombrado desde
  `MassInvoiceGenerationController` — ver la lista de Modelos arriba) manejan
  la generación por lotes con exportaciones a Excel y registro de eventos.
  No existe un controlador separado de "factura masiva regular" en v0.2 — ver
  `brechas.md` §2 para la advertencia sobre el mapeo a v0.1 que plantea este
  renombramiento.
- Rutas de descarga públicas: los ciudadanos pueden descargar facturas y
  estados de cuenta directamente desde
  `/predial/{property}/facturas/{invoice}/descargar` y
  `/predial/{property}/estados/{account_statement}/descargar`.
- `PropertyTaxBarcodeService` genera el código de barras de pago GS1-128
  (leyendo la configuración bancaria desde la tabla `codigosbarras` de
  financiero), persistido en `Invoice` y renderizado en el PDF vía
  `DNS1DFacade::getBarcodePNG()`.

**Brechas restantes:** la exportación CSV del estado de cuenta aún no ha sido
portada; los flujos de certificado de clearance y condonación de deuda siguen
siendo stubs (la factura persuasiva ya no es una brecha — ver "Factura
Persuasiva / Avisos de Cobro" arriba).

---

## Procesamiento de Pagos

**v0.1:** Integraciones con Nuvei, Wompi y Ecollect con controladores de
webhook funcionales y enrutamiento cableado.

**v0.2:**

- Nuvei se elimina intencionalmente.
- `WompiElectronicPaymentService` y `EcollectElectronicPaymentService`
  existen, consolidados detrás de un único
  `ElectronicPaymentWebhookController` (`App\Private\Http\Controllers\Api`),
  cableado a `private.api.v1.electronic-payments.webhook`.
- La ruta de webhook de Ecollect verifica `SessionToken` en cada llamada y
  persiste `service_data` en la misma escritura que transiciona el estado
  (2026-07-15). `updateElectronicPayment()` de Wompi sigue siendo un stub
  vacío — ver `brechas.md` §3.
- Existe la UI del flujo de pago público (`ElectronicPaymentController::initiate()`
  y `result()`).

---

## Factura Persuasiva / Avisos de Cobro

**v0.1:** `NotificacionesController` servía rutas de PDF individuales y
masivas bajo `/notificaciones`, leyendo una tabla `facturas_masivas` poblada
externamente (sin código escritor en v0.1). `FacturaPersuasivaController`
manejaba las cartas de cobro.

**v0.2 (2026-07-09, 2026-07-15):** Reconstruido siguiendo los patrones de
v0.2 en lugar de descomentado desde el controlador legacy. Un modelo
`PersuasiveNotice` anterior se probó y luego se eliminó por completo en favor
de leer `PersuasiveInvoice` directamente. Forma actual:

- Modelos `PersuasiveInvoice`/`PersuasiveInvoiceGeneration`, job
  `GenerateMassPersuasiveInvoices`, `MassPersuasiveInvoiceExport` en línea
  (el XLSX se produce junto con el paquete de PDF en el mismo job — sin paso
  de exportación separado).
- `PersuasiveInvoiceGenerationController` (para el funcionario) y
  `App\Public\Http\Controllers\Page\LegalNotificationController` (público,
  bajo `/notificaciones`) reemplazan a los controladores de v0.1.
- Todos los archivos generados se unifican bajo
  `private/persuasive-invoices/{id}/` vía `Storage::disk('local')`, de modo
  que el backend de almacenamiento pueda cambiar sin tocar el código de la
  aplicación.

---

## Puente Financiero

**v0.1 / v0.2 temprano:** financiero (el predecesor legacy de esta app, que
sigue corriendo en paralelo bajo `docker/dev/financiero/src` para los
dominios aún no migrados) y AMS se integraban accediendo directamente a las
bases de datos del otro: financiero ejecutaba SQL crudo con `mysqli` contra
las bases de datos tenant de AMS vía `Laravel\DB`, e incrustaba páginas de
AMS en iframes pasando la **contraseña en texto plano del usuario legacy
como parámetro GET**. AMS leía la propia base de datos de financiero vía
`Tenant::legacyDatabase()`, consumida por `FinancieroAudit` y
`FinancieroTreasuryParameters`.

**v0.2 (desde 2026-07-14):** Reemplazado por APIs HTTP autenticadas en ambas
direcciones. Registro de diseño completo:
`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md`.

- Nuevo guard `financiero_service` (`config/auth.php`), respaldado por
  `App\Models\FinancieroServicePrincipal` (esquema central, tokens de
  Sanctum con abilities delimitadas como
  `property-tax:read`/`property-tax:write`/`payroll:read`).
- Nueva superficie de API del lado de AMS bajo `/private/api/financiero/*`
  (`app/Private/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`),
  que cubre búsqueda de predios, estados de cuenta, assessments, facturas,
  recibos de pago, facturas autorizadas, acuerdos, reportes de exógena,
  configuraciones de tarifa ambiental y ajustes/planillas crudas de
  operadores de nómina.
- El embed-login ya no pasa una contraseña por la red: financiero llama a
  `POST /private/api/financiero/embed-tokens` para emitir un token de
  Sanctum de vida corta, luego `GET /private/embed/login` lo intercambia por
  una sesión real de AMS y redirige con `?embedded=1` (la convención
  existente de prop de Inertia `isEmbedded` de AMS, previamente no usada por
  financiero).
- La tabla `usuarios` de financiero sigue siendo la autoridad sobre la
  identidad del funcionario; el `PrivateUser` de AMS es un espejo. El flujo
  de embed-token sincroniza un `PrivateUser` faltante en el primer embed
  verificando la contraseña contra el propio endpoint
  `/verify-credentials` de financiero — ninguna contraseña en texto plano
  llega jamás a la base de datos ni a los logs de AMS, y el round trip
  anterior de "desafío de credenciales de AMS" se eliminó una vez confirmado
  que financiero ya es un llamador servidor-a-servidor autenticado (commit
  `7500b28d`).
- La dirección saliente de AMS (`FinancieroApiClient`, HTTP) reemplazó a
  `Tenant::legacyDatabase()` para `FinancieroAudit` y
  `FinancieroTreasuryParameters`. Varios otros puntos de llamada legacy
  (`PropertyTaxBarcodeService`, `PazYSalvoController`,
  `PrescripcionController`, `PayrollSheetController`,
  `PredialTransactionContabilidad`, `ContabilidadPrescripcion`,
  `FinancieroPropertyTaxAssessmentStorage`) todavía usan acceso crudo a
  `legacyDatabase()` — esta migración no está terminada; ver `brechas.md`
  §6.
- El modelo personalizado `App\Models\PersonalAccessToken` se eliminó en
  favor del predeterminado de Sanctum, como parte del cableado del flujo de
  embed-token (commit `9e3d3ce6`).

---

## Dominio de Acuerdo / Plan de Pago

**v0.1:** `predial_acuerdos`/`predial_abonos` — acuerdos de pago en cuotas
que abarcan múltiples predios y años fiscales — vivían enteramente en
financiero (`ReciboTrait.php`/`LiquidacionTrait.php`), sin ningún concepto
del lado de AMS.

**v0.2 (2026-07-15):** Nuevos modelos
`Agreement`/`AgreementInstallment`/`AgreementPayment`
(`app/Private/Models/Treasury/PropertyTax/`), siguiendo el mismo patrón de
pivot polimórfico `document`/`property_tax_assessments_documents` ya usado
por `Invoice`/`AccountStatement`/`PersuasiveInvoice`.
`PropertyTaxDocumentGenerationService::createAgreementFromAccountStatement()`
construye un acuerdo y sus cuotas a partir de un estado de cuenta existente.
Actualmente solo está cableado al puente de la API Financiero
(`AgreementController`, `AgreementPaymentController`) — aún no existe UI de
Inertia orientada al funcionario.

---

## Frontend

**v0.1:** Entry único de Blade/Inertia. Nombres de página en español. Sin
división en subapps en el árbol de frontend. El helper `route()` de Ziggy se
usaba para toda la navegación.

**v0.2:**

- Tres entries de Vite separados: `resources/js/admin.ts`,
  `resources/js/private.ts`, `resources/js/public.ts`.
- Utilidades compartidas en `resources/js/shared/` (componentes,
  composables, tipos, formato).
- Laravel Wayfinder reemplaza a `route()` — los objetos de acción de
  Wayfinder se importan desde `@/actions/` y se pasan directamente a
  `<Link>` y `<Form>`.
- El portal público fue rediseñado con un sistema de diseño emerald.
  Componentes atómicos extraídos a `resources/js/public/components/`.
- Las claves de mensaje flash se namespacean por subapp; `raw_error` se
  eliminó de las props compartidas de Inertia.
- Las páginas de Assessment
  (`resources/js/private/pages/treasury/assessments/{Index,Show}.vue`) se
  reintrodujeron como páginas reales orientadas al funcionario (2026-07-15),
  revirtiendo una decisión anterior de incrustar los datos de assessment
  solo en los flujos de factura/estado de cuenta.
- Las utilidades de formato de números se extrajeron a
  `resources/js/shared/formatting/numbers.ts`.

---

## Herramientas e Infraestructura de Desarrollo

**v0.1:** Laravel Sail estándar. Telescope servido en su ruta predeterminada.

**v0.2:**

- Las imágenes Docker incluyen WeasyPrint y Puppeteer.
- Telescope servido en `/admin/telescope` (protegido por auth de admin,
  deshabilitado por defecto).
- Pulse servido en `/admin/pulse` (protegido por auth de admin,
  deshabilitado por defecto).
- Laravel Pint para el formateo de PHP
  (`vendor/bin/pint --dirty --format agent`).
- El plugin de Vite de Laravel Wayfinder genera funciones de acción en
  TypeScript a partir de controladores y rutas.
- Servidor MCP (`database-schema`, `database-query`, `search-docs`,
  `get-absolute-url`, `browser-logs`) disponible para herramientas de
  desarrollo.

---

## Configuración de la Entidad y Pagos en la Base de Datos del Tenant

**Antes:** la fila central de `tenants` llevaba los datos de negocio de la
entidad (nombre legal, departamento, identificación, contacto, cuenta bancaria,
operador de nómina, plantilla de factura persuasiva) y la tabla central
`electronic_payment_settings` guardaba las credenciales de las pasarelas con
`tenant_id`.

**Ahora (feature/tenant-settings):** los datos de negocio también están en la
tabla de una sola fila `entity_settings` del tenant, y la configuración de
pagos en una tabla del tenant con los mismos ids. Toda escritura llega a las
dos copias. La función por tenant `tenant-settings` decide qué copia se lee
(`EntitySetting::current()`, `ElectronicPaymentService`) y dónde se editan los
datos de negocio: el formulario de tenant de Admin con la función apagada,
Office con la función encendida. Las páginas reciben una propiedad
`entity.settings` filtrada en lugar de `tenant`, los PDF leen
`$entitySettings` y `tenants:copy-settings` llena las copias del tenant con los
valores escritos antes de este release. La limpieza destructiva de las
columnas y la tabla centrales va en un release posterior. Ver `docs/es/datos-tenencia-legado.md`.

---

## Nomenclatura e Idioma

**v0.1:** Nombres en español en todas partes — clases, rutas, columnas y
etiquetas de UI usaban términos en español colombiano (`predio`, `avaluo`,
`liquidacion`, `estatuto`, `unidad monetaria`, etc.).

**v0.2:** Nombres de dominio en inglés para todo el código nuevo. Los
términos legacy en español se conservan solo en:

- `app/Private/Helpers/Treasury/Liquidacion.php` (transitorio, no extender);
- bloques de rutas legacy comentados;
- archivos de traducción `lang/es_CO/` (las cadenas de UI permanecen en
  español);
- el comando `MigrateDFU` (migró los datos de los tenants v0.1 al esquema
  v0.2; retirado el 2026-12-06);
- los comandos `dfu:`, que llevan datos de Financiero a AMS.
