# Estado Actual

Este documento registra el estado de la rama 0.2 tal como se observó durante la
revisión de documentación. Su propósito es ayudar a los desarrolladores a
entender qué es estable, qué es transitorio, y dónde no se deben sobreajustar
supuestos. Última actualización 2026-07-20 (reauditado contra el código en el
commit `ebd800db`; varias afirmaciones a continuación fueron corregidas — sobre
todo, las páginas de Assessment fueron reintroducidas, no eliminadas, y ahora
existe un nuevo subsistema Financiero HTTP bridge). Ver `./historial-refactorizacion.md`
para un diff estructurado v0.1 → v0.2 y `./brechas.md` para el rastreador de
trabajo pendiente.

## Contexto de la Rama

Rama de trabajo actual:

- `develop/v0.2`. La rama `feature/ui`, de larga duración anterior, ya fue
  fusionada en esta.

Línea base histórica:

- `main` contiene la forma de la aplicación 0.1.

La rama 0.2 es significativamente distinta de `main`. Introduce:

- un bootstrap de aplicación al estilo Laravel 13;
- namespaces de backend para Admin y los portales Office (funcionarios) y
  Counter (ciudadanía), antes Private y Public;
- raíces de Inertia y entries de Vite separados;
- nuevos modelos de dominio de impuesto predial;
- nuevos servicios y calculadoras de cálculo de Treasury;
- `PropertyTaxDueDateResolver` para vencimientos determinados por el estatuto
  normativo (statute);
- servicios de pago electrónico (`ElectronicPaymentService`,
  `WompiElectronicPaymentService`, `EcollectElectronicPaymentService`) y el
  modelo `ElectronicPaymentSetting` del tenant;
- tablas de Telescope y Pulse como migraciones de aplicación de primera clase;
- Telescope y Pulse servidos bajo `/admin/telescope` y `/admin/pulse`
  (desactivados por defecto, protegidos por autenticación admin);
- configuración de desarrollo Docker/Sail que incluye imágenes de WeasyPrint y
  Puppeteer;
- DOMPDF usado para la generación de PDF (`Pdf::view()->driver('dompdf')`);
- cambios en las migraciones de esquema (PKs ULID en todo el dominio Treasury);
- separación de directorios de tests, con `tests/TenantTestCase.php` como la
  clase base de contexto tenant;
- autenticación consolidada (`FinancieroUser` fue eliminado; el personal
  tenant usa `OfficeUser`);
- locale de la aplicación por defecto configurado a `es_CO` (español
  colombiano), con `lang/es_CO/` como el directorio de traducción activo;
- Laravel Wayfinder usado para la navegación de frontend en lugar de `route()`;
- claves de mensajes flash con namespace por portal (`admin.`, `office.`,
  `counter.`) para evitar fugas de sesión entre portales; `raw_error` eliminado
  de las props flash compartidas de Inertia;
- pipelines de generación masiva de estados de cuenta (account statement) y de
  facturas persuasivas/de cobro (controladores, rutas, páginas de frontend,
  exportaciones a Excel, registro de eventos) — no existe un pipeline separado
  de "factura masiva regular";
- portal Counter rediseñado con un sistema de diseño color esmeralda y una
  librería de componentes atómicos (`resources/js/counter/components/`);
- un **Financiero HTTP bridge**: financiero (el predecesor legacy de esta app,
  que sigue corriendo en paralelo bajo `financiero` para los dominios aún no
  migrados) y AMS ahora se integran mediante APIs HTTP autenticadas en lugar de
  acceder directamente a las bases de datos mutuas. Ver "Financiero Bridge"
  más abajo y `./brechas.md` §6 para el inventario completo;
- un dominio de plan de pagos `Agreement`/`AgreementInstallment`/`AgreementPayment`
  (acuerdos de pago por cuotas sobre deuda de impuesto predial), conectado al
  Financiero bridge — ver `./brechas.md` §7;
- ahora se usa directamente el `PersonalAccessToken` por defecto de Sanctum; el
  modelo personalizado anterior `App\Models\PersonalAccessToken` fue eliminado.

## Advertencia sobre el Working Tree

El working tree local puede contener cambios WIP no relacionados con la
documentación. No asumir que cada eliminación o archivo sin seguimiento
(untracked) representa la intención final del proyecto.

La documentación actual del proyecto vive bajo `docs/`. La carpeta `doc/`
anterior fue eliminada después de que sus notas útiles se migraran a este
conjunto de documentación.

## Dirección Estable

Estos elementos pueden tratarse con seguridad como la dirección de 0.2:

