# Impuesto Predial — Informe de Brechas de QA v0.1 vs v0.2

Generado mediante una auditoría de código fresca contra `main:app/Helpers/Tesoreria/Liquidacion.php` y
`main:app/Http/Controllers/Tesoreria/`. Última actualización 2026-06-17. Priorizado 2026-06-17.
Reauditado y actualizado 2026-07-02. Reauditado y actualizado 2026-07-20 contra
el código en el commit `ebd800db` — varios puntos de abajo se cerraron entre el 2026-07-07
y el 2026-07-19 (código de barras GS1-128, reconstrucción de PersuasiveInvoice,
endurecimiento del webhook de Ecollect) y se agregó una nueva integración de bridge de
Financiero + el dominio Agreement/plan de pagos que este informe no rastreaba antes (ver §6
y §7). Reauditado el 2026-07-27 con una pasada completa de QA de backend (motor de cálculo,
generación de documentos, flujos de pago, bridge de Financiero, rutas públicas/de personal,
PII y la suite de pruebas real) — se agregaron varios hallazgos nuevos de seguridad y corrección
no rastreados antes (ver §9), se corrigió una conclusión previa en §5 (la afirmación de la
sección de redacción de PII sobre `downloadBatch()` era incorrecta), y se confirmaron cerrados
y marcados dos puntos obsoletos de listas de verificación/tablas (§1, §8). Seguimiento el mismo
día (2026-07-27): se corrigieron todos los hallazgos de §9, incluyendo un bug más serio
encontrado solo al diagnosticar la causa raíz de una falla de prueba durante la corrección — la
autenticación por bearer-token de `financiero_service` estaba completamente no funcional para
solicitudes HTTP reales (ver la entrada "newly discovered during the fix pass" de §9). Los dos
puntos de PII de `LegalNotificationController` fueron confirmados por producto como
intencionales (datos de aviso legal de dominio público), no brechas, y §5 fue corregido en
consecuencia. Sesión 2026-08-12: una discrepancia en el total de liquidación reportada por un
usuario en un predio real del tenant `dorado` se rastreó hasta tres bugs de migración en
`MigrateDFU.php` que afectan específicamente al tipo de tasa "property" (predial) — los tres se
corrigieron el mismo día (ver §10).

## Brechas que Bloqueaban la Migración — cerradas el 2026-07-20

Los cuatro puntos señalados en la sesión anterior como necesitados de una migración de esquema
ahora están resueltos (verificado mediante inspección directa de código/pruebas, no por
inferencia):

1. **Certificado de paz y salvo (`property_tax_clearance_certificates`)** — LISTO.
   Migración extendida con `property_id` (FK → `properties`), `consecutive`,
   `valid_until`, `purpose`. Construcción completa: modelo `ClearanceCertificate`
   (relaciones `property()`/`issuer()`), `ClearanceCertificateController`
   (index/create/store/show/download/annul/restore, anidado bajo
   `properties.clearance_certificates`), páginas Vue bajo
   `resources/js/office/pages/treasury/properties/clearance-certificates/`,
   vista PDF (`pdf.treasury.property-tax.ClearanceCertificate`). El nombre/cargo
   del firmante vienen de los parámetros de documentos prediales de AMS
   (`DocumentSetting`, desde el 2026-11-15), importados una vez desde
   `firmaspdf_det WHERE idfirmas = 8` de financiero con `treasury:import-document-settings`. `MigrateDFU::migrateClearanceCertificates()`
   se actualizó para poblar las nuevas columnas a partir del blob JSON
   `paz_y_salvos.data` de v0.1. Pruebas:
   `tests/Office/Feature/ClearanceCertificateControllerTest.php`.
2. **Condonación de deuda (`property_tax_forgiveness`)** — LISTO, con un añadido
   más allá del alcance original: cada condonación nueva ahora **requiere un
   documento probatorio de auditoría cargado** (PDF/imagen, almacenado vía
   `Storage`, columnas `document_path`/`document_filename` — nulas a nivel de
   BD para que las filas migradas históricamente por DFU, que nunca tuvieron
   uno, no violen una restricción NOT NULL; `MigrateDFU` registra una nota
   informativa por fila migrada en vez de una advertencia bloqueante).
   Migración extendida con `property_id` (FK → `properties`, **no**
   `invoice_id` — el propio v0.1 eliminó esa FK en una migración posterior a
   favor de una forma desacoplada), `years` (json), `amount`,
   `resolution_number`, `consecutive`, las dos columnas de documento.
   `forgiven_at` fue **eliminado** (redundante con `created_at`). Construcción
   completa: modelo `Forgiveness`, `ForgivenessController` (agrega
   `downloadDocument()`), páginas Vue con un campo de archivo obligatorio,
   vista PDF. El comprobante contable ahora se envía a Financiero mediante un
   nuevo endpoint dedicado (`api/forgiveness-vouchers.php` +
   servicio `FinancieroForgivenessVoucher`), no bloqueante. Pruebas:
   `tests/Office/Feature/ForgivenessControllerTest.php`.
3. **Campos ambientales de `Statute`** — **ya estaba resuelto antes de que
   comenzara esta sesión; la nota previa "NEXT SESSION" estaba obsoleta.**
   `RateSetting` (`type=environmental`) más el endpoint del bridge
   `ConceptController::environmental()` ya reemplazan la búsqueda legacy
   de `estatutos.ambiental_*`/`vigencia_hasta` — confirmado con pruebas
   (`tests/Office/Feature/Api/Financiero/ConceptControllerTest.php`) y
   confirmado en uso activo por
   `financiero/tesoreria/reconocimiento_predial/buscar/teso-reconocimientoPredial.php`
   vía `AMS\PropertyTax::getEnvironmentalRateSetting()`. Nunca hizo falta un
   cambio de esquema en `Statute` — el recargo ambiental vive en
   `RateSetting`, igual que `fire_department`/`street_lighting`.
4. **`PayrollOperatorSetting`** — **descartado por decisión explícita**, no
   construido. Reevaluado en esta sesión: mantener `payroll_operator` en el
   blob JSON `tenants.data` central (comportamiento actual) se consideró más
   simple que levantar una nueva tabla con alcance tenant para una única
   configuración de bajo tráfico. Sin migración, sin modelo, sin cambio de
   controlador. Si esto se retoma más adelante, empezar por
   `PayrollOperatorSettingController`
   (`app/Office/Http/Controllers/Api/Financiero/HumanResources/PayrollOperatorSettingController.php`).

Limpieza no relacionada realizada en la misma sesión: el bridge genérico
de auditoría (`api/audit-entries.php`, usado solo por
`PayrollSheetController` para entradas de auditoría de "planilla de nómina
subida/anulada") fue reemplazado por un `api/payroll-sheet-audit.php` +
servicio `FinancieroPayrollSheetAudit` acotados y de propósito específico,
siguiendo la convención de endpoint de propósito único usada en todo el resto
del bridge. Desde el 2026-12-31 la entrada es una fila del registro de
contabilizaciones, guardada junto con la carga o la anulación.

**Brecha de `raw_planillas` — cerrada el 2026-07-21.** La tabla faltante
señalada previamente resultó ser una brecha mayor que "agregar una
migración": las tablas de respaldo `raw_planillas`/
`hum_operadores_planillas_det` estaban completamente ausentes del esquema
tenant, y las páginas Vue
(`resources/js/private/pages_/HumanResources/PayrollSheets/*`) estaban
muertas — sentadas en el área de cuarentena huérfana `pages_/`, referenciando
un layout y un helper global `$meses` que ya no existen. Reconstrucción
completa: nuevas tablas `payroll_sheets`/`payroll_sheet_entries` (nombres en
inglés en todo momento — `vigencia→fiscal_year`, `mes→month`,
`operador→operator`, `aprobada→approved`, `documento` dividido en
`identification_number` + `identification_type` con valor por defecto
`'cc'`, siguiendo el patrón `identification_type`/`identification_number` ya
usado en `office_users`), las tres clases de parser (SOI/Asopagos/Aportes en
Línea) actualizadas a los nuevos nombres de columna, páginas Vue en vivo
reconstruidas bajo `resources/js/office/pages/human-resources/payroll-sheets/`.
Dos bugs reales encontrados y corregidos en el proceso: `PayrollSheet::user()`
no tenía un argumento de FK explícito (resolvía silenciosamente a la columna
equivocada), y el guardián "ya aprobada" de `PayrollSheetController::destroy()`
leía un atributo `is_aprobada` inexistente y nunca se activaba realmente — se
reemplazó por un accesor `is_approved` real. El contrato del bridge
financiero↔AMS (`RawPayrollSheetController`, `ams/Payroll.php` de financiero,
y el consumidor de validación de nómina en `Validar.php`) se actualizó en
paralelo ya que era un llamador activo, no un stub.
`MigrateDFU::migratePayrollSheets()` migra las filas históricas (solo
metadatos — DFU no tiene acceso al sistema de archivos de la app origen, así
que los `.xlsx` originales no se copian, coincidiendo con la limitación ya
documentada de la migración de logo/firma del tenant). Pruebas:
`tests/Office/Feature/PayrollSheetControllerTest.php`,
`tests/Office/Feature/Api/Financiero/RawPayrollSheetControllerTest.php`.

Candidato de menor confianza, aún no confirmado: migrar la configuración de
banco/código de barras de `PropertyTaxBarcodeService` fuera de
`codigosbarras` (BD legacy) *podría* necesitar una nueva tabla de
configuración del lado de AMS si la dirección de la corrección es "ajuste
nativo de v0.2" en vez de "leer vía el bridge" — verificar qué dirección se
elige antes de asumir que aquí también hace falta una migración (ver §2).

---

## 0. Paridad de Funcionalidades a Nivel de Módulo (ams-main vs v0.2)

Una auditoría fresca del repositorio completo de `../ams-main` (v0.1) confirma
que el límite de módulos es más angosto que "todo lo que un ERP municipal
podría hacer" — el propio v0.1 solo ofrece tres dominios reales más el
andamiaje de plataforma/tenant:

- **Tesorería / impuesto predial** — 26 controladores, 31 modelos, 13 jobs.
  Este es el dominio que el resto de este informe rastrea en detalle. v0.2 ha
  portado la gran mayoría (ver §1–§5 más abajo).
- **Gestión Humana / nómina** — 1 controlador, 2 modelos, 3 parsers de
  formato de nómina (SOI, Asopagos, Aportes en Línea), un flujo de
  aprobación, sin integración contable. **v0.2 no reimplementa este módulo.**
  Según el plan del bridge Financiero
  (`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md`), la
  dirección deliberada de v0.2 es dejar a financiero como el sistema de
  registro para nómina y conectarse a él vía
  `RawPayrollSheetController`/`PayrollOperatorSettingController` (endpoints
  HTTP mayormente de lectura bajo `/office/api/financiero/payroll/*`) en vez
  de portar `RawPlanilla`, `HumOperadoresPlanillasDet`, o las tres clases de
  parser a modelos de AMS 0.2. Esta es una decisión de alcance intencional,
  no un descuido — pero significa que el nombre de módulo `HumanResources` de
  `naming-and-language.md` y el punto "raw payroll sheet parsing" de
  `project-orientation.md` describen una porción más delgada que el conjunto
  real de funcionalidades de nómina de v0.1. Tratar la paridad total de
  nómina como fuera de alcance salvo que una tarea lo pida explícitamente.
- **Plataforma central / multi-tenancy** — CRUD de tenants, dominios,
  aislamiento de base de datos por tenant. Ya reemplazado por la consola Admin
  de v0.2 + la integración de Stancl Tenancy; sin brecha.
- **Placeholders del portal público** — v0.1 registró pero nunca implementó
  `/impuesto_industria_comercio` (impuesto de industria y comercio),
  `/servicios_publicos` (servicios públicos), `/inscripcion`, `/presentacion`
  (presentación electrónica). Estas eran páginas stub también en v0.1, no
  funcionalidades reales — su ausencia en v0.2 no es una regresión y no debe
  rastrearse como una brecha salvo que la dirección de producto las agregue
  como alcance nuevo.
- **No existen otros dominios en ams-main** — no hay un módulo de
  contabilidad general, presupuesto, inventario/almacén, ni BI/reportería
  contra el cual comparar. El alcance de v0.2 (Treasury/PropertyTax primero,
  HumanResources delgado, todo lo demás conectado vía bridge a financiero)
  coincide con la huella real de v0.1; no es accidentalmente más angosto que
  el sistema legacy.

---

## 1. Motor de Cálculo

### PARCIAL — `administrative_charge` (cargo administrativo del recibo) — posible doble cobro multi-estatuto

**v0.1:** `liquidar_avaluo()` lee `$estatuto->recibo_caja` y lo suma a
`total_liquidacion`.

**v0.2 (corregido 2026-07-20):** Esto se registró previamente como
totalmente ausente bajo el nombre `recibo_caja` — eso era incorrecto. Existe
como `administrative_charge` (decimal anulable) en `Statute`, y se aplica
correctamente solo en la capa de generación de documentos, nunca en
`FiscalYearAssessmentCalculator`: `PropertyTaxDocumentGenerationService::resolveAdministrativeCharge()`
se llama una vez por documento (invoice, account statement, authorized
invoice, persuasive invoice — confirmado una llamada por método `generate*()`,
no por assessment) y el resultado se suma una sola vez al `amount` de ese
documento.

**Pregunta abierta — posible bug:** `resolveAdministrativeCharge()`
(`PropertyTaxDocumentGenerationService.php:111`) suma `administrative_charge`
a través de **todos los estatutos únicos** que cubren los assessments del
documento:

```php
collect($assessments)->map(fn ($a) => $a->statute)->filter()->unique('id')
    ->sum(fn ($s) => (float) ($s->administrative_charge ?? 0));
```

Si un documento (p. ej. un account statement) abarca años fiscales regidos
por dos estatutos distintos, esto cobra la tarifa **una vez por cada
estatuto distinto**, no una vez por documento. Un método hermano,
`resolveLatestStatute()` (usado para resolver fecha de vencimiento/mora), ya establece el patrón de elegir un único estatuto — el más reciente
— en lugar de agregarlos todos. No está claro si sumar aquí es intencional
(cada período de estatuto genuinamente vuelve a cobrar la tarifa) o un bug
con forma de copy-paste que debería en cambio leer `administrative_charge`
de `resolveLatestStatute()`.

**Corrección:** Antes de cambiar nada, escribir una prueba que ejercite un
documento multi-año-de-estatuto y fije el total esperado, contrastado contra
el comportamiento de `Liquidacion` de v0.1 (o confirmación de
producto/negocio) — no asumir ninguna de las dos interpretaciones. Luego,
dejar la suma como está (documentando por qué) o cambiarla para leer
únicamente de `resolveLatestStatute()`.

---

### CERRADO — Tope de tasa: detección de cambio de predio

**v0.1:** `do_norma_predial()` omite el tope cuando `area_construida` cambió
de cero a positivo, o cuando el año del registro de información del predio
no coincide con el año fiscal que se está liquidando.

**v0.2:** `RateCapCallables::law44of1990()` delega en `isNewConstruction()`,
que detecta la condición de construcción nueva y devuelve `false` para
omitir el tope.

---

### CERRADO — Tope de tasa: exención por destinación económica ('R', 'S')

**v0.1:** `do_norma_predial()` omite el tope cuando `predio_destino_economico`
es `'R'` o `'S'`.

**v0.2:** `RateCapCallables::law1995of2019()` verifica
`$context->record->economic_destination_code` contra `['R', 'S']` y devuelve
`false` para omitir el tope. `law44of1990` se aplica primero mediante un
valor de prioridad menor en el registro `RateCap`.

---

### CERRADO — Tope de tasa: retrospección multianual (figuraba como ABIERTO)

**v0.1:** `liquidacion_anterior()` recurría hasta 30 años atrás para
encontrar un assessment previo válido.

**v0.2:** Mira exactamente un año atrás. Si el año N−1 no tiene assessment,
el tope se omite.

**Cambio intencional:** La retrospección recursiva era un workaround para
una falla de persistencia de datos de v0.1 — los assessments pagados no se
persistían de forma confiable. Dado que v0.2 persiste los assessments
pagados correctamente, solo se necesita el assessment persistido
inmediatamente anterior para inicializar el tope. Si no existe ninguno, no
hay historial de deuda y el tope es legítimamente un no-op.

---

### PARCIAL — Derivación del mes de inicio de intereses

**v0.1:** Los intereses empiezan el mes después de que termina el último
período de descuento por incentivo activo. Cae por defecto a enero si no
existe ningún período.

**v0.2:** `PropertyTaxCalculationContextResolver::getInterestStartDate()` lee
el campo estático `interest_start_month` del estatuto.

**Cambio intencional:** El campo estático es el diseño previsto para v0.2 —
los administradores lo fijan explícitamente en vez de derivarlo
automáticamente. El riesgo es que extender un período de descuento sin
actualizar el estatuto haga que los intereses empiecen desde el mes
equivocado.

**Mejora aún pendiente:** Agregar una validación/advertencia de consistencia
que marque cuando `interest_start_month` diverge de la fecha de fin del
último período de descuento por incentivo activo.

---

### CERRADO — `getDueDate()` hardcodeado

**v0.1:** Fecha de vencimiento calculada a partir del año fiscal y de las
reglas del calendario de pagos.

**v0.2:** `PropertyTaxDueDateResolver::resolve()` se inyecta en
`PropertyTaxDocumentGenerationService` y calcula la fecha de vencimiento
usando la siguiente prioridad: deuda de año anterior → vence de inmediato;
descuento por incentivo activo → fin del mes de descuento; en caso contrario
→ último día antes de `interest_start_month`. Cae por defecto a `now()->addDays(30)` solo cuando no hay
assessments presentes.

---

### CERRADO — Silenciamiento de excepciones en `resolveInterestCalculator()`

**v0.2:** Se eliminó el bloque `catch (\Exception)` desnudo.
`resolveInterestCalculator()` ahora llama a `LateInterestCalculator::fromDates()`
directamente sin try/catch, permitiendo que los errores de configuración se
propaguen y lleguen a los llamadores.

---

### CERRADO — `\RuntimeException` genérica en `resolveRateSettings()`

**v0.2:** Ahora lanza `PropertyTaxCalculationException` en caso de tipo de
tasa duplicado, consistente con el resto del motor.

---

### CERRADO — Filtro rural/urbano de alumbrado público

`RateFilterType::PROPERTY_TYPE_MATCHES` y
`RateFilterCallables::propertyTypeMatches` son el equivalente en v0.2.
Dirigido por datos mediante configuración de filtro de tasa en vez de flags
hardcodeados.

### CERRADO — Flags de desactivación forzada

`PropertyTaxCalculationService::calculate()` acepta los parámetros booleanos
`$interest_enabled`, `$incentive_discount_enabled`,
`$interest_discount_enabled`, que fluyen hacia `CalculationContext`.

### CERRADO — Omisión de años fiscales pagados

`resolveContexts()` filtra con `->whereNull('paid_at')`.

### CERRADO — Deuda de año anterior bloqueando el descuento por incentivo

`PropertyTaxCalculationContextResolver::hasPriorDebtBlockingIncentiveDiscount()`
consulta registros no pagados con `fiscal_year < $record->fiscal_year` y
verifica `$statute->has_incentive_discount_on_debt`.

---

## 2. Generación de Documentos

### PARCIAL — PDF de Invoice + código de barras GS1-128

**v0.1:** `FacturaPredialController::store()` generaba un código de barras
GS1-128 y lo persistía en la columna JSON `data`. `show()` transmitía una
vista DomPDF.

**v0.2:** `InvoiceController::download()` transmite una vista blade
`pdf.treasury.property-tax.Invoice` renderizada con DOMPDF.
`App\Office\Services\Treasury\PropertyTaxBarcodeService::generate()`
construye el código de barras GS1-128 (`barcode_bytes` crudo,
`barcode_string` legible por humanos) con el prefijo y el código de entidad
de los parámetros de documentos prediales de AMS (`DocumentSetting`,
importados una vez desde `codigosbarras` tipo 01 de Financiero); sin ambos
valores no se genera código de barras. `PropertyTaxDocumentGenerationService` lo llama y persiste
ambos campos en `Invoice` al momento de la generación;
`resources/views/pdf/treasury/property-tax/partials/invoice-content.blade.php`
lo renderiza vía `DNS1DFacade::getBarcodePNG()`.

**Se mantiene PARCIAL (no CERRADO) según la revisión del 2026-07-20:** el
código de barras en sí funciona, pero la configuración de
banco/código-de-barras lee directamente de `tenant()->legacyDatabase()` en
vez de pasar por el bridge HTTP de Financiero (§6). Esto debería migrarse a
un endpoint del bridge (o a una configuración nativa de v0.2) en vez de
dejarse como un adaptador permanente de BD legacy — rastrear junto con los
demás sitios de llamada a `legacyDatabase()` en §6.

---

### PARCIAL — Exportación de account statement + corrección de `store()`

**v0.1:** `EstadoCuentaController` tenía una acción `export` dedicada para
descarga en CSV.

**v0.2:** `AccountStatementController::store()` ahora enruta correctamente a
través de `PropertyTaxDocumentGenerationService::generateAndPersistAccountStatementForProperty()`.
`download()` está implementado y transmite un PDF renderizado con DOMPDF.

**Brecha restante (actualizada 2026-07-20):** Todavía no hay un método
`export` de hoja de cálculo. Según la dirección de producto, esto debe
lanzarse como **XLSX, no CSV** — siguiendo el mismo patrón ya establecido por
`MassPersuasiveInvoiceExport` (exportación XLSX en línea junto con el bundle
PDF, sin un paso/job de exportación separado; ver la entrada de la persuasive
invoice más abajo y `treasury-property-tax.md`).

**Corrección:** Agregar una acción `export` en XLSX a
`AccountStatementController`, modelada según el enfoque de
`MassPersuasiveInvoiceExport` en lugar de reintroducir un exportador
específico de CSV.

---

### CERRADO — Certificado de paz y salvo (Paz y Salvo)

**v0.1:** CRUD completo + salida DomPDF con consulta de firma desde la BD
legacy.

**v0.2 (cerrado 2026-07-20):** Implementación completa nativa de v0.2
construida: modelo `ClearanceCertificate` (`property_id`, `consecutive`,
`valid_until`, `purpose`, relaciones `property()`/`issuer()`),
`ClearanceCertificateController` (anidado bajo
`properties.clearance_certificates`: index/create/store/show/download/annul/restore),
páginas Vue bajo
`resources/js/office/pages/treasury/properties/clearance-certificates/`,
vista PDF
(`resources/views/pdf/treasury/property-tax/ClearanceCertificate.blade.php`).
El nombre/cargo del firmante mostrado en el PDF son parámetros de documentos
prediales de AMS (`DocumentSetting`, desde el 2026-11-15), importados una vez
desde `firmaspdf_det WHERE idfirmas = 8` de Financiero, igual que el
`treasurer_name` que imprimen las facturas persuasivas. `PazYSalvoController` (el antiguo controlador legacy que
referencia clases de modelo inexistentes, hoy en el bloque comentado de `routes/counter/web.php:31-95`)
permanece como código muerto/comentado, sin tocar. Pruebas:
`tests/Office/Feature/ClearanceCertificateControllerTest.php`.

---

### CERRADO — Factura persuasiva (Notificaciones / cobro persuasivo)

**v0.1:** `NotificacionesController` con rutas de PDF individual y masivo
bajo `/notificaciones`, leyendo la tabla `facturas_masivas` poblada
externamente; `FacturaPersuasivaController` para cartas de cobro.

**v0.2:** Reconstruido desde cero según los patrones de v0.2 en vez de
descomentado desde el controlador legacy (commit `e3b7f21e`, 2026-07-09, y
`6fee31ab`, 2026-07-15):

- Los modelos `PersuasiveInvoice`/`PersuasiveInvoiceGeneration`
  (`app/Office/Models/Treasury/PropertyTax/`) reemplazan al modelo
  `PersuasiveNotice` anterior, que fue eliminado por completo — la página
  pública "Notificaciones Jurídicas" lee `PersuasiveInvoice` directamente en
  vez de un modelo de aviso separado.
- `PersuasiveInvoiceGenerationController` (de cara al personal,
  `office.treasury.persuasive_invoice_generations.*`:
  index/create/store/show/downloadXlsx/downloadBundle) más el job
  `GenerateMassPersuasiveInvoices` y la exportación en línea
  `MassPersuasiveInvoiceExport` (el XLSX siempre se produce junto con el
  bundle PDF, sin un paso de exportación separado).
- `App\Counter\Http\Controllers\Page\LegalNotificationController` publica las
  facturas generadas masivamente como actos oficiales de liquidación bajo
  `/notificaciones` (búsqueda + descarga de PDF individual/por lote) — el
  reemplazo de cara al público del antiguo `NotificacionesController`.
- Todos los archivos generados viven bajo `private/persuasive-invoices/{id}/`
  vía `Storage::disk('local')`.

**Nota restante:** los años fiscales en una persuasive invoice deben ser
consecutivos e incluir el año más reciente con deuda pendiente; ver "Persuasive
Invoice Rules" de `treasury-property-tax.md` para el comportamiento de
agregación.

---

### CERRADO — Condonación de deuda (Prescripción)

**v0.1:** CRUD sobre una instantánea JSON del estado de cuenta del predio; las
vigencias seleccionadas se marcaban `pagado` (indistinguibles de las pagadas) y
un comprobante tipo 18 se escribía directamente en Financiero. Sin regla de
elegibilidad ni anulación.

**v0.2 (cerrado 2026-07-20, completado 2026-10-25):** `Forgiveness`
(`property_tax_forgiveness`) creado mediante
`PropertyTaxSettlementDocumentService::createForgiveness()`:

- El personal selecciona vigencias pendientes de la liquidación del predio; el
  monto es el total de las liquidaciones vinculadas
  (`property_tax_assessments_documents`), nunca digitado.
- La autoriza el documento soporte cargado (obligatorio); no hay motivo
  digitado, y `resolution_number` solo se llena en filas importadas por
  `migrate:dfu`. `created_by` registra al usuario responsable, y el registro de
  auditoría cubre el documento y cada registro saldado.
- Salda sus vigencias mediante `property_records.settled_by` (ver "Vigencias
  saldadas" abajo), así que salen de toda pantalla de deuda. Anularla reabre
  exactamente esas vigencias y reversa el comprobante; restaurarla las
  verifica primero.
- Se aplica el artículo 817 del Estatuto Tributario
  (`PropertyTaxStatuteOfLimitations`): una vigencia prescribe cinco años
  después del `interest_start_month` de su estatuto, y solo las vigencias que
  cumplen ese plazo pueden incluirse en una prescripción.
- Comprobante: tipo 18, una línea por vigencia y concepto, enviado por
  el registro de contabilizaciones mediante `api/forgiveness-vouchers.php`
  (reversa: `api/forgiveness-voucher-reversal.php`).

El código muerto heredado `PrescripcionController`/`ContabilidadPrescripcion`/
`pages_/Prescripcions` se eliminó. Pruebas: `ForgivenessControllerTest`,
`PropertyRecordSettlementTest`.

### CERRADO — Exoneraciones y exentos

**v0.1:** no existían. Solo la pantalla legacy de Financiero
`teso-exoneracionpredios.php` los tenía (tablas `tesoexoneracion[_det]`,
`tesoexentos[_det]`; comprobantes 32 y 33), marcando `pago='S'` por vigencia;
v0.1 importó esas vigencias como simple `pagado`.

**v0.2 (2026-10-25):** un modelo `Exemption` (`property_tax_exemptions`) con un
`ExemptionKind` (`exoneration` → comprobante 32, `exemption` → comprobante 33),
mismo flujo que la prescripción sin la verificación del artículo 817: documento
soporte, `created_by`, liquidaciones vinculadas, vigencias saldadas,
comprobante reversible (`api/exemption-vouchers.php`), consecutivo por tipo.
Solo vigencias completas, como la pantalla legacy (sin porcentaje ni rango).
`migrate:dfu` importa las filas legacy activas mediante las credenciales legacy
de Financiero del tenant y salda sus vigencias. Pruebas:
`ExemptionControllerTest`.

### Vigencias saldadas

`property_records` tiene `settled_by` (morph) y `settled_at`. Una vigencia está
pendiente solo si no está pagada (`paid_at`) ni saldada;
`PropertyTaxCalculationService` y la verificación de deuda previa del descuento
por incentivo usan esa regla. `PropertyRecordSettlementService` salda todas las
versiones de una vigencia y solo reabre las que saldó un documento dado.
`migrate:dfu` convierte las vigencias prescritas que v0.1 marcó `pagado` en
vigencias saldadas.

---

### CERRADO — Generación masiva de account statements, con una salvedad de nomenclatura en facturas masivas

**v0.1:** `FacturaMasivaController` (generación masiva de facturas
regulares), `CarteraPredialController` (cartera morosa), jobs en cola — todo
conectado y activo.

**v0.2 (corregido 2026-07-20):** `MassAccountStatementGenerationController`
está conectado con rutas index/create/store/show/download, un conjunto de
páginas frontend (Index, Create, Show), exportaciones a Excel, y registro de
eventos — este es el reemplazo real de v0.1→v0.2 para
`CarteraPredialController`.

**Salvedad de nomenclatura:** versiones anteriores de este informe (y de
`current-state.md`/`refactor-changelog.md`) se referían a un
`MassInvoiceGenerationController` como el reemplazo en v0.2 de
`FacturaMasivaController`. Esa clase ya no existe — fue renombrada a
`PersuasiveInvoiceGenerationController` el 2026-07-08 (commit `d9779f49`,
"pure rename: MassInvoiceGeneration → PersuasiveInvoiceGeneration"), porque
lo que en realidad construyó siempre fue el lote de facturas
persuasivas/de cobro (ver la entrada cerrada de factura persuasiva arriba),
no una funcionalidad simple de factura masiva — simplemente estaba mal
nombrada al principio. **No existe un controlador dedicado a "generar N
facturas regulares a la vez" en v0.2.** `FacturaMasivaController` y
`CarteraPredialController` legacy ya no existen en este código base (ya
eliminados, no solo desconectados).

**Resuelto 2026-07-20:** confirmado con la dirección de producto — el
comportamiento simple de generación masiva de facturas de v0.1
(`FacturaMasivaController`) se plegó intencionalmente en el flujo de
factura persuasiva. No hay una funcionalidad separada de "generar N facturas
regulares a la vez" en v0.2 por diseño, no por descuido.

---

## 3. Flujos de Pago

### CERRADO — Webhooks de Wompi / Ecollect

**v0.1:** Los controladores de webhook manejaban las máquinas de estado de
la transacción y disparaban asientos contables. Las rutas estaban activas.

**v0.2 (actualizado 2026-07-20):** Consolidado en un único
`App\Private\Http\Controllers\Api\ElectronicPaymentWebhookController`
(namespace correcto, resolvió el problema anterior de namespace equivocado)
reemplazado por un webhook específico por pasarela, con la ULID del
`ElectronicPayment`: `POST /office/api/v1/electronic-payments/{ecollect,wompi}/{electronicPayment}/webhook`.

- **Ecollect: CERRADO.** `EcollectElectronicPaymentService::createTransaction()`
  ahora fija activamente `redirect_url`/`webhook_url` (antes comentado).
  `updateTransaction()` está completamente implementado, incluyendo
  verificación de `SessionToken` en cada llamada de webhook entrante (commit
  `b23a9c32`, 2026-07-15) — `service_data` ahora se persiste en la misma
  escritura que transiciona el estado, y también en el camino de captura de
  errores. Prueba: `tests/Counter/Feature/ElectronicPaymentTest.php`.
- **Wompi: CERRADO.** `WompiElectronicPaymentService::updateTransaction()`
  verifica localmente el checksum del evento, compara la referencia con el
  pago y mapea el estado. Ambas pasarelas ahora también comparan el monto
  reportado con el del pago antes de marcarlo pagado (2026-10-08), y
  `ElectronicPayment::updateStatus()` relee el estado guardado bajo un bloqueo
  de fila para que las notificaciones duplicadas liquiden una sola vez.
  Pruebas: `tests/Office/Unit/ElectronicPaymentServiceTest.php`.

---

### PARCIAL — Agente ERP de eCollect para ICA (2026-10-14)

**Hecho:** los endpoints del Agente ERP ahora también atienden cuotas del Impuesto de Industria y Comercio (ICA) (Financiero sigue siendo la fuente; ver `tesoreria-impuesto-predial.md` y `puente-financiero.md`). Cada llamada a `NotifyPayments` se guarda como un `ElectronicPayment`, también las rechazadas, para auditoría. Pruebas: `tests/Office/Feature/Api/Ecollect/`, `FinancieroElectronicPaymentVoucherTest`. El helper contable se ejercitó contra una base temporal con el esquema de producción (pago completo, dos cuotas, cifras sin conciliar rechazadas) — **los dos scripts nuevos `financiero/api/ica-*.php` no se han llamado por HTTP contra un tenant real**, y Financiero no tiene PHPUnit.

**Abierto:**
- `NotifyPayments` **no está autenticado y el `TicketId` no se confirma con eCollect**: una llamada falsificada que coincida con las referencias y el valor exacto de un documento abierto (y con el `EntityCode` del tenant, si lo tiene) lo marca como pagado. Existió una verificación contra `getTransactionInformation` de eCollect (los campos de respuesta están confirmados en `docs/ecollect API Gateway.html`) y se retiró a propósito. Las filas de auditoría hacen rastreables esas llamadas, nada más.
- Financiero no guarda fecha límite del ICA: `MaxDateArray` es el fin del año en curso y los intereses son los fijados al liquidar (sin recalcular por mora). No se admiten pagos parciales (el valor debe ser la cuota).
- Una liquidación con saldo negativo tras retenciones y anticipos, o cuyas cifras no concilian con `valortotal / ncuotas`, no se ofrece en línea; debe atenderla la caja.
- `teso-anularecibocaja.php` no decrementa `tesoindustria.pagos` al anular un recibo de ICA, así que anular el recibo de una cuota de varias deja la liquidación en la cuota equivocada (ya existía; también afecta a los recibos de este flujo).
- **Cerrado 2026-12-17:** un pago de predial o ICA que sale de `SUCCEEDED` reversa su comprobante en Financiero automáticamente, y si vuelve a ser exitoso se contabiliza en el siguiente ciclo (`puente-financiero.md`). Sigue abierto para los pagos `03`/`04`, que no tienen endpoint de registro.
- `tesoindustria_det` ahora se lee por nombre de columna; la pantalla del cajero sigue leyéndola por posición.

---

### CERRADO — Nuvei (eliminación intencional)

**v0.1:** `NuveiController` y `NuveiWebhookController` con integración
LinkToPay funcionando.

**v0.2 (verificado/terminado 2026-07-20):** Nuvei se descarta
intencionalmente. `NuveiController`/`NuveiWebhookController` ya no existen en
el código base (ya se fueron, la frase anterior de este informe "debería
eliminarse" estaba obsoleta). Se encontró y eliminó el código muerto vivo
restante que presentaba a Nuvei como una opción seleccionable a pesar de no
tener implementación de backend: el tipo `NuveiPaymentProcessor` + el campo
`nuvei`/valores por defecto en
`resources/js/shared/types/PaymentProcessors.ts`, el bloque de
casilla/campos de Nuvei en
`resources/js/admin/pages/tenants/TenantForm.vue`, los inicializadores
`nuvei: null` en `Create.vue`, y el bloque `nuvei` no usado en
`config/services.php`.

**Restos menores restantes (no tocados — fuera de alcance de esta limpieza):**
una referencia a `showNuvei()` en la página en cuarentena
`resources/js/counter/pages_/ImpuestoPredialUnificado.vue`, y una cadena
hardcodeada `'Pago Nuvei'` en
`app/Private/Helpers/Treasury/ContabilidadPrescripcion.php` (eliminada con
el resto del código muerto de prescripción, 2026-10-25). Limpiar esto
cuando se trabaje en esas áreas, no como tareas independientes.

---

### CERRADO — Campos JSON de tenant `payment_processors` / `test_payment_processors` (superados, eliminados 2026-07-21)

**v0.1/v0.2 temprano:** Las credenciales de procesador Wompi/Ecollect/Nuvei
por tenant estaban pensadas para vivir en la columna JSON `data` del tenant
(`payment_processors`/`test_payment_processors`), editadas vía el formulario
Admin de Create/Edit de tenant.

**Encontrado:** este mecanismo ya estaba muerto — `TenantController::store()`/`update()`
construyen `$data` a partir de `$request->safe()`, y ni
`StoreTenantRequest` ni `UpdateTenantRequest` validaban jamás estas dos
claves, así que se descartaban silenciosamente en cada creación/actualización
de tenant. El mecanismo real y vivo es la tabla `electronic_payment_settings`
+ el modelo `ElectronicPaymentSetting` (una fila por tenant por tipo de
procesador, con su propio CRUD de Admin bajo
`resources/js/admin/pages/electronic-payment-settings/`), sobre el que
`ElectronicPaymentService` realmente despacha.

**Eliminado:** los campos huérfanos solo-de-frontend y su código de soporte
— `payment_processors`/`test_payment_processors` de `Tenant.ts`, los
valores por defecto de `useForm` en `Create.vue`, y la UI de toggle de
pestañas (`processorTarget`/`togglePaymentProcessor`) más los conjuntos de
campos de Wompi/Ecollect en `TenantForm.vue`.
`resources/js/shared/types/PaymentProcessors.ts` no tenía otros consumidores
después de esto y fue eliminado por completo.

---

## 4. Rutas de Personal (Office)

### CERRADO — Rutas de configuración de tesorería

Todas las rutas de gestión de configuración de tesorería están ahora activas.
Controladores conectados:

- `StatuteController` — `property_tax_settings.statutes.*`
- `RateSettingController` — `property_tax_settings.rate_settings.*`
- `IncentiveDiscountController` — `property_tax_settings.incentive_discounts.*`
- `InterestDiscountController` — `property_tax_settings.interest_discounts.*`
- `PropertyTypeController` — `property_tax_settings.property_types.*`
- `InterestRateController` — `treasury.interest_rates.*`
- `FiscalUnitController` — `treasury.fiscal_units.*`
- `FiscalUnitValueController` — `treasury.fiscal_unit_values.*`

Rutas de tesorería activas adicionales:

- `PropertyController` — `treasury.properties.*` (index, show, trashedToggle, mainOwnerToggle)
- `InvoiceController` — `treasury.invoices.*` y `treasury.properties.invoices.*` (index, create, store, show, destroy, annul/restore, download)
- `AccountStatementController` — `treasury.account_statements.*` y `treasury.properties.account_statements.*` (index, create, store, show, download)
- `MassAccountStatementGenerationController` — `treasury.mass_account_statement_generations.*` (index, create, store, show, download)

Nota: no existe `MassInvoiceGenerationController`/`treasury.mass_invoice_generations.*`
— fue renombrado a `PersuasiveInvoiceGenerationController` (ver más abajo y
§2). Revisiones anteriores de este informe lo listaban como un punto cerrado
separado; eso era incorrecto.

**Controladores nuevos no rastreados antes en este informe (al 2026-07-20):**

- `PersuasiveInvoiceGenerationController` — `treasury.persuasive_invoice_generations.*`
  (index, create, store, show, downloadXlsx, downloadBundle) — ver la
  entrada de factura persuasiva arriba.
- `PropertyDataImportResultController` — `treasury.property_data_imports.*`
  (resource + `.file`) — vista de cara al personal de los resultados de
  importación estilo DFU/IGAC.
- `NotificationController` — `treasury.notifications.index` — contraparte
  del lado del personal al `LegalNotificationController` público.
- `RateFilterController` y `RateCapController` —
  `property_tax_settings.rate_filters.*` / `.rate_caps.*`, cada uno con un
  endpoint POST `.debug` (`RateSettingController`/`StatuteController` también
  tienen `.debug`) para previsualizar la evaluación de filtro/tope contra
  datos de ejemplo.
- `AssessmentController`
  (`app/Office/Http/Controllers/Treasury/PropertyTax/AssessmentController.php`)
  — `treasury.properties.assessments.index`, `.create` (vista previa de
  cálculo), y `treasury.assessments.show`, renderizando páginas Inertia
  reales en `resources/js/office/pages/treasury/assessments/{Index,Show}.vue`.
  Esto actualiza directamente la afirmación de `current-state.md` de que las
  páginas de assessment fueron eliminadas — fueron reintroducidas como
  páginas de primera clase para el personal (ver `current-state.md`).

**Ya no hay rutas stub**: se eliminaron la página `treasury/ComingSoon` y el stub
sin uso `cartera_predials`, y `predial_igac_updates` (embebida por las opciones
de importación/actualización IGAC de Financiero) redirige a las importaciones de
datos IGAC.

**Resuelto 2026-07-20:** `EconomicDestinationController` ahora está
conectado (`property_tax_settings.economic_destinations.*` —
index/create/store/edit/update + `.trashed_toggle`). También tenía código
obsoleto que referenciaba una relación `codes` eliminada y una tabla
`property_tax_economic_destination_codes` que ya no existen
(`EconomicDestination` ahora es solo `{id, name, soft-deletes}` — los
códigos de destinación económica se plegaron en una simple columna string
`economic_destination_code` directamente en `PropertyRecord`, según
`naming-and-language.md`). Corregido junto con la conexión: se eliminaron
las llamadas obsoletas de validación/relación `codes`, se agregó el trait
`TrashedAttribute` (faltaba — `is_trashed` no habría funcionado), se corrigió
el prefijo del nombre de ruta (era el legacy `org.*`), y se construyeron las
páginas Vue previamente inexistentes
(`resources/js/office/pages/treasury/settings/economic-destinations/{Index,Create,Edit}.vue`)
más una prueba de feature
(`tests/Office/Feature/EconomicDestinationControllerTest.php`).

---

## 5. Rutas Públicas

### CERRADO — Búsqueda de predio por número de documento del propietario (eliminación intencional)

`PropertyTaxController::index()` tenía un filtro `document_number` / nombre
de propietario que ahora está comentado (líneas 30–33).

**Cambio intencional:** Buscar por número de documento del propietario en
una ruta pública es un problema de PII. El filtro fue eliminado
deliberadamente. Cualquier reintroducción futura debe pasar por la capa de
redacción de PII descrita más abajo.

---

### CERRADO (corregido 2026-07-20 — este informe previamente pasó por alto una implementación existente) — Servicio de redacción de PII para rutas públicas

**Afirmación original (incorrecta):** "No existe ningún mecanismo idiomático
y reutilizable de redacción de PII en v0.2." Esto era incorrecto — ya existe
una implementación funcional que coincide con casi todos los puntos de la
dirección de diseño propuesta originalmente aquí.

**Lo que realmente existe:**

- **Etiquetado**: interfaz `App\Contracts\HasPiiFields` — los modelos
  la implementan con `piiFields(): array`, devolviendo un mapa
  `[field => PiiMaskType]`. `PropertyOwner` la implementa: `name =>
  PARTIAL_START`, `identification_number => PARTIAL_END`.
- **Enmascarado**: `App\Enums\PiiMaskType` (`FULL`, `PARTIAL_END`,
  `PARTIAL_START`) y `App\Services\PiiRedactor::mask()`/`redact()` —
  `redact()` maneja modelos, `Collection`s, paginadores, y arrays de forma
  recursiva, clonando el modelo y enmascarando los campos etiquetados vía
  `mask()`.
- **Alcance opt-in (Counter vs. Office/Admin)**: `PiiRedactor` solo redacta
  cuando `startRedacting()` ha activado una bandera interna (desactivada por
  defecto); `App\Http\Middleware\RedactPiiOnCounterRoutes` (registrado en
  el grupo `counter.web` de `bootstrap/app.php`) la activa automáticamente para
  todas las solicitudes web de Counter. Las rutas de Office/Admin nunca disparan el middleware, así que el
  personal siempre ve datos sin redactar por construcción, no por recordar
  optar por salir.
- **Aplicado en**: `PropertyTaxController::index()`/`show()` (búsqueda/detalle
  de predio — los datos del propietario pasan por
  `$this->redactor->redact($owner)`), `LegalNotificationController::index()`
  (búsqueda/listado público de notificaciones — mismo patrón).
- **Deliberadamente NO aplicado en**:
  `LegalNotificationController::download()`/`downloadBatch()` — estos
  renderizan el documento PDF oficial real para una notificación/factura
  específica ya identificada, que legítimamente necesita el nombre real del
  propietario (mismo patrón que `InvoiceController::download()` en otra
  parte — la descarga de un documento específico muestra los datos
  completos; una búsqueda/listado público redacta).

**Nota de auditoría del 2026-07-27, luego confirmada por producto como
intencional.** Esta auditoría inicialmente marcó `downloadBatch()` como un
bug de enumeración masiva de PII, ya que — a diferencia de `download()`
(único, `consecutive` específico) — acepta un rango arbitrario `from`/`to`
sin autenticación, devolviendo hasta 200 avisos oficiales sin redactar por
solicitud; y por separado marcó que la búsqueda pública por
`identification_number`/nombre de `LegalNotificationController::index()`
(a diferencia de `PropertyTaxController`, al que se le eliminó
deliberadamente esta capacidad por razones de PII) reintroduce un oráculo de
confirmación de identidad. **Decisión de producto (2026-07-27): ambos son
intencionales, no brechas.** Los avisos persuasivos/de cobro legal y la
deuda de cuenta que publicitan son actos legales de dominio público una vez
emitidos (todo el propósito de una notificación legal es que sea un registro
público), a diferencia de los datos de predio/propiedad no notificados que
protege el resto de `PiiRedactor` — así que la visibilidad de
nombre/ID completos y la búsqueda por rango en *este* conjunto de datos
específico son aceptables por diseño. No se hizo ningún cambio de código; se
registra aquí para que una auditoría futura no lo vuelva a marcar sin este
contexto.

**Riesgo residual restante (por qué esto está CERRADO, no "sin brecha en
absoluto"):** el mecanismo **no es completamente automático** — requiere que
cada controlador llame explícitamente a `$this->redactor->redact(...)` sobre
lo que devuelva; no hay un hook global de serialización (p. ej. un cast, un
override de `toArray()`, o un API Resource obligatorio) que atrape a un
*futuro* controlador público que pase un modelo `Property`/`PropertyOwner`
crudo a Inertia sin el paso de redacción. `Property::$appends` incluye
`latest_main_owner` incondicionalmente, así que cualquier código público
nuevo que serialice un modelo `Property` debe recordar hacer
`makeHidden(['latest_main_owner'])` + redactar manualmente, igual que ya
hace `PropertyTaxController` — no hay ninguna aplicación forzada si un PR
futuro lo olvida.

**Seguimiento sugerido (no urgente):** considerar una convención de
lint/prueba (p. ej. `tests/Counter/Feature/*` que verifique la forma
redactada de una respuesta) o un controlador/helper de respuesta base para
Counter que haga más difícil saltarse el paso de redacción, en vez de dejarlo
a la disciplina de cada controlador.

---

## 6. Integración del Bridge de Financiero (nueva desde 2026-07-14)

No es una brecha de paridad v0.1→v0.2 en el sentido usual — es un subsistema
nuevo, agregado para reemplazar el patrón de v0.1 donde financiero (el
predecesor legacy de esta app, `docker/dev/financiero/src`, que sigue
corriendo en paralelo para los dominios aún no migrados) y AMS se
alcanzaban directamente en las bases de datos del otro. Ver
`docs/financiero-bridge.md` para la guía de la funcionalidad (arquitectura,
ambas direcciones, y cómo agregar un endpoint nuevo en cualquiera de los dos
lados). Contexto de diseño completo:
`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md`.

**Estado actual (verificado 2026-07-20):**

- **Auth**: nuevo guard `financiero_service` (`config/auth.php`), respaldado
  por `App\Models\FinancieroServicePrincipal` (esquema central, una fila por
  tenant, `HasApiTokens` de Sanctum) con abilities de token
  (`property-tax:read`, `property-tax:write`, `payroll:read`, `payroll:write`,
  `embed-login:write`), y cada ruta rechaza a un principal acuñado para otro tenant.
- **Superficie de API del lado de AMS**: `routes/office/api.php`, prefijo
  `/office/api/financiero`, protegido por `auth:financiero_service`. Los
  controladores viven bajo
  `app/Office/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`:
  `PropertySearchController`, `AccountStatementController`,
  `AssessmentController`, `PropertyOwnerController`, `InvoiceController`,
  `PaymentReceiptController`, `AuthorizedInvoiceController`,
  `AgreementController`, `AgreementPaymentController`,
  `ExogenaReportController`, `ConceptController` (tasa ambiental),
  `PayrollOperatorSettingController`, `RawPayrollSheetController`.
- **Login embebido**: financiero embebe páginas de AMS en iframes.
  `EmbedTokenController::store()` (`POST /office/api/financiero/embed-tokens`)
  acuña un token de acceso personal de Sanctum de TTL corto (2 minutos) con
  ámbito `embed-login`; `GET /office/embed/login` (`EmbedLoginController`)
  lo valida, inicia sesión con el `OfficeUser` mapeado, y redirige a
  `{redirect}?embedded=1`. La tabla `usuarios` de financiero sigue siendo
  autoritativa para la identidad. No hay desafío de credenciales: financiero
  ya es un llamador servidor-a-servidor autenticado, así que ante un fallo de
  coincidencia de `OfficeUser`, `EmbedTokenController` crea la fila espejada
  directamente con los campos de identidad que financiero afirma (`username`,
  `name`, `identification_number`, `email`, con `identification_type` por
  defecto a `IdType::BLANK`) y acuña el token. AMS nunca recibe ni guarda una
  contraseña en este flujo (el antiguo round trip a `/verify-credentials` se
  eliminó, commit `7500b28d`).
- **Dirección AMS → financiero**: `FinancieroApiClient` (HTTP, no BD cruda)
  respalda la auditoría de las planillas,
  `FinancieroForgivenessVoucher` y `FinancieroElectronicPaymentVoucher`, todos
  ya fuera de `Tenant::legacyDatabase()`. El `api/` de financiero tiene
  `payroll-sheet-audit`, `forgiveness-vouchers`,
  `terceros` y `terceros-search`; los dos últimos aún no tienen llamador en
  AMS (reservados para el trabajo de ICA). `treasury-parameters` y
  `barcode-configuration` perdieron su llamador el 2026-11-15 (los parámetros
  pasaron a `DocumentSetting`) y se eliminan en el corte del retiro predial.
- **Aún sobre `Tenant::legacyDatabase()` crudo** (la Fase 3 del plan del
  bridge no está terminada): `PazYSalvoController`, `PayrollSheetController`,
  `PredialTransactionContabilidad`. (`PrescripcionController` y
  `ContabilidadPrescripcion` eran código muerto y se eliminaron el
  2026-10-25.) (El stub muerto `FinancieroPropertyTaxAssessmentStorage`
  se eliminó el 2026-10-13; su función la cumple ahora el espejo del bridge
  descrito abajo.) Estos
  se solapan con las brechas de certificado de paz y salvo y condonación de
  deuda todavía abiertas arriba — migrarlos fuera del acceso a la BD legacy
  y construir su reemplazo nativo de v0.2 probablemente pueda hacerse como
  una sola pieza de trabajo por funcionalidad.

- **Espejo `tesoliquidapredial*` (2026-10-13, transitorio).** `OldLiquidacion` de v0.1
  no tenía equivalente en v0.2, así que las facturas creadas en AMS eran invisibles
  para la caja de Financiero. `api/property-tax-liquidations.php` y
  `api/property-tax-liquidation-state.php` ahora reflejan las filas de `Invoice`
  (`idpredial = consecutive` explícito; abierta `S`, pagada `P`, anulada `N`), a cargo de
  `FinancieroPropertyTaxLiquidation` y el registro de contabilizaciones (`sync`).
  El cobro administrativo viaja en `_desc.cobro_papeleria` del último año. **Aún no se
  ha probado contra una base de datos real de Financiero.**
- **Retirar el espejo `tesoliquidapredial*` (abierto).** Objetivo: AMS es dueño de la
  factura de punta a punta. Agregar `GET /property-tax/invoices/{consecutive}` con la
  forma de `FinancieroElectronicPaymentVoucher::buildPayload`; hacer que
  `teso-recibocaja.php` la lea mediante `financiero/ams/PropertyTax.php` y reutilice
  `predial_resumen_por_vigencia()` / `ContabilidadPredialShared`; quitar sus escrituras
  locales `estado='P'` / `pago='S'` (AMS ya registra el recibo); migrar los demás lectores
  (`cont-/ccp-/presu-recibocaja-reflejar*`, `presu-reflejarrecibosmasivo.php`,
  `ReconocimientoLiquidacionModel`, `AuxiliarIngresosModel`); auditar que las facturas
  migradas por DFU tengan detalle por año antes de quitar el respaldo legacy. Luego
  eliminar los dos endpoints, `FinancieroPropertyTaxLiquidation`, su handler y sus mensajes.

**Endurecimiento del cliente del lado de financiero (2026-07-27 al
2026-07-30, en el repositorio `ams/financiero`):**

- `ams/Client.php`: se corrigió un `TypeError` donde un cuerpo de respuesta
  no-JSON hacía que `request()` devolviera `null` contra un tipo de retorno
  `array` declarado; ahora lanza `ApiException` en su lugar. Las llamadas de
  Guzzle tienen `connect_timeout` (5s) / `timeout` (30s) finitos, y tanto
  `RequestException` (tiene una respuesta) como `GuzzleException` desnuda
  (fallo a nivel de conexión, sin respuesta) se capturan y normalizan a
  `ApiException`.
- `ams/Helpers.php`: `ams_env()` lee `$_ENV`/`$_SERVER`/`getenv()` en ese
  orden y lanza excepción ante cualquier configuración requerida del bridge
  que falte (sin valores por defecto silenciosos).
  `ams_require_inbound_token()` (protege la propia superficie entrante
  `api/*.php` de financiero) ahora recurre a
  `$_SERVER['REDIRECT_HTTP_AUTHORIZATION']`/`getallheaders()` cuando
  `HTTP_AUTHORIZATION` está ausente, ya que el stack Apache+mod_php de
  financiero no lo puebla por defecto; `.htaccess` ahora también habilita
  `CGIPassAuth` para que la cabecera llegue a PHP en primer lugar.
- Sitios de llamada endurecidos con `try { ... } catch (\AMS\ApiException $e)`
  (degradación amigable en vez de un fatal no capturado): ambas páginas de
  embed más `teso-buscapredial.php`, `teso-causacionpredial.php`,
  `teso-exogena1476.php`/`teso-exogena1476excel.php`,
  `teso-gestionclasificacionpredial.php`, `teso-historicoPredialPdf.php`,
  `teso-paz-y-salvo.php`,
  `tesoreria/historico_predial/buscar/teso-historicoBuscar.php`,
  `tesoreria/predial_abonos/crear/teso-abonosPredialCrear.php`,
  `tesoreria/predial_acuerdos/editar/teso-acuerdosPredialEditar.php`,
  `tesoreria/reconocimiento_predial/buscar/teso-reconocimientoPredial.php`,
  y `Controladores/GestionHumana/Procesos/Nomina/Validar/Validar.php` (recurre
  a un array de formato vacío en `ApiException` dentro de `validData()`).
  El borrado suave de invoice de `teso-buscapredial.php` también se
  reordenó para llamar a AMS antes de mutar el estado local, cerrando un
  riesgo de split-brain ante un fallo.
- **Aún sin protección (confirmado 2026-08-03, sin try/catch alrededor de
  una llamada `\AMS\...` — cualquier caída/500 de AMS aparece como un fatal
  no capturado en estas páginas)**: `hum-ams-raw_planillas.php`,
  `teso-amd-updateigac.php`, `teso-ams-cartera_predials.php`,
  `teso-ams-estadocuentas.php`, `teso-ams-estatutos.php`,
  `teso-ams-facturapredials.php`, `teso-ams-facturasmasivas.php`,
  `teso-ams-facturaspersuasivas.php`, `teso-ams-prescripcion.php`,
  `teso-ams-updateigac.php`, `teso-ams-uploadigac.php`,
  `tesoreria/predial_abonos/crear/LiquidacionTrait.php`.
  `teso-anularecibocaja.php`, `teso-recibocaja.php`,
  `tesoreria/predial_acuerdos/crear/teso-acuerdosPredialCrear.php`,
  `tesoreria/predial_otros/models/PredialAutorizadoModel.php`, y
  `vue/herramientas_mipg/entidad/mipg-infoEntidad.php` ya capturan
  `ApiException` y no formaron parte de esta pasada.
- Todavía no existen pruebas automatizadas del lado de financiero para el
  namespace `\AMS` en sí (sin configuración de PHPUnit en ese repositorio a
  la fecha de esta escritura) — el endurecimiento anterior no está
  verificado más allá de la revisión/uso manual.

**Páginas de vista general/salud del bridge (2026-10-12):** AMS Admin ganó
`/admin/financiero-bridge` (presencia de configuración por tenant, chequeo de
conectividad AMS → financiero y una vía por UI para generar el token de
servicio, antes solo por CLI) y financiero ganó una página oculta para
superusuario `/administracion/sistema/ams-bridge/estado` (chequeo financiero →
AMS). Ambos lados exponen un endpoint `/health`. Ver `puente-financiero.md`.

**Superficie de Admin reducida (2026-07-21):** `legacy_database_credentials`
fue eliminado de `StoreTenantRequest`/`UpdateTenantRequest` y del formulario
Admin de Create/Edit de tenant (`Create.vue`/`TenantForm.vue`/`Tenant.ts`) —
el personal ya no puede ver ni editar host/usuario/contraseña de BD de
Financiero cruda a través de la UI de Admin de tenants. `Tenant::legacyDatabase()`/`legacyDatabaseClose()`
y los siete sitios de llamada listados arriba no cambian por ahora
(`MigrateDFU` todavía escribe `legacy_database_credentials` en el JSON
`data` del tenant durante la migración v0.1→v0.2, ya que ese es un camino de
escritura separado del formulario de Admin). Este es un paso intencional
hacia el estado final: **ningún código de AMS debería conectarse
directamente a la base de datos de Financiero** — los siete sitios de
llamada restantes deberían migrar a `FinancieroApiClient` (HTTP) de la misma
forma en que ya lo hizo la auditoría de planillas (los importadores de una
sola vez como `migrate:dfu` y `treasury:import-document-settings` leen la base
legacy por diseño),
y una vez hecho eso, `Tenant::legacyDatabase()`, `legacyDatabaseClose()`, y
el propio `legacy_database_credentials` pueden eliminarse por completo.

---

## 7. Dominio Agreement / Plan de Pagos (nuevo desde 2026-07-15)

Los `predial_acuerdos`/`predial_abonos` de v0.1 (acuerdos de pago en cuotas
que abarcan múltiples predios y años fiscales,
`ReciboTrait.php`/`LiquidacionTrait.php` en financiero) **no tenían ningún
modelo en v0.2** a la fecha de la instantánea del plan del bridge del
2026-07-14 — se señaló allí como "el mayor trozo de trabajo restante". Desde
entonces se ha construido (commit `6fee31ab`, 2026-07-15):

- **Modelos** (`app/Office/Models/Treasury/PropertyTax/`): `Agreement`
  (`property_tax_agreements` — `consecutive`, `total_amount`, `years`,
  `agreed_at`, `annulled_at`, `paid_at`), `AgreementInstallment`
  (`property_tax_agreement_installments` — `number`, `due_date`, `amount`,
  `paid_at`), `AgreementPayment` (`property_tax_agreement_payments` —
  `consecutive`, `amount`, `reversed_at`). Los assessments se adjuntan
  mediante el mismo pivote polimórfico `document`/
  `property_tax_assessments_documents` usado por
  `Invoice`/`AccountStatement`/`PersuasiveInvoice`.
- **Servicio**: `PropertyTaxDocumentGenerationService::createAgreementFromAccountStatement()`
  crea un `Agreement` + sus `AgreementInstallment`s a partir de un
  `AccountStatement`.
- **Conectado solo al bridge de la API de Financiero** —
  `AgreementController` (store/show/annul) y `AgreementPaymentController`
  (store/destroy) bajo `/office/api/financiero/property-tax/agreements*`.
  **Todavía no existe una UI Inertia de cara al personal** para crear o ver
  agreements directamente en AMS — esta es una brecha real si la dirección
  de producto es que el personal de AMS (no solo los flujos mediados por
  financiero) gestione acuerdos de pago de forma nativa.

---

## 8. Brechas de Cobertura de Pruebas

| Área | Estado |
|---|---|
| `LateInterestCalculator` | Cubierto |
| `AssessmentDetailCalculator` (tasa base, ajustes, valor mínimo, interés desactivado) | Cubierto |
| `PropertyTaxCalculator` (multianual, encadenamiento de año anterior pagado/no pagado) | Cubierto |
| `PropertyTaxDocumentGenerationService` — generación de invoice | Cubierto |
| `FiscalYearAssessmentCalculator` (agregación, rate settings vacíos) | Cubierto |
| `RateFilterCallables` (estrato, tipo de predio, destinación, código de destinación) | Cubierto |
| `RateCapCallables` (prevAmountPercentage, prevAmountPercentageIncrease, sin assessment previo) | Cubierto |
| `PropertyTaxCalculationService` (calculate sin guardar, calculateAndPersist) | Cubierto |
| `generateAccountStatementForProperty()` | Cubierto |
| Validación de tipo del constructor de `WompiElectronicPaymentService` | Cubierto |
| Validación de tipo del constructor de `EcollectElectronicPaymentService` | Cubierto |
| `EmbedTokenController` (usuario espejado, usuario faltante + sincronización/rechazo de contraseña) | Cubierto (`tests/Office/Feature/Api/Financiero/EmbedTokenControllerTest.php`) |
| Controladores del bridge de la API de Financiero (`AgreementControllerTest`, `PropertySearchControllerTest`, `AccountStatementControllerTest`, suite completa de `tests/Office/Feature/Api/Financiero`) | Cubierto |
| Verificación de token de webhook de Ecollect + persistencia de service_data | Cubierto (`tests/Counter/Feature/ElectronicPaymentTest.php`) |
| Abarcamiento de rango multianual multi-estatuto | Cubierto (2026-07-27) — `PropertyTaxDocumentGenerationTest::test_administrative_charge_is_charged_once_from_latest_statute_when_spanning_multiple_statutes`, ver §9 |
| Callable de filtro `appraisalInFiscalUnitRange` | Cubierto (2026-07-27) — `TreasuryCalculationTest`, también corrigió un bug real en el propio callable, ver §9 |
| Interacción HTTP de Ecollect (mockeada) | Cubierto — `ElectronicPaymentServiceTest`/`ElectronicPaymentTest` ahora usan `Http::fake()`, confirmado 2026-07-27 (esta fila decía antes, incorrectamente, "sin prueba — llamada real inestable" para ambos procesadores) |
| Interacción HTTP de Wompi (mockeada) | **Sin prueba** — solo está cubierta la validación del constructor; sigue siendo una brecha real, confirmado aún abierto 2026-07-27 |
| Webhook `updateTransaction()` de Wompi | Cubierto — checksum válido/inválido, referencia distinta, monto distinto (`ElectronicPaymentServiceTest`) |
| Comportamiento de cálculo y anulación de `Agreement`/`AgreementInstallment`/`AgreementPayment` | **Solo cubierto vía la prueba de feature de la API de Financiero** — no hay una prueba unitaria dedicada para la lógica de división en cuotas en `createAgreementFromAccountStatement()`. Nota (2026-07-27): "división en cuotas" es un nombre inapropiado — las cuotas las suministra financiero como llamador, no las calcula AMS; ver §9. |
| Autenticación real por bearer-token del guard `financiero_service` (no `Sanctum::actingAs()`) | Cubierto (2026-07-27) — `tests/Office/Feature/PropertySearchControllerTest.php`, ver §9 para el bug real que esto atrapó |
| Verificación de ability de `EmbedTokenController` | Cubierto (2026-07-27) — `EmbedTokenControllerTest::test_forbids_token_without_embed_login_ability` |
| Rate limiting de financiero-api | Cubierto (2026-07-27) — `EmbedTokenControllerTest::test_financiero_api_routes_are_rate_limited` |
| La asignación de número consecutivo usa un bloqueo de fila | Cubierto (2026-07-27) — `PropertyTaxDocumentGenerationTest::test_consecutive_assignment_locks_the_row_scan_to_prevent_a_race` |
| `PropertyTaxCalculationContextResolver` cachea Statute/RateSettings a través de un lote | Cubierto (2026-07-27) — `TreasuryCalculationTest::test_context_resolver_caches_statute_and_rate_settings_across_a_batch` |
| `persistAssessment()` inserta en bloque los detalles de assessment | Cubierto (2026-07-27) — `TreasuryCalculationTest::test_calculation_service_bulk_inserts_assessment_details_in_a_single_query` |
| `LateInterestCalculator` retorno de cero días de mora cuando `to < from` | Cubierto (2026-07-27) — `TreasuryCalculationTest::test_late_interest_calculator_returns_zero_days_when_to_is_before_from` |
| Guardián de divisor cero de `AssessmentDetailCalculator` | Cubierto (2026-07-27) — `TreasuryCalculationTest::test_assessment_detail_calculator_throws_on_zero_divisor`, `RateSettingControllerTest` |

---

## 9. Auditoría de QA de Backend del 2026-07-27 — Hallazgos Nuevos

Auditoría fresca de solo lectura de todo el backend de Treasury/PropertyTax
(motor de cálculo, generación de documentos, flujos de pago, bridge de
Financiero, rutas públicas/de personal, PII, y la suite de pruebas real — no
solo este documento). Los hallazgos de abajo no estaban rastreados
previamente en ningún lugar de este informe. La severidad se refiere al
impacto en el mundo real si se deja sin corregir, no al esfuerzo de
corrección.

**Estado: todos los puntos de abajo están CORREGIDOS a partir del
2026-07-27** (pasada de seguimiento el mismo día). Los dos puntos de PII
originalmente marcados aquí (`downloadBatch()` y la búsqueda pública de
identificación) fueron reclasificados como intencionales, no brechas — ver
la entrada corregida de §5 arriba; no se hizo ningún cambio de código para
esos dos.

### Seguridad — ALTA, CORREGIDO

- **`EmbedTokenController::store()` no tenía verificación de ability de
  token.** (`app/Office/Http/Controllers/Api/Financiero/EmbedTokenController.php`)
  Todos los demás controladores del bridge de Financiero llaman
  explícitamente a `tokenCan('property-tax:read'|'write'|'payroll:read')`
  por acción; este no llamaba a `tokenCan()` en absoluto — cualquier
  principal Sanctum `financiero_service` autenticado, **sin importar qué
  ability tuviera su token** (incluso un token solo `payroll:read`), podía
  acuñar una sesión de embed-login de TTL corto para *cualquier*
  `OfficeUser` por nombre de usuario, o crear silenciosamente un usuario
  espejado nuevo para un nombre de usuario desconocido e iniciar sesión como
  él. **Corrección:** se agregó
  `$request->user()->tokenCan('embed-login:write') || abort(403);`
  siguiendo la convención hermana; se agregó `embed-login:write` a la lista
  de abilities que acuña `EnsureFinancieroServiceToken`. Prueba:
  `EmbedTokenControllerTest::test_forbids_token_without_embed_login_ability`.
  **Nota de despliegue:** los tokens de producción existentes para los 9
  tenants en vivo aún no tienen esta ability nueva — cada uno necesita que
  se vuelva a ejecutar
  `php artisan financiero:ensure-service-token {tenant} --scheme=... --host=... --port=...`
  y que el token nuevo se reenvíe al `ams-configure` de financiero, o el
  embed-login dará 403 para ese tenant hasta que se reemita. Esta
  reemisión **no** se realizó como parte de esta corrección — es un paso
  operativo separado y explícitamente aprobado aparte.

### Seguridad — MEDIA, CORREGIDO

- **Sin rate limiting en ninguna parte bajo `private.api` (hoy `office.api`).** La causa raíz
  resultó ser un nivel más profundo de lo sospechado en un principio: no
  solo nunca se llamó a `$middleware->throttleApi()` — **`App\Providers\RouteServiceProvider`
  (que define los limitadores con nombre) nunca se registró en
  `bootstrap/providers.php`**, así que `RateLimiter::for('api', ...)` nunca
  se ejecutó y no existía ningún limitador con nombre para adjuntar de
  todos modos. **Corrección:** se registró `RouteServiceProvider` en
  `bootstrap/providers.php`; se agregó un limitador con nombre dedicado
  `financiero-api` (mantenido separado del limitador `api` preexistente, que
  se mantiene intencionalmente sin adjuntar — habilitarlo a nivel de toda la
  app también limitaría el tráfico de `admin.api`/`counter.api`, fuera del
  alcance de esta auditoría); se adjuntó `throttle:financiero-api` a la ruta
  de webhook y al grupo de rutas `financiero.*` en
  `routes/office/api.php`. Prueba:
  `EmbedTokenControllerTest::test_financiero_api_routes_are_rate_limited`.

- **Condición de carrera en el número de documento consecutivo.**
  `Invoice`, `AuthorizedInvoice`, `Agreement`, `AccountStatement` (un sexto
  sitio que la primera pasada de esta auditoría pasó por alto),
  `ClearanceCertificate`, y `Forgiveness` calculaban su siguiente
  `consecutive` vía `Model::max('consecutive') + 1` dentro de un
  `DB::transaction()` sin bloqueo de fila. **Corrección:** los 6 sitios ahora
  usan `Model::lockForUpdate()->max('consecutive') + 1`. Prueba:
  `PropertyTaxDocumentGenerationTest::test_consecutive_assignment_locks_the_row_scan_to_prevent_a_race`
  (verifica que el SQL de la consulta contiene `for update`).

### Seguridad — ALTA, descubierto durante la pasada de corrección (no estaba en la auditoría original)

- **La autenticación por bearer-token de `financiero_service` estaba
  fundamentalmente rota para solicitudes HTTP reales.** Encontrado al
  diagnosticar la causa raíz del 401 de
  `tests/Office/Feature/PropertySearchControllerTest.php` (originalmente,
  de forma incorrecta, se asumió que era una prueba duplicada obsoleta — no
  lo es; es la *única* prueba de la suite que usa una cabecera real
  `Authorization: Bearer` en vez de `Sanctum::actingAs()`, y atrapó un bug
  genuino). Causa raíz: `Laravel\Sanctum\Guard::__invoke()` se autentica
  mediante una llamada **estática** a
  `Sanctum::$personalAccessTokenModel::findToken()` sin conciencia de
  tenancy. `FinancieroServicePrincipal` fuerza su propia conexión a central
  (`mysql`) — correcto para *crear* tokens, ya que
  `newRelatedInstance()` de Eloquent propaga la conexión forzada del padre a
  la fila de token relacionada — pero la **búsqueda** del token en tiempo de
  solicitud se ejecuta después de que el middleware `tenancy` ya cambió la
  conexión por defecto a la base de datos del tenant, así que buscaba
  silenciosamente en la base de datos equivocada y siempre daba 401. Dado
  que `EnsureFinancieroServiceToken` (el comando real de acuñación de
  tokens) crea los tokens de forma idéntica, **cualquier llamada real
  servidor-a-servidor de financiero → AMS usando este guard estaba
  afectada** — no un caso extremo. Se consideró y se rechazó una corrección
  general (forzar `Sanctum::$personalAccessTokenModel` a central): ese
  modelo es compartido por todos los guards de la app, incluyendo los
  tokens de embed-login de `OfficeUser`, que hoy están correctamente
  delimitados por tenant — forzarlo centralmente rompería el embed-login en
  su lugar. **Corrección:** se agregó un `App\Models\FinancieroServiceToken`
  dedicado (subclase `PersonalAccessToken` de Sanctum forzada a la conexión
  `mysql`, reutilizando la misma tabla `personal_access_tokens`), un
  `App\Auth\FinancieroServiceGuard` correspondiente (copia del guard de
  Sanctum que resuelve tokens vía ese modelo dedicado), registrado como el
  driver `financiero_sanctum` en `AuthServiceProvider` y conectado como el
  driver del guard `financiero_service` en `config/auth.php`.
  `FinancieroServicePrincipal::tokens()` ahora devuelve explícitamente el
  modelo de token dedicado. Ningún otro comportamiento de guard cambió.
  Verificado: la prueba previamente fallida ahora pasa **sin cambios de
  prueba**; tanto la suite completa del bridge de Financiero (basada en
  `Sanctum::actingAs()`, no afectada por construcción) como las pruebas de
  embed-login se mantuvieron en verde.

### Corrección — MEDIA, CORREGIDO

- **`RateFilterCallables::appraisalInFiscalUnitRange()` tenía un bug real de
  lógica OR.** El bucle retornaba en el primer `FiscalUnitRange` no nulo que
  encontraba, sin importar si ese rango específico coincidía, en vez de
  verificar todos los IDs de rango configurados y retornar `true` ante
  cualquier coincidencia. Un filtro de tasa configurado con dos IDs de rango
  donde el predio solo caía en el *segundo* rango evaluaba incorrectamente a
  `false`. **Corrección:** el bucle ahora retorna `true` en la primera
  coincidencia real, `false` solo después de agotar la lista. Pruebas
  agregadas en `TreasuryCalculationTest` (coincidencia única, coincidencia
  del segundo de dos — el escenario real del bug —, sin coincidencia, ID
  desconocido mezclado con uno válido).

- **El riesgo de OOM en exportación masiva de `MassPersuasiveInvoiceExport`/`MassAccountStatementExport`
  era real, previamente solo mitigado a medias.** Ambos construían de 2 a 3
  hojas de `PhpSpreadsheet` enteramente en memoria sin caché de celdas.
  **Corrección:** ambos métodos `generate()` ahora llaman a
  `PhpSpreadsheet\Settings::setCache(new SpreadsheetCellCache)` (un nuevo
  adaptador PSR-16,
  `app/Office/Exports/Treasury/SpreadsheetCellCache.php`, respaldado por un
  nuevo almacén de caché de archivos `spreadsheet` dedicado agregado en
  `config/cache.php` — aislado de la caché de propósito general de la app
  ya que PhpSpreadsheet puede llamar a `clear()` al desechar un libro)
  dentro de un try/finally que restaura el ajuste global después, así que
  las celdas se descargan a disco en vez de mantenerse en memoria PHP
  durante todo el lote. El cambio de `memory_limit=1G` en el entrypoint de
  cola/planificador, previamente no confirmado, se mantiene como red de
  seguridad complementaria, no como reemplazo. Prueba:
  `MassPersuasiveInvoiceExportTest::test_generates_a_larger_batch_without_exhausting_memory`
  (25 predios, verifica el conteo correcto de filas y un delta de memoria
  acotado).

### Corrección — BAJA/BAJA-MEDIA, CORREGIDO (consistencia de redondeo diferida)

- **`LateInterestCalculator::calculateDaysOfDelay()` descartaba
  silenciosamente el signo.** Usaba `diffInDays()` de Carbon con su
  `$absolute = true` por defecto, así que una fecha `$to` anterior a `$from`
  igual devolvía un conteo de días positivo. **Corrección:** ahora pasa
  `absolute: false` para que una diferencia negativa se recorte
  correctamente a cero mediante el guardián `max(0.0, ...)` existente.
  Prueba: `test_late_interest_calculator_returns_zero_days_when_to_is_before_from`.
- **División sin protección por `rate_setting->divisor`.** **Corrección:**
  `AssessmentDetailCalculator::calculateValue()` ahora lanza
  `PropertyTaxCalculationException` ante un divisor `0.0` explícito (un
  simple `?? 1.0` solo atrapaba `null`); la validación de `divisor` de
  `RateSettingController` se endureció de `min:0` a `min:0.01` para que no
  se pueda guardar uno en primer lugar. Pruebas:
  `test_assessment_detail_calculator_throws_on_zero_divisor`,
  `RateSettingControllerTest` (archivo nuevo).
- **El patrón N+1 de `PropertyTaxCalculationContextResolver`.**
  **Corrección:** se agregó memoización por instancia de `resolveStatute()`
  (con clave por año fiscal + mes para búsquedas del año actual) y de la
  consulta candidata subyacente a `resolveRateSettings()` (con clave solo
  por año fiscal — el filtro de aplicabilidad por registro sigue
  ejecutándose fresco cada vez, ya que depende de los atributos propios del
  registro, no solo del año). Seguro porque el resolver se construye una
  vez y se reutiliza a través de todo un lote de generación masiva. Se dejó
  sin memoizar `InterestRate::forDate()` (dentro de
  `LateInterestCalculator::fromDates()`) para evitar duplicar la lógica de
  excepción not-found de esa clase — tabla más pequeña, ganancia más
  pequeña. Prueba:
  `test_context_resolver_caches_statute_and_rate_settings_across_a_batch`
  (verifica cero consultas repetidas de Statute/RateSetting para un segundo
  predio que comparte el mismo año fiscal).
- **El bucle de guardado fila-por-fila de
  `PropertyTaxCalculationService::persistAssessment()`.** **Corrección:**
  ahora inserta en bloque todos los detalles de un assessment en una sola
  consulta (generando manualmente ULIDs/timestamps para reemplazar lo que
  `Model::save()` habría hecho por fila). Prueba:
  `test_calculation_service_bulk_inserts_assessment_details_in_a_single_query`
  (3 rate settings → 3 details → verifica exactamente 1 INSERT).
- **Redondeo de dinero inconsistente** (`currency_round()` aplicado solo a
  intereses, no a `value`/`net_value`/`total` en otros lugares) — **sin
  cambios.** Cambiar el comportamiento de redondeo altera totales de
  impuestos reales, históricos o futuros, y necesita aprobación explícita
  del negocio primero, a diferencia de los otros puntos de arriba; se dejó
  como una inconsistencia conocida y documentada en vez de corregirse
  especulativamente.

### Suite de pruebas

Suite completa tras todas las correcciones: **273 aprobadas, 1 fallida**
(sube de 251/2 al inicio de esta sesión) — la única falla restante
(`Tests\Private\Unit\PrivateUserModelTest`, hoy
`Tests\Office\Unit\OfficeUserModelTest`) es la misma aserción de array
fillable obsoleta, preexistente y genuinamente no relacionada, identificada
antes. `tests/Office/Feature/PropertySearchControllerTest.php` ahora está
en verde (ver el hallazgo del guard de auth arriba) — **no** fue eliminada;
la lectura original de "duplicado obsoleto" sobre ella estaba en sí misma
equivocada; ella y su hermana bajo `Api/Financiero/` cubren dos acciones de
controlador distintas (`index`/búsqueda vs. `lookup`) sin solapamiento.

---

## 10. Bugs de Migración de Tasa/Tope Predial en MigrateDFU del 2026-08-12 — Encontrados y Corregidos

Se partió de un payload real de API de v0.1 suministrado por un usuario para
un predio real (tenant `dorado`, `01ky14s2v359g1a9adryqbxcda`; id de predio
en v0.1 `4`; ULID de property en v0.2 `01ky14s46qaj5n9p687akstmfw`) —
codastro `0001000000080004000000000`, propietario "LA NACION", destino
económico rural / FORESTAL, 11 ha / 1.944 m², avalúo actual 90.446.000. La
liquidación completa por vigencia de v0.1 (2000–2026):

| Vigencia | Avalúo | Tasa ‰ | Predial | Bomberil | Días mora | Intereses | Total liquidación |
|---|---|---|---|---|---|---|---|
| 2026 | 90,446,000 | 3.0 | 188,260 | 3,766 | 223 | 32,452 | 224,478 |
| 2025 | 87,812,000 | 7.5 | 94,130 | 1,883 | 588 | 42,784 | 138,797 |
| 2024 | 6,975,000 | 6.0 | 47,065 | 942 | 954 | 34,708 | 82,715 |
| 2023 | 6,802,000 | 6.0 | 47,065 | 942 | 1,319 | 47,986 | 95,993 |
| 2022 | 6,604,000 | 6.0 | 47,065 | 942 | 1,684 | 61,265 | 109,272 |
| 2021 | 6,412,000 | 6.0 | 47,065 | 942 | 2,049 | 74,544 | 122,551 |
| 2020 | 6,225,000 | 6.0 | 47,065 | 1,412 | 2,415 | 88,719 | 137,196 |
| 2019 | 6,044,000 | 6.0 | 47,065 | 1,412 | 2,780 | 102,128 | 150,605 |
| 2018 | 5,868,000 | 6.0 | 47,065 | 1,412 | 3,145 | 115,537 | 164,014 |
| 2017 | 5,849,000 | 6.0 | 47,065 | 1,412 | 3,510 | 128,945 | 177,422 |
| 2016 | 5,679,000 | 6.0 | 47,065 | 1,412 | 3,876 | 142,391 | 190,868 |
| 2015 | 5,514,000 | 6.0 | 47,065 | 1,412 | 4,241 | 155,799 | 204,276 |
| 2014 | 5,353,000 | 6.0 | 47,065 | 1,412 | 4,606 | 169,208 | 217,685 |
| 2013 | 5,353,000 | 6.0 | 47,065 | 1,412 | 4,971 | 182,617 | 231,094 |
| 2012 | 5,353,000 | 6.0 | 47,065 | 1,412 | 5,337 | 196,062 | 244,539 |
| 2011 | 5,197,000 | 6.0 | 47,065 | 1,412 | 5,702 | 209,471 | 257,948 |
| 2010 | 3,637,000 | 5.0 | 47,065 | 1,412 | 6,067 | 222,880 | 271,357 |
| 2009 | 3,637,000 | 5.0 | 47,065 | 1,412 | 6,432 | 236,289 | 284,766 |
| 2008 | 3,464,000 | 5.0 | 47,065 | 1,412 | 6,798 | 249,735 | 298,212 |
| 2007 | 3,404,000 | 5.0 | 47,065 | 1,412 | 7,163 | 263,143 | 311,620 |
| 2006 | 3,273,000 | 5.0 | 47,065 | 1,412 | 7,528 | 276,552 | 325,029 |
| 2005 | 3,132,000 | 5.0 | 47,065 | 1,412 | 7,893 | 289,960 | 338,437 |
| 2004 | 3,056,000 | 5.0 | 47,065 | 1,412 | 8,259 | 303,406 | 351,883 |
| 2003 | 3,047,000 | 5.0 | 47,065 | 1,412 | 8,624 | 316,814 | 365,291 |
| 2002 | 2,944,000 | 5.0 | 47,065 | 1,412 | 8,989 | 330,223 | 378,700 |
| 2001 | 2,886,000 | 5.0 | 47,065 | 1,412 | 9,354 | 343,633 | 392,110 |
| 2000 | 2,886,000 | 5.0 | 47,065 | 1,412 | 9,720 | 357,077 | 405,554 |

(Totales históricos de v0.1 para este predio: `total_liquidacion` 6.472.412 /
`total_predial` 1.459.015 / `total_bomberil` 39.069 / `total_intereses`
4.974.328.)

**Investigación:** se generó una vista previa sin guardar de
`PropertyTaxCalculationService::calculate()` para el mismo predio
directamente contra la BD en vivo del tenant `dorado`, y se comparó
año-por-año contra la tabla de arriba (tras primero detectar y corregir un
error autoinducido — un script de depuración temprano imprimía los enteros
en unidad mínima de `Money::getAmount()` crudos y se malinterpretó como un
bug de escala de 100x; al volver a ejecutar con
`MoneyFactory::toDecimalString()` la falsa alarma desapareció). La
divergencia real estaba en el monto predial base para casi todos los años, y
se rastreó luego contra la BD fuente real de v0.1
(`tenant5109a3e1-0c23-4591-b41d-2af4a4bbc39a`, mismo servicio de MariaDB)
hasta tres bugs en `MigrateDFU.php`, todos específicos de cómo se migra el
tipo de tasa "property" de forma distinta a `fire_department`/`environmental`:

### Bug A — CERRADO — `estatutos.min_predial` nunca migrado a `RateSetting.min_value`

`estatutos.min_predial` de v0.1 (un piso estatutario plano — 47.065 en este
tenant, de ahí la constante `predial` para el año fiscal 2011–2024 de
arriba, donde la tasa×avalúo cruda calcula más bajo que el piso) no tenía
destino alguno en v0.2. Tanto `migrateStratificacionRates()` (ajustes de
tipo de predio desde la tabla estratificación) como el ahora eliminado
`findOrCreateImpliedRateSetting()` (ver Bug C) hardcodeaban
`'min_value' => null`, a diferencia de la rama de fire-department de
`migrateRateSettingsFromStatutes()`, que ya leía correctamente `min_bomberil`.
**Corrección:** `migrateStratificacionRates()` ahora busca la fila fuente
`estatutos` por `statute_id` y fija `min_value` a partir de `min_predial`.

### Bug B — CERRADO — `estatutos.norma_predial_tasa` nunca migrado a `RateCap.values`

`attachLawCaps()` insertaba las filas de tope `law44_of_1990`/
`law1995_of_2019` con `'values' => json_encode([])` — vacío hardcodeado,
para todo estatuto, siempre. Tanto `RateCapCallables::law44of1990()` como
`law1995of2019()` tratan un array `values` vacío como "tope no configurado" y
hacen no-op de inmediato
(`app/Office/Callables/Treasury/PropertyTax/RateCapCallables.php:131,169`).
Así que incluso donde la fila pivote del tope existía, el tope de
crecimiento interanual nunca en realidad topó nada, en todo el tenant, para
ningún predio, en ningún año — por esto el predial de 2025 (94.130 =
exactamente 2× el 47.065 de 2024) y el predial de 2026 (188.260 =
exactamente 2× el 94.130 de 2025) están ambos regidos por el tope
`norma_predial_tasa=100` de v0.1 ("no puede crecer más del 100%"), que v0.2
nunca aplicó. **Corrección:** `attachLawCaps()` ahora toma un parámetro
`$percentage` y lo escribe en `values` de ambas filas de tope;
`attachAllStatuteLawCaps()` lo obtiene de `estatuto->norma_predial_tasa` y
omite adjuntar topes por completo para un estatuto donde `norma_predial`
está desactivado (siguiendo cómo ya se controlan las normas de tope
bomberil/ambiental por sus propios flags), en vez de adjuntar un tope
permanentemente inerte y vacío.

### Bug C — CERRADO — Se eliminó `findOrCreateImpliedRateSetting()`

El año fiscal 2026 además tenía su propio bug encima de A/B:
`estratificacions` (la tabla de tasas real por
`(vigencia, predio_tipo, destino_economico)` de v0.1) tiene cero filas para
la vigencia 2026 y cero filas para `destino_economico_id=20` (FORESTAL — la
destinación de este predio) en *cualquier* año. `migrateStratificacionRates()`
correctamente no produjo ningún rate setting de "property" real para el año
fiscal 2026 como resultado. Pero `findOrCreateImpliedRateSetting()`
—originalmente pensado para darle a las filas `AssessmentDetail` históricas
ya emitidas una FK `rate_id` válida, con clave solo por
`(tasa_por_mil, year)`— creó un `RateSetting` catch-all sin filtrar y sin
ninguna fila `RateFilter`. Un rate setting sin filtrar coincide con
*cualquier* predio en
`PropertyTaxCalculationContextResolver::resolveRateSettings()`, así que
cualquiera que fuese el predio cuya invoice histórica se migró primero para
2026 (valor `3.80`) se convirtió en un `RateSetting` por defecto de facto que
el cálculo en vivo luego coincidió erróneamente para cualquier otro predio
de 2026 también, sobrescribiendo el fallback correcto por predio de
`PropertyRecord.rate_per_mille` (que es exactamente a lo que el resolver ya
recurre correctamente siempre que no coincide ningún rate setting). Por
decisión explícita de producto en esta sesión: este mecanismo estaba
originalmente pensado para reemplazar el fallback persistido de
`rate_per_mille`, pero ese fallback se mantuvo de todos modos, haciendo que
el camino de implied-rate-setting fuera redundante además de incorrecto.
**Corrección:** `findOrCreateImpliedRateSetting()` y su caché
`impliedRateMap` se eliminaron por completo. El bucle de migración de
detalle histórico ahora trata "property" igual que los demás tipos de
impuesto cuando ningún rate setting coincide: registra el detalle (su
`value`/`interest` son montos absolutos de v0.1 ya resueltos, no
dependientes de tasa) con `rate_id` dejado en `null` en vez de fabricar un
rate setting placeholder.

**Aún no hecho:** estas son correcciones solo del script de migración. El
tenant `dorado` (y los otros 8 municipios migrados el 2026-07-20, ver el
inicio de este archivo) ya tienen los datos incorrectos sentados en su BD de
tenant en vivo — corregir `MigrateDFU.php` no corrige retroactivamente a los
tenants ya migrados. Todavía se necesita una nueva ejecución contra una
instantánea fresca de v0.1, o un script de backfill/parche dirigido contra
`property_tax_rate_settings`/`property_tax_rate_caps` en los 9 tenants en
vivo, y esto quedó explícitamente fuera de alcance de esta sesión.

También marcado, no corregido (no relacionado a lo anterior): la tabla
`interest_rates` del tenant `dorado` no tiene fila para el mes actual al
momento de esta sesión (agosto de 2026; la última fila es julio) —
`LateInterestCalculator::fromDates()` lanza
`PropertyTaxCalculationException` para *cualquier* cálculo de impuesto
predial que corra "hoy" en ese tenant, para cualquier predio, hasta que se
cargue la tasa del mes. Brecha operativa de frescura de datos, no un bug de
código.

**Pruebas:** `tests/Office/Feature/MigrateDFUCommandTest.php` —
`test_property_rate_setting_min_value_migrated_from_min_predial`,
`test_law_caps_carry_norma_predial_tasa_as_percentage`,
`test_law_caps_are_skipped_when_norma_predial_disabled`,
`test_historical_property_detail_migrates_without_rate_id_when_no_rate_setting_matches`
(más una columna `min_predial` agregada al esquema fuente v0.1 simulado de
la prueba).

---

## 11. 2026-10-12 Usuarios de Office Migrados Sin Contraseña — Flujo de Restablecimiento No Implementado

`migrate:dfu` ya no copia el hash `users.password` de v0.1 a
`office_users.password`; guarda `NULL` (la columna admite nulos en la migración
maestra del tenant). Los hashes de v0.1 no son credenciales válidas en v0.2 y el
importador no conoce la contraseña en claro, por lo que cada usuario de personal
migrado se crea sin contraseña y **no puede iniciar sesión** hasta que se defina
una.

- [ ] **ABIERTO — flujo de restablecimiento de contraseña para usuarios de Office
  migrados.** Tras una migración, la aplicación debe pedir al usuario que defina
  una contraseña (por ejemplo, un enlace de restablecimiento o un paso de
  «defina su contraseña» en el primer ingreso) para que se almacene
  correctamente con el hasher de v0.2. Aún no está implementado.
  `office_users.email` también queda en `NULL` tras la importación, así que el
  flujo debe completar primero el correo o verificar la identidad por
  `username` más un token emitido por el personal.
- Mientras tanto, defina las contraseñas manualmente por tenant (por ejemplo,
  tinker `OfficeUser::where('username', …)->update(['password' => …])`), o cree
  una cuenta nueva con `app:create-admin-user` para el dominio central.

---

## 12. Libro de Deuda — No Hay un Registro Central de Cómo Termina la Deuda (PARCIAL, 2026-12-04)

**Brecha:** la deuda de una vigencia termina en varios lugares que nada une:
`property_records.paid_at` (recibos de caja, pagos eCollect/Wompi, un acuerdo
pagado por completo) y `property_records.settled_by` (prescripción,
exoneración, exento). Cada causa es una marca en el registro más su propia
tabla de documentos, así que no hay una única respuesta a "¿cómo, cuándo y por
qué terminó la deuda de esta vigencia?" ni lugar para causas futuras
(compensación, dación en pago, remisión, órdenes judiciales).

Las marcas tampoco pueden representar:

- **Pagos parciales** de una vigencia: está pagada por completo o no. Las
  cuotas y abonos de un acuerdo solo llegan al registro cuando se paga todo el
  acuerdo.
- **Saldos tras un ajuste** de una deuda ya calculada: una corrección de avalúo
  o de tarifa después de un pago deja un saldo a favor (pagado de más, saldo
  negativo) o un cobro adicional (pagado de menos, saldo positivo) que hoy se
  pierde o se recalcula a mano.

**Dirección (aún sin diseñar):** un libro de movimientos de solo inserción por
registro de predio (p. ej. `property_record_movements`: monto con signo,
concepto, causa como vínculo polimórfico al recibo, pago, abono de acuerdo,
prescripción, exención o ajuste, fecha, usuario), del que se derivan
`paid_at`/`settled_at` y el saldo pendiente, y con el cálculo de deuda leyendo
el saldo en lugar de las marcas. Fuera del alcance del trabajo de vigencias
saldadas del 2026-10-25, que mantuvo deliberadamente `settled_by` como la única
marca adicional para que el libro pueda reemplazar ambas más adelante.

**Actualización 2026-12-17 — PARCIAL.** El libro de tesorería existe
(`tesoreria-impuesto-predial.md`, "Libro de Tesorería") y registra acuerdos,
abonos, pagos electrónicos, recibos de caja y saldos, sin bloquear nunca un pago.
**Sigue abierto:** el cálculo de deuda lee `paid_at`/`settled_by`, no el libro, y
los ajustes tras un recálculo no tienen pantalla.

---

## Lista de Verificación de Prioridades

### Crítico para la corrección del cálculo
- [ ] Verificar (con una prueba) si sumar `resolveAdministrativeCharge()` a
  través de múltiples estatutos es correcto, o si debería usar el cargo de
  un único estatuto de `resolveLatestStatute()` — `administrative_charge` en
  sí ya existe y se aplica solo en la capa de documento, esto es un posible
  bug de doble cobro, no una funcionalidad faltante (ver §1)
- [x] Implementar el guardián de detección de cambio de predio en
  `law44of1990` — guardián `isNewConstruction()` implementado
- [x] Implementar la exención de destinación económica 'R'/'S' en
  `law1995of2019` (con guardián de prioridad de `law44`) — implementado
- [x] Corregir `getDueDate()` para que esté dirigido por estatuto/calendario
  de pago — `PropertyTaxDueDateResolver` implementado y conectado
- [x] Corregir el silenciamiento de excepción en `resolveInterestCalculator()`
  — catch desnudo eliminado
- [x] Reemplazar `\RuntimeException` en `resolveRateSettings()` con
  `PropertyTaxCalculationException` — reemplazado

### Alto valor para los flujos de trabajo del personal
- [x] Conectar todas las rutas de Office de configuración de tesorería a sus
  controladores — todas conectadas
- [x] Implementar la generación de PDF de invoice
  (`InvoiceController::download()`) — transmisión DOMPDF implementada
- [x] Implementar el código de barras GS1-128 en el PDF de invoice —
  `PropertyTaxBarcodeService` implementado, conectado, renderizado (commit
  `abdc029a`, 2026-07-07); sigue PARCIAL en general — ver el punto de
  migración de BD legacy más abajo
- [x] Corregir `AccountStatementController::store()` para usar
  `PropertyTaxDocumentGenerationService` — corregido
- [x] Implementar la descarga de PDF del account statement — transmisión
  DOMPDF implementada
- [ ] Agregar exportación XLSX a `AccountStatementController` (no CSV —
  seguir el patrón de `MassPersuasiveInvoiceExport`)
- [x] Implementar la generación del certificado de paz y salvo (modelo →
  servicio → controlador → ruta → PDF) — cerrado 2026-07-20, ver §2
- [x] Conectar el controlador de webhook de Ecollect (namespace corregido,
  ruta conectada, verificación de token + persistencia de service_data
  agregadas el 2026-07-15)
- [x] Implementar el manejador de webhook de Wompi
  (`WompiElectronicPaymentService::updateTransaction()`, con verificación de checksum y monto)
- [ ] Eliminar los controladores de Nuvei y `Review.vue` (descartado
  intencionalmente)
- [x] Eliminar `FacturaMasivaController` y `CarteraPredialController`
  legacy — ya no están en este código base
- [x] Confirmar si el comportamiento simple de generación masiva de facturas
  de v0.1 se plegó intencionalmente en
  `PersuasiveInvoiceGenerationController` — confirmado intencional, no es
  una brecha
- [x] Reconstruir la factura persuasiva (cobro persuasivo) según los
  patrones de v0.2 — `PersuasiveInvoice` + `PersuasiveInvoiceGenerationController`
  + `LegalNotificationController`
- [x] Implementar la condonación de deuda (Prescripción) — modelo →
  servicio → controlador → ruta — cerrado 2026-07-20, ver §2 (ahora requiere
  la carga de un documento probatorio de auditoría, más allá del
  comportamiento original de v0.1); salda sus vigencias, calcula su monto y
  verifica el artículo 817 desde el 2026-10-25
- [x] Implementar exoneraciones y exentos (solo existían en Financiero legacy)
  — 2026-10-25, ver §2
- [ ] Construir el libro centralizado de deuda (ver §12)
- [x] Implementar la generación de invoice masivo / cuenta masiva —
  completamente implementado
- [ ] Construir la UI Inertia de cara al personal para el dominio
  Agreement/plan de pagos (actualmente solo vía API de Financiero, ver §7)
- [ ] Migrar los sitios de llamada restantes de `Tenant::legacyDatabase()`
  fuera del acceso a BD legacy cruda hacia el bridge HTTP de Financiero
  (`PropertyTaxBarcodeService`, `PazYSalvoController`,
  `PayrollSheetController`, `PredialTransactionContabilidad` — ver §6;
  `PrescripcionController` y `ContabilidadPrescripcion` eran código muerto y
  se eliminaron el 2026-10-25)
- [ ] Retirar el espejo `tesoliquidapredial*` moviendo sus lectores de Financiero hacia AMS (ver §6)
- [x] Conectar `EconomicDestinationController` a una ruta — hecho, más se
  corrigió la relación/validación obsoleta `codes`, se agregó el trait
  `TrashedAttribute` faltante, se construyeron las páginas Vue faltantes, y
  se agregó una prueba de feature

### PII / Rutas de Counter
- [x] Diseñar e implementar el servicio de redacción de PII (campos
  etiquetados, aplicación automática en recursos públicos, enmascarado
  parcial, opt-in para Office/Admin) — ya implementado:
  `PiiRedactor`/`HasPiiFields`/`PiiMaskType`/`RedactPiiOnCounterRoutes` (ver §5)
- [ ] Considerar una convención/prueba/helper que haga más difícil olvidar
  la llamada manual `redactor->redact(...)` en futuros controladores
  públicos (riesgo residual, ver §5)
- [ ] Agregar validación/advertencia de divergencia de
  `interest_start_month` contra el último período de descuento por
  incentivo activo

### Bridge de Financiero / dominio Agreement
- [ ] Agregar una prueba unitaria dedicada para la lógica de división en
  cuotas de
  `PropertyTaxDocumentGenerationService::createAgreementFromAccountStatement()`
- [ ] Decidir si `Agreement`/`AgreementPayment` necesitan una UI Inertia de
  cara al personal, o si la gestión mediada por Financiero es la dirección
  permanente de producto
- [x] Campos ambientales de `Statute` — nunca hizo falta ninguna migración;
  `teso-reconocimientoPredial.php` ya se conecta vía
  `RateSettingController::environmental()` (confirmado 2026-07-20, ver la
  sección "Brechas que Bloqueaban la Migración" al inicio de este archivo)
- [x] Migración con alcance de tenant de `PayrollOperatorSetting` —
  descartada por decisión explícita el 2026-07-20; se mantiene en el blob
  JSON central `tenants.data` (ver la sección "Brechas que Bloqueaban la
  Migración" al inicio de este archivo)

### Seguridad (auditoría 2026-07-27 — ver §9, todo corregido el mismo día)
- [x] Agregar el guardián `tokenCan('...')` a
  `EmbedTokenController::store()` — corregido, `embed-login:write`; la
  reemisión de tokens de producción para los 9 tenants en vivo es un paso
  operativo separado, aún no ejecutado (ver §9)
- [x] ~~Corregir `LegalNotificationController::downloadBatch()`~~ —
  reclasificado como intencional (avisos legales de dominio público), no
  una brecha; ver la entrada corregida de §5
- [x] ~~Reconciliar la búsqueda pública por número de
  identificación/nombre de `LegalNotificationController::index()`~~ — igual
  que arriba, intencional
- [x] Habilitar rate limiting con nombre en el bridge de Financiero — la
  causa raíz en realidad era que `RouteServiceProvider` nunca se registró en
  `bootstrap/providers.php` en absoluto; corregido, más un limitador
  dedicado `financiero-api` adjunto a las rutas de webhook + `financiero.*`
- [x] Agregar `lockForUpdate()` a la asignación de `consecutive` en la
  generación de `Invoice`/`AuthorizedInvoice`/`Agreement`/`AccountStatement`/`ClearanceCertificate`/`Forgiveness`
  (6 sitios, uno más de lo contado originalmente) — corregido
- [x] **(encontrado durante la corrección, no listado originalmente)** la
  autenticación por bearer-token de `financiero_service` estaba
  completamente rota para solicitudes HTTP reales — corregido mediante un
  `FinancieroServiceToken`/`FinancieroServiceGuard` dedicado, ver §9

### Corrección (auditoría 2026-07-27 — ver §9, todo corregido el mismo día)
- [x] Corregir `RateFilterCallables::appraisalInFiscalUnitRange()` —
  corregido, ahora verifica todos los IDs de rango configurados
- [x] Abordar el riesgo de OOM en exportación masiva de
  `MassPersuasiveInvoiceExport`/`MassAccountStatementExport` — corregido
  vía `PhpSpreadsheet::setCache()` + un adaptador PSR-16 dedicado respaldado
  por disco; el cambio de configuración `memory_limit=1G` de la cola se
  mantiene como red de seguridad complementaria
- [x] Proteger `LateInterestCalculator::calculateDaysOfDelay()` contra
  `to < from` — corregido
- [x] ~~Eliminar la prueba duplicada obsoleta
  `tests/Office/Feature/PropertySearchControllerTest.php`~~ — corrección:
  no es un duplicado, no eliminarla; es la única prueba de regresión de
  bearer-token real y atrapó el bug del guard de auth de arriba

### Pruebas
- [x] Prueba unitaria directa para `FiscalYearAssessmentCalculator`
- [x] Pruebas para `RateFilterCallables` (estrato, tipo de predio,
  destinación, código de destinación)
- [x] Pruebas para `RateCapCallables` (tope/paso de prevAmountPercentage,
  prevAmountPercentageIncrease, sin assessment previo)
- [x] Pruebas para `PropertyTaxCalculationService` (calculate retorna sin
  guardar, calculateAndPersist guarda en BD)
- [x] Prueba para `generateAccountStatementForProperty()`
- [x] Pruebas de validación de tipo del constructor para
  `WompiElectronicPaymentService` y `EcollectElectronicPaymentService`
- [x] Pruebas para la detección de cambio de predio y la exención de
  destinación 'R'/'S' de `RateCapCallables` —
  `tests/Office/Unit/TreasuryCalculationTest.php`
  (`test_law44_returns_false_when_new_construction`,
  `test_law1995_returns_false_for_residential_destination_code`,
  `test_law1995_returns_false_when_new_construction`), confirmado
  2026-07-27
- [ ] Prueba para el callable de filtro `appraisalInFiscalUnitRange` — ahora
  también bloqueada por un bug real en el propio callable, ver §9
- [x] Reemplazar `test_ecollect_can_create_electronic_payment` con llamada
  real por un mock `Http::fake()` — hecho, confirmado 2026-07-27
  (`ElectronicPaymentServiceTest`/`ElectronicPaymentTest` ambos usan
  `Http::fake()`). Wompi todavía no tiene ninguna prueba HTTP mockeada —
  solo validación del constructor, ver §9.

### Migración de tasa/tope predial en MigrateDFU (auditoría 2026-08-12 — ver §10)
- [x] Migrar `estatutos.min_predial` al `RateSetting.min_value` de property
  — corregido en `migrateStratificacionRates()`
- [x] Migrar `estatutos.norma_predial_tasa` al `RateCap.values` de
  `law44_of_1990`/`law1995_of_2019` (antes siempre `[]`, un no-op
  permanente) — corregido en `attachLawCaps()`/`attachAllStatuteLawCaps()`,
  controlado por `norma_predial`
- [x] Eliminar `findOrCreateImpliedRateSetting()` — fabricaba filas
  `RateSetting` catch-all sin filtrar que se filtraban al cálculo en vivo
  para cualquier predio que compartiera ese año fiscal; eliminado por
  completo, los detalles históricos ahora migran con `rate_id = null`
  cuando nada coincide
- [ ] Rellenar/volver a migrar los 9 tenants ya migrados (de la ejecución
  del 2026-07-20) — lo anterior son solo correcciones del script de
  migración y no corrigen retroactivamente los datos ya sentados en las BD
  de tenant en vivo
- [ ] Cargar la fila de `interest_rates` del mes actual para `dorado` (y
  auditar los otros 8 tenants por la misma brecha) — problema operativo de
  frescura de datos no relacionado, encontrado durante esta sesión, no un
  bug de código