- nombre del producto: AMS, Accounting Management System;
- división en Admin (consola central) y los portales Office y Counter;
- división de frontend: `admin`, `office`, `counter`, `shared`;
- división de backend: Admin en `App\Http\Controllers`/`App\Models` (ya no
  existe `app/Admin`), `App\Office`, `App\Counter`;
- grupos de rutas Office/Counter tenant-aware, con interruptores de portal por
  entidad (`EnsurePortalIsEnabled`);
- grupo de rutas Admin de dominio central;
- nomenclatura de dominio en inglés para Treasury y Property Tax;
- cálculo de assessment de impuesto predial a través de servicios;
- `pages_` y `components_` como áreas temporales de espera para la migración;
- `main` como referencia histórica, no como destino para código nuevo.

## Inventario Actual de Rutas

### Admin

Archivo actual:

- `routes/admin/web.php`.

Rutas activas:

- `/` ruta de bienvenida;
- `/admin/login` rutas de autenticación desde `routes/admin/auth.php`;
- `/admin` dashboard protegido por `auth:admin`;
- `/admin/entities` y `/admin/entity-levels` (entidades, niveles e
  interruptores de portal) protegidas por `auth:admin`;
- `/admin/tenants` rutas de recurso protegidas por `auth:admin`.

Las rutas Admin se registran por cada dominio central.

### Office

Archivos actuales:

- `routes/office/web.php`;
- `routes/office/web/auth.php`;
- `routes/office/web/treasury.php`;
- `routes/office/web/human_resources.php`, `routes/office/web/authorization.php`
  y `routes/office/web/audit.php`;
- `routes/office/api.php` y `routes/office/ecollect.php`.

Inclusión activa de rutas web de Office:

- rutas de autenticación;
- rutas de Treasury;
- `GET /office/embed/login` (`EmbedLoginController`) — fuera de
  `auth:office` por diseño, ya que establece la sesión (ver "Financiero
  Bridge" más abajo).

La API de Office actualmente expone:

- `office.api.v1.ziggy`;
- `office.api.v1.electronic-payments.{ecollect,wompi}.webhook` y
  `office.api.v1.ecollect.*`; ambos grupos también siguen respondiendo en el
  alias legacy `/private/api/v1/...` (`office.api.legacy.v1.*`);
- `office.api.financiero.*` — ver "Financiero Bridge" más abajo.

Rutas de Treasury de Office activas (bajo el prefijo `office.treasury.`):

- `GET /office/treasury` — índice de treasury;
- `GET /office/treasury/property_tax` — índice de impuesto predial;
- CRUD de FiscalUnit + activeToggle;
- FiscalUnitValue store/update/destroy/activeToggle;
- CRUD de InterestRate (sin show) + activeToggle;
- Property index/show + trashedToggle + mainOwnerToggle;
- PropertyDataImportResult, recurso estilo CRUD + `.file`;
- Invoice index (plano) + `properties.invoices.*` anidado (index, create,
  store, show, destroy, trashedToggle, download);
- AccountStatement index (plano) + `properties.account_statements.*` anidado
  (index, create, store, show, download);
- MassAccountStatementGeneration index/create/store/show/download;
- PersuasiveInvoiceGeneration index/create/store/show + downloadXlsx +
  downloadBundle;
- Notification index (contraparte para el staff del flujo de
  notificación legal de Counter);
- Assessment: `properties.assessments.index`, `properties.assessments.create`
  (previsualización de cálculo), `assessments.show` — páginas Inertia reales,
  no eliminadas (ver "Office Frontend" más abajo);
- Grupo de settings (`property_tax_settings.*`): PropertyType,
  InterestDiscount, Statute, RateSetting, RateFilter, RateCap,
  IncentiveDiscount — todos excepto show + activeToggle; Statute/RateFilter/RateCap/RateSetting
  exponen además un endpoint `.debug` para previsualizar la evaluación contra
  datos de muestra.

`update_igac.index` ahora redirige al editor de mutaciones prediales v0.2
(`treasury.property_mutations.*`, ver `tesoreria-impuesto-predial.md`).
`predial_igac_updates.index` (embebida por las opciones de importación y
actualización IGAC de Financiero) redirige a las importaciones de datos IGAC.
Ya no hay páginas placeholder `treasury/ComingSoon`: se eliminaron la página y el
stub sin uso `cartera_predials`.
`EconomicDestinationController` existe pero no está conectado a ninguna ruta.

El archivo conserva un bloque grande de rutas legacy comentadas. Tratar ese
bloque solo como material de referencia.

### Financiero Bridge

Nuevo desde 2026-07-14 (ver `./puente-financiero.md` para la guía de la
feature — arquitectura y cómo extenderla — y `./brechas.md` §6 para el
progreso/brechas en un punto en el tiempo; el documento de diseño original es
`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md`).
financiero (el predecesor legacy de esta app) y AMS ahora se integran mediante
APIs HTTP autenticadas en lugar de acceder directamente a las bases de datos
mutuas:

- Guard `financiero_service` (`config/auth.php`), respaldado por
  `App\Models\FinancieroServicePrincipal` (esquema central, tokens de Sanctum
  con abilities delimitadas).
- `routes/office/api.php`, prefijo `/office/api/financiero`: endpoints de
  impuesto predial y nómina bajo
  `app/Office/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`.
- Flujo de embed-login: financiero emite un token de TTL corto mediante
  `EmbedTokenController`, luego `GET /office/embed/login` establece la
  sesión de AMS y redirige con `?embedded=1`.
- La dirección AMS-a-financiero (`FinancieroApiClient`, HTTP): todo lo que AMS le debe a
  Financiero es una fila del registro de contabilizaciones (comprobantes, reversas, copias
  de facturas, auditoría de planillas), que se reintenta hasta saber en qué terminó. Cada
  noche AMS compara lo que tienen los dos (`financiero_differences`); aprobar una corrección
  todavía no tiene pantalla. Solo `PayrollSheetController` lee aún la base de datos de
  Financiero, para una entidad cuyo Financiero no informa `open_years`, y
  `BridgeBoundaryTest` cuida que siga así.
- cliente del lado financiero (en el repo `ams/financiero`, no en este): un
  namespace `\AMS` (`ams/Client.php`, `ams/Auth.php`, `ams/Embed.php`,
  `ams/PropertyTax.php`, `ams/Payroll.php`, `ams/ApiException.php`,
  `ams/Helpers.php`) envuelve llamadas Guzzle a `/office/api/financiero/*`
  con un token bearer (`ams_service_token()`/`AMS_TOKEN`) y lanza
  `ApiException` ante cualquier fallo de transporte, respuesta no-2xx, o
  cuerpo no-JSON. financiero también expone una pequeña superficie entrante
  de vuelta hacia AMS (`api/forgiveness-vouchers.php`,
  `api/payroll-sheet-audit.php`, más el espejo
  transitorio `api/property-tax-liquidations.php` /
  `api/property-tax-liquidation-state.php` de facturas hacia `tesoliquidapredial*`), protegida
  por `ams_require_inbound_token()`, que verifica un token bearer compartido
  `AMS_INBOUND_TOKEN`. Ver `./brechas.md` §6 para el progreso actual de
  hardening y los puntos de código a los que todavía les falta manejo de
  errores.

### Counter

Archivo actual:

- `routes/counter/web.php`.

Rutas activas (todas bajo el prefijo de nombre de ruta `counter.`):

- `GET /` — inicio;
- rutas de autenticación ciudadana desde `routes/counter/auth.php`;
- `GET /predial` — índice de impuesto predial;
- `GET /predial/buscar` — búsqueda de predios;
- `GET /predial/{property}` — detalle del predio;
- `POST /predial/{property}/pagar` — iniciar pago electrónico;
- `GET /pago/{electronicPayment}` — resultado del pago;
- `GET /predial/{property}/facturas/{invoice}/descargar` — descarga de
  factura;
- `GET /predial/{property}/estados/{account_statement}/descargar` — descarga
  de estado de cuenta.

Las rutas de Counter son tenant-aware.

## Inventario Actual de Frontend

### Admin Frontend

Entry actual:

- `resources/js/admin.ts`.

El árbol actual incluye:

- layout por defecto;
- página de bienvenida;
- página de dashboard;
- página de login de autenticación;
- páginas de tenant create/edit/index/form;
- tipos de admin user y tenant.

### Office Frontend

Entry actual:

- `resources/js/office.ts`.

Las páginas actualmente migradas incluyen:

- índice de Treasury;
- Property index y show;
- Invoice index (plano) y facturas de predio anidadas (create, show);
- índice de estado de cuenta (plano) y estados de cuenta de predio anidados
  (create, show);
- generación masiva de estados de cuenta (index, create, show);
- generación de facturas persuasivas (index, create, show) — nota: este árbol
  de páginas fue renombrado de "mass invoice generation" el 2026-07-08; no
  existe una feature separada de factura masiva regular (ver `./brechas.md` §2);
- páginas de Assessment
  (`resources/js/office/pages/treasury/assessments/{Index,Show}.vue`);
- páginas de settings de Treasury: unidades fiscales, tasas de interés,
  descuentos de interés, tipos de predio, estatutos, configuraciones de
  tarifa, filtros de tarifa, topes de tarifa, descuentos por incentivo.

Nota: las páginas de Assessment fueron reintroducidas como páginas reales
orientadas al staff (commit `6fee31ab`, 2026-07-15) — una versión anterior de
este documento decía que habían sido eliminadas y plegadas en los flujos de
invoice/account-statement; eso ya no es exacto. `AssessmentController`, bajo
`app/Office/Http/Controllers/Treasury/PropertyTax/`, renderiza `Index.vue`
(listado + previsualización de cálculo) y `Show.vue` (desglose de detalle).
Existe un segundo `AssessmentController` separado bajo
`app/Office/Http/Controllers/Api/Financiero/PropertyTax/` — un endpoint JSON
para el Financiero bridge, no un controlador de página. No confundir los dos.

Páginas transicionales actuales:

- `resources/js/office/pages_`.

El layout de Office soporta modo embebido. Toda la navegación usa objetos de
acción de Wayfinder importados desde `@/actions/`.

### Counter Frontend

Entry actual:

- `resources/js/counter.ts`.

Las páginas actualmente migradas incluyen:

- inicio;
- login/registro de autenticación;
- índice, detalle y resultado de pago de impuesto predial;
- placeholder de settings/perfil.

Páginas transicionales actuales:

- `resources/js/counter/pages_`.

Una librería de componentes atómicos vive en `resources/js/counter/components/`.
Son componentes del sistema de diseño específicos de Counter (tema de color
esmeralda): `Navbar`, `Footer`, `PageContainer`, `PropertyCard`,
`StatusBadge`, `CounterPaginator`, `SearchInput`, `TabNav`, `FieldGroup`,
`FloatingInput`, `SubmitButton`, `PayButton`, `BackLink`, `Badge`,
`DetailItem`, `DetailList`, `InlineAlert`, `LoadingSpinner`, `BrandBar`,
`ResourceCards`, `FeatureGrid`, `AppCard`.

El portal usa `formatRateType()` desde `resources/js/counter/` para etiquetas
en español sobre los slugs de tipo de tarifa conocidos.

## Inventario Actual de Backend

### Admin Backend

El backend actual de Admin (en `App\Http\Controllers`, `App\Models`, etc.) es
principalmente gestión de tenants y entidades:

- `AdminUser`;
- controlador de autenticación admin;
- controlador de dashboard;
- controladores de tenant, entidad (`Entity`) y nivel de entidad;
- middleware de Inertia admin;
- requests de tenant create/update.

### Office Backend

El backend actual de Office contiene:

- usuarios tenant (`OfficeUser`);
- modelos, controladores, jobs, helpers, servicios y policies de Treasury;
- modelos/controladores de parsing de planillas de nómina de Recursos Humanos
  (delgados — el parsing/aprobación completo de nómina permanece en
  financiero; ver `./brechas.md` §0);
- controladores de procesamiento de pagos;
- servicios de cálculo de Treasury;
- modelos de Agreement/plan de pagos (`Agreement`, `AgreementInstallment`,
  `AgreementPayment`) — ver `./brechas.md` §7;
- un subárbol de API del Financiero bridge
  (`app/Office/Http/Controllers/Api/Financiero/`) — controladores JSON
  consumidos por financiero, no por las propias páginas Vue de AMS; ver
  "Financiero Bridge" más arriba.

Treasury en Office es la superficie WIP más importante.

### Counter Backend

El backend actual de Counter contiene:

- modelo de usuario ciudadano (`CounterUser`);
- controladores de autenticación ciudadana;
- controlador de inicio;
- controlador de página de impuesto predial;
- controlador de página de pago electrónico (placeholder, siendo conectado
  junto con los nuevos servicios de pago electrónico);
- middleware de Inertia de Counter;
- transformador de datos sensibles.

Las páginas de impuesto predial de Counter actualmente consultan modelos de
Treasury de Office. Esto debería revisarse a medida que los payloads de Counter
maduren.

## Inconsistencias Conocidas

Estas inconsistencias son conocidas y no deben replicarse en trabajo nuevo:

- algunos archivos de rutas contienen grupos de rutas 0.1 comentados (tratar
  solo como referencia);
- algunos archivos son placeholders vacíos (`EconomicDestinationController`,
  el modelo `Forgiveness`, el modelo `ClearanceCertificate`);
- algunos métodos retornan `back()` porque la implementación no está migrada;
- quedan algunos nombres de clase en español antiguos en policies, jobs,
  helpers y páginas transicionales;
- los controladores legacy (`FacturaMasivaController`,
  `CarteraPredialController`, `PrescripcionController`, `PazYSalvoController`,
  `UpdateIgacController`, `PredialIgacUpdateController`) todavía existen en el
  codebase; ninguna ruta v0.2 los invoca — no conectar una ruta directamente a uno de estos
  controladores como atajo, construir en su lugar el reemplazo nativo de v0.2
  (`NotificacionesController` ya fue completamente reemplazado de esta manera
  — ver `./brechas.md` §2 — tratarlo como el modelo a seguir, no como un
  ejemplo todavía abierto);
- el manejo de webhooks vive en
  `App\Office\Http\Controllers\Api\{Ecollect,Wompi}WebhookController`,
  correctamente namespaced y conectados a
  `office.api.v1.electronic-payments.{ecollect,wompi}.webhook` — el estado anterior de
  namespace incorrecto/sin conectar está resuelto, pero
  `WompiElectronicPaymentService::updateElectronicPayment()` todavía es un
  stub vacío (ver `./brechas.md` §3);
- varios puntos de código legacy todavía usan `tenant()->legacyDatabase()`
  directamente en lugar del nuevo Financiero HTTP bridge
  (`PropertyTaxBarcodeService`, `PazYSalvoController`, `PrescripcionController`,
  `PayrollSheetController`, `PredialTransactionContabilidad`,
  `ContabilidadPrescripcion` — ver
  `./brechas.md` §6);
- los tests tienen cobertura parcial — ver la sección de testing de
  `./brechas.md` para más detalles.

## Áreas Actuales de Alto Riesgo

### Exposición de Datos Públicos

Las rutas de predios de Counter trabajan con modelos de Treasury de Office. Existe
redacción sistemática de PII (`App\Services\PiiRedactor`,
`HasPiiFields`, `PiiMaskType`, auto-activada en las rutas de Counter mediante el
middleware `RedactPiiOnCounterRoutes` — ver `./brechas.md` §5 para el mecanismo
completo), y `PropertyOwner` está etiquetado y redactado en las páginas de
búsqueda/detalle de predio y en el listado de notificación legal. Pero **no es
automático para cada campo de cada modelo** — requiere que cada controlador
llame explícitamente a `$this->redactor->redact(...)` sobre lo que retorna.
Cualquier cambio que agregue una nueva ruta de Counter que serialice
`Property`/`PropertyOwner` (o que agregue nuevos campos sensibles a
`PropertyOwner::piiFields()`) debe recordar hacer el mismo paso de redacción;
no hay ninguna garantía en tiempo de compilación ni automática. Ver
`./brechas.md` §5.

### Límites del Cálculo de Impuesto Predial

El cálculo del impuesto predial está dividido entre servicios de orquestación
y calculadoras puras. Los controladores deben invocar
`PropertyTaxCalculationService`; no deben instanciar calculadoras directamente
ni persistir a mano los detalles del assessment. Las calculadoras bajo
`app/Office/Calculators/Treasury/PropertyTax` deben recibir objetos
explícitos de contexto/resultado y no deben cargar modelos ni mantener estado
mutable por cálculo.

### Contexto Tenant

Las rutas de Office y Counter son tenant-aware. Los commands, jobs, rutas Admin y
tests pueden no serlo. Confirmar la inicialización del tenant antes de
consultar modelos tenant.

### Dependencia de Helpers Legacy

Helpers legacy como `Liquidacion` siguen presentes para la transición. El
comportamiento de cálculo nuevo no debe depender de ellos, salvo que se esté
comparando o haciendo de puente explícitamente con el comportamiento anterior.

### Namespacing de Claves Flash

Los mensajes flash deben configurarse con el prefijo del portal para llegar
al frontend (por ejemplo, `session()->flash('office.success', ...)` para
rutas de Office). Configurar una clave flash sin prefijo hará que no aparezca en
las props de Inertia de ningún portal. La clase base
`HandleInertiaRequestsBase` lee `{$this->flashPrefix}error`,
`{$this->flashPrefix}warning`, `{$this->flashPrefix}success`,
`{$this->flashPrefix}info`.

## Ubicación Actual de la Documentación

Usar `docs/` para la guía interna de desarrollador de 0.2 bajo control de
versiones. La carpeta de documentación antigua fue retirada; agregar la
documentación nueva del proyecto aquí, salvo que una tarea esté creando
explícitamente un artefacto generado separado o un área de trabajo temporal.
