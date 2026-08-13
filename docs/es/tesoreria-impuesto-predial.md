# Tesorería e Impuesto Predial

Tesorería es el dominio más desarrollado de AMS. El impuesto predial es el
objetivo central del refactor 0.2.

Este documento explica el modelo de dominio y el flujo de cálculo para que los
desarrolladores nuevos no continúen el patrón 0.1 de helpers amplios y arrays
sin tipo.

## Visión General del Dominio

De forma resumida:

1. Un `Property` identifica un predio tributable.
2. Un `Property` tiene registros anuales `PropertyRecord` (uno por vigencia).
3. Un `Property` tiene propietarios `PropertyOwner`.
4. Un `PropertyRecord` anual se liquida usando estatutos, tarifas, filtros,
   descuentos e intereses.
5. El resultado de la liquidación es un `Assessment`.
6. Cada tarifa aplicada genera un `AssessmentDetail`.
7. Los avalúos pueden adjuntarse a estados de cuenta o facturas mediante la
   relación morph `assessable`.
8. Las facturas pueden pasar a flujos de pago electrónico.

## Modelos Principales

### Property

Ruta: `app/Private/Models/Treasury/Property.php`

- identifica el predio a través de los años;
- almacena `registration_number` y `cadastral_code`;
- posee registros anuales y propietarios;
- expone accessors de último registro y último propietario principal para la UI.

Relaciones importantes: `records()`, `owners()`, `assessments()` (a través de registros).

### PropertyRecord

Ruta: `app/Private/Models/Treasury/PropertyRecord.php`

- representa el estado del predio para una vigencia fiscal;
- contiene los inputs de liquidación: `appraisal_value`, estrato, dirección,
  áreas, tipo de predio y código de destino económico.

Campos importantes:

```
fiscal_year, address, appraisal_value, stratum,
hectares, square_meters, built_area,
property_id, property_type_id, economic_destination_code_id
```

Usar `PropertyRecord` como fuente para el cálculo anual del impuesto predial.
No reconstruir la separación vieja entre `PredioInformacion`, `Avaluo` y
modelos relacionados 0.1.

### PropertyOwner

Ruta: `app/Private/Models/Treasury/PropertyOwner.php`

- almacena información del propietario;
- soporta búsqueda del propietario principal/más reciente.

Las páginas públicas deben ser cuidadosas con los campos del propietario
(número de documento, nombre completo).

### Assessment

Clase: `App\Private\Models\Treasury\PropertyTax\Assessment`. Los modelos bajo
el namespace `Treasury\PropertyTax` usan nombres de clase cortos, sin prefijo
— el namespace mismo aporta el contexto `PropertyTax` (`Invoice`,
`AccountStatement`, `Assessment`, `Statute`, `Concept`,
`ClearanceCertificate`, `Forgiveness`, etc. — no
`PropertyTaxInvoice`/`PropertyTaxAssessment`/etc.). Esto difiere de la lista
de "nombres preferidos de impuesto predial" de `nomenclatura.md`, que muestra
la forma con prefijo completo; tratar la forma sin prefijo, calificada por
namespace, de abajo como la convención real en el código.

Ruta: `app/Private/Models/Treasury/PropertyTax/Assessment.php`

- almacena el resultado de la liquidación anual como monto a cobrar;
- registra qué estatuto y descuentos se usaron;
- almacena valor total, interés total, descuentos, total a pagar y días de mora.

Relaciones: `details()`, `record()`, `statute()`, `incentive_discount()`,
`interest_discount()`, `assessable()`.

Método importante: `getPreviousAssessment()`.

Los avalúos no son solo datos de presentación — son resultados de dominio
persistidos.

### AssessmentDetail

Clase: `App\Private\Models\Treasury\PropertyTax\AssessmentDetail`.

- almacena el monto generado por un concepto aplicado (`concept()`/`concept_id`);
- rastrea valor, descuento, interés y total de línea.

Cada detalle es producido por `AssessmentDetailCalculator`.

### Estados de Cuenta, Facturas y Documentos Relacionados

Modelos actuales, todos bajo `App\Private\Models\Treasury\PropertyTax\` (ver
la nota de nomenclatura sobre `Assessment` arriba — ninguno de estos lleva
prefijo `PropertyTax` en el nombre de clase mismo):

- `AccountStatement`;
- `Invoice`;
- `ClearanceCertificate` (stub — ver `gaps.md` §2);
- `Forgiveness` (stub — ver `gaps.md` §2);
- `MassAccountStatementGeneration`;
- `PersuasiveInvoice`/`PersuasiveInvoiceGeneration`;
- `AuthorizedInvoice` (factura excepcional que reutiliza los avalúos de un
  estado de cuenta — solo vía Financiero bridge, ver `gaps.md` §6/§7);
- `PaymentReceipt` (conciliación de recibos de caja — solo vía Financiero bridge);
- `Agreement`/`AgreementInstallment`/`AgreementPayment` (dominio de acuerdos
  de pago, ver `gaps.md` §7);
- `App\Private\Models\Treasury\ElectronicPayment` (no bajo `PropertyTax` —
  reemplaza al antiguo `PropertyTaxPaymentTransaction` desde el refactor de
  pagos electrónicos).

No colapsar estos en un modelo genérico de documento salvo que el producto lo
decida explícitamente.

Los avalúos pueden aparecer en más de un documento tributario a lo largo del
tiempo (una factura parcial, una factura completa posterior, un estado de
cuenta, un acuerdo de pago). Esto ya está implementado como una tabla pivote
polimórfica many-to-many compartida, `property_tax_assessments_documents`
(`assessment_id`, `document_type`, `document_id`), expuesta como
`assessments(): MorphToMany` en `Invoice`, `AccountStatement`,
`PersuasiveInvoice`, `AuthorizedInvoice` y `Agreement`. Seguir este patrón
existente para cualquier tipo de documento nuevo en lugar de inventar una
forma de relación distinta.

## Modelos de Configuración

Viven bajo `app/Private/Models/Treasury/PropertyTax/` (el subdirectorio
`Settings` que esta sección describía antes no existe — estos modelos están
directamente en el namespace `PropertyTax`, junto a
`Invoice`/`AccountStatement`/etc.), con algunas configuraciones tenant-wide
que no son de `PropertyTax` en `app/Private/Models/Treasury/`:

- `Statute`: período legal/de la regla y comportamiento de inicio de interés.
  El factory es `database/factories/.../PropertyTax/StatuteFactory.php`; el
  `EstatutoFactory` legacy fue eliminado.
- `Concept`: un concepto tributario (predial, bomberil, ambiental,
  alumbrado público) — identidad, vínculo con el estatuto, banderas de
  descuento/interés, vínculo con concepto padre, y topes (`caps()`,
  `BelongsToMany` a `ConceptCap`). Un Concept ya no lleva su propio
  valor/período directamente — ver `ConceptRate`.
- `ConceptRate`: el valor con vigencia temporal de un Concept (`value`,
  `divisor`, `applies_from/to_year`, `applies_from/to_month`) — un Concept
  tiene `hasMany` `ConceptRate`s, de modo que su valor puede cambiar entre
  períodos sin duplicar la identidad del Concept. Los filtros que deciden si
  una tarifa aplica (`filters()`, `BelongsToMany` a `ConceptRateFilter`)
  están asociados al `ConceptRate`, no al `Concept`, ya que la aplicabilidad
  puede cambiar de un período a otro.
- `ConceptRateFilter`: condiciones que deciden si una tarifa de concepto
  aplica para un período fiscal dado.
- `ConceptCap`: configuración de topes, implementada y conectada en
  `AssessmentDetailCalculator` vía `ConceptCapCallables` (ver "TODOs de
  Cálculo Conocidos" más abajo — esto ya no es un TODO).
- `EconomicDestination`;
- `IncentiveDiscount`;
- `InterestDiscount`.

Tenant-wide (no bajo `PropertyTax`):

- `App\Private\Models\Treasury\InterestRate`;
- `App\Private\Models\Treasury\FiscalUnit`;
- `App\Private\Models\Treasury\FiscalUnitRange`;
- `App\Private\Models\Treasury\FiscalUnitValue`;
- `App\Private\Models\Treasury\PropertyType`.

Nota: el antiguo modelo `EconomicDestinationCode` y su factory fueron
eliminados durante el refactor de impuesto predial. Los códigos de destino
económico ahora están plegados dentro de `EconomicDestination`. No reintroducir
un modelo de código separado en código nuevo.

Las configuraciones de pago electrónico viven en el namespace Admin porque
configuran credenciales de proveedor compartidas entre toda la plataforma:

- `App\Admin\Models\ElectronicPaymentSetting`.

Las configuraciones son dependientes del tiempo. Usar `InYearRangeScope` y
`InMonthRangeScope` en vez de reimplementar el filtrado por fecha.

Los modelos de impuesto predial viven bajo el namespace `PropertyTax` mientras
que sus tablas tenant usan el prefijo `property_tax_`. La inferencia de nombre
de tabla por defecto de Laravel no incluye namespaces, así que estos modelos
deben declarar su nombre de tabla explícitamente. Mantener
`tests/Private/Unit/PropertyModelContractTest.php` actualizado al agregar o
renombrar un modelo de Impuesto Predial, para detectar regresiones de nombre
de tabla antes de runtime.

## Flujo de Cálculo del Avalúo

### Servicios y Calculadores

Servicios de orquestación:

- `App\Private\Services\Treasury\PropertyTaxCalculationService`
- `App\Private\Services\Treasury\PropertyTaxCalculationContextResolver`
- `App\Private\Services\Treasury\PropertyTaxDueDateResolver`

Calculadores de dominio:

- `PropertyTaxCalculator` — nivel de predio (múltiples vigencias)
- `FiscalYearAssessmentCalculator` — una vigencia fiscal
- `AssessmentDetailCalculator` — un detalle de tarifa
- `LateInterestCalculator` — interés de mora

### Paso 1: Orquestar el Flujo

Los controladores y jobs deben llamar a `PropertyTaxCalculationService`:

```php
// Vista previa sin persistir (para Create page)
$assessments = $this->taxService->calculate($property);

// Cálculo y persistencia (para store)
$invoice = $this->documentService->generateAndPersistInvoiceForProperty($property);
```

Usar `calculate()` cuando la pantalla necesite previsualizaciones sin persistir.
Usar `calculateAndPersist()` o los métodos del servicio de documentos cuando se
requieren avalúos persistidos.

### Paso 2: Resolver el Contexto de Cálculo

`PropertyTaxCalculationContextResolver::resolve()` crea un `CalculationContext`
inmutable para un `PropertyRecord`. Resuelve:

1. el estatuto aplicable;
2. las tarifas aplicables (con sus filtros);
3. el descuento de incentivo (si está habilitado);
4. el calculador de interés de mora (si está habilitado);
5. el descuento de interés (si está habilitado).

**Comportamiento del descuento de incentivo:** si un descuento de incentivo
aplica, los intereses y los descuentos de interés se deshabilitan para ese
avalúo.

### Paso 3: Calcular Resultados por Predio

`PropertyTaxCalculator` acepta un array de `CalculationContext` y retorna un
array de `AssessmentCalculationResult`. Representa la jerarquía donde un predio
puede tener múltiples vigencias con deuda.

### Paso 4: Calcular Detalles

Para cada tarifa aplicable, `AssessmentDetailCalculator` calcula:

1. monto base (valor catastral por defecto);
2. valor bruto (`gross_value` — antes del tope);
3. valor neto (`net_value` — después del tope, base para intereses);
4. descuento de incentivo;
5. ajuste de valor mínimo;
6. interés de mora;
7. descuento de interés;
8. total de línea.

**Orden de aplicación (importante — difiere del 0.1):**
Los topes se aplican **antes** de los descuentos de incentivo. El `net_value`
post-tope es la base para el cálculo de intereses.

### Topes de Tarifa (Rate Caps)

`ConceptCapCallables` implementa los topes legales:

- `law44of1990`: el incremento no puede superar el porcentaje configurado sobre
  el valor del año anterior. Se omite para construcciones nuevas
  (`isNewConstruction()`).
- `law1995of2019`: igual a la Ley 44, pero además se omite cuando el destino
  económico del predio es `'R'` (residencial) o `'S'` (vivienda de interés
  social). La Ley 44 tiene prioridad y se aplica primero.

### Paso 5: Acumular Totales

`FiscalYearAssessmentCalculator` acumula los valores de los detalles en:

- `total_value`
- `total_incentive_discount`
- `total_interest`
- `total_interest_discount`
- `total`

### Paso 6: Persistir

`PropertyTaxCalculationService::calculateAndPersist()` envuelve la persistencia
en una transacción de base de datos:

- guarda el avalúo;
- guarda cada detalle con `assessment_id`.

Los calculadores **no deben guardar modelos**. Retornan objetos de resultado
deterministas.

## Generación de Documentos

La generación de estados de cuenta, facturas y certificados está centralizada
en `PropertyTaxDocumentGenerationService`. Usar este servicio desde
controladores y jobs en lugar de componer PDFs/arrays inline.

### Fecha de Vencimiento

`PropertyTaxDueDateResolver::resolve()` calcula la fecha de vencimiento con
esta prioridad:

1. **Deuda de vigencias anteriores:** vence inmediatamente (`now` + offset).
2. **Descuento de incentivo activo:** vence al final del mes de aplicación del descuento (+ offset).
3. **Sin descuento:** último día antes de que empiece `interest_start_month` (+ offset).

El campo `due_date_offset` en el estatuto agrega días de gracia al resultado.

### PDFs

Los PDFs se generan con DOMPDF mediante `Pdf::view()->driver('dompdf')`.
Las plantillas viven en `resources/views/pdf/treasury/property-tax/`.

Documentos disponibles:

- `Invoice` — Factura predial (con stubs de pago y código de barras GS1-128)
- `AccountStatement` — Estado de cuenta (secciones A–D)
- `PersuasiveInvoice` — Cobro persuasivo
- `OfficialLiquidationNotice` — Acto de liquidación oficial (notificaciones)

Los bloques compartidos de plantillas viven en
`resources/views/pdf/treasury/partials/`.

### Reglas de Negocio de la Factura

- **Traslape de facturas pendientes:** no se puede generar una factura normal
  si alguna de sus vigencias ya aparece en una factura pendiente (sin pagar,
  no vencida, no anulada) del mismo predio. La generación masiva omite esta
  verificación. El flujo de pago público reutiliza la factura pendiente.
- **Anulación automática:** el comando `treasury:annul-expired-invoices`
  (programado diariamente) hace soft-delete de facturas sin pagar pasada su
  fecha de vencimiento.
- **Código de barras GS1-128:** generado por `PropertyTaxBarcodeService` al
  crear la factura, leyendo la configuración bancaria (`codigo`, `codini`)
  desde Financiero (`codigosbarras`). Null-safe cuando Financiero no está
  configurado. Existe un único formato de código de barras fijo; se eliminó
  la ramificación de formatos basada en `tipo_barras`, ya que solo un
  formato está en uso.

### Reglas de la Factura de Cobro Persuasivo

Las vigencias deben ser **consecutivas e incluir la última vigencia con deuda
pendiente**. La deuda más antigua se agrega en los campos `prior_years_*` porque
fue detallada en una factura anterior.

## Flujo Público del Impuesto Predial

Rutas públicas activas:

```
GET  /predial                                           → búsqueda de predios
GET  /predial/buscar                                    → resultado de búsqueda
GET  /predial/{property}                                → detalle del predio
POST /predial/{property}/pagar                          → iniciar pago electrónico
GET  /predial/{property}/pago/{electronicPayment}       → resultado del pago
GET  /predial/{property}/facturas/{invoice}/descargar   → descarga de factura
GET  /predial/{property}/estados/{account}/descargar    → descarga de estado de cuenta
```

**Riesgo:** el controlador público actualmente consulta modelos Private de
Tesorería directamente. Antes de expandir los payloads públicos, agregar
transformación explícita o un resource de Public para evitar exponer campos
sensibles.

## Flujo Private del Impuesto Predial

Rutas Private activas (bajo `private.treasury.*`):

- `properties.*` — índice y detalle del predio
- `properties.invoices.*` — facturas anidadas por predio (create, store, show, download)
- `properties.account_statements.*` — estados de cuenta anidados (create, store, show, download)
- `invoices.*` — índice plano de facturas
- `account_statements.*` — índice plano de estados de cuenta
- `mass_invoice_generations.*` — generación masiva de facturas
- `mass_account_statement_generations.*` — generación masiva de estados de cuenta
- `property_tax_settings.*` — configuración tributaria

## Pagos Electrónicos

Los proveedores de pago viven bajo `app/Private/Services/Treasury`:

| Clase | Propósito |
|---|---|
| `ElectronicPaymentService` | Abstracción compartida |
| `WompiElectronicPaymentService` | Integración Wompi |
| `EcollectElectronicPaymentService` | Integración Ecollect |

Estos servicios son dueños de los detalles del protocolo del proveedor
(firmas, payloads, redirects). Los controladores orquestan el flujo y la
persistencia a través de la abstracción compartida. El estado persistido vive
en el modelo `ElectronicPayment`.

El webhook de Ecollect está completamente conectado; el de Wompi está
parcialmente conectado — ver `gaps.md` §3.

## TODOs de Cálculo Conocidos

Esta lista es más corta que antes — la mayoría de los ítems de abajo se
resolvieron durante el refactor del calculador (ver `gaps.md` §1 para el
detalle de los ítems cerrados). El único ítem abierto que queda:

- `recibo_caja` (un cargo único de generación de documento definido en el
  estatuto) todavía no se acumula en ningún lado. No debe ir en
  `FiscalYearAssessmentCalculator` — pertenece a la capa de agregación de
  documentos (generación de factura/estado de cuenta), no al cálculo fiscal
  anual recurrente. Ver `gaps.md` §1.

Resuelto (se mantiene aquí solo como referencia, no como checklist — ver
`gaps.md` para el estado autoritativo): `getDueDate()` está implementado vía
`PropertyTaxDueDateResolver`; los topes de tarifa están implementados en
`AssessmentDetailCalculator` vía `ConceptCapCallables`; el `catch (\Exception)`
genérico en `resolveInterestCalculator()` fue eliminado; la resolución
duplicada de tipo de concepto lanza `PropertyTaxCalculationException` en lugar
de un `\RuntimeException` genérico.

## Discrepancias de Cálculo Legacy

La referencia de comportamiento v0.1 es
`main:app/Helpers/Tesoreria/Liquidacion.php`. Durante el refactor del
calculador se identificaron estos comportamientos legacy como no
completamente representados en el calculador/esquema 0.2. Al 2026-07-20,
todos menos uno están cerrados — ver `gaps.md` §1 para el detalle a nivel de
archivo de cada uno:

- las vigencias fiscales pagadas se omiten en v0.1 vía `pagado` —
  **cerrado** (`resolveContexts()` filtra con `whereNull('paid_at')`);
- v0.1 detecta deuda del año anterior para decidir si se permiten los
  descuentos de incentivo del año actual — **cerrado**
  (`hasPriorDebtBlockingIncentiveDiscount()`);
- las reglas de tope/norma estatutarias limitan los incrementos de predial,
  ambiental y bomberil según los valores de liquidación del año anterior —
  **cerrado** (`ConceptCapCallables::law44of1990()`/`law1995of2019()`);
- el comportamiento de alumbrado público depende de flags rural/urbano —
  **cerrado** (`ConceptRateFilterCallables::propertyTypeMatches()`);
- el comportamiento legacy de interés y descuento de interés tiene flags
  específicos por concepto — **cerrado**
  (`PropertyTaxCalculationService::calculate()` acepta
  `$interest_enabled`/`$incentive_discount_enabled`/`$interest_discount_enabled`);
- los cargos por recibo de caja o administrativos (`recibo_caja`) se agregan
  al total de la liquidación — **todavía abierto**, ver "TODOs de Cálculo
  Conocidos" arriba.

No reintroducir reglas ya cerradas como estado ad hoc del calculador si se
vuelve a tocar esta área — las configuraciones/campos de contexto/pruebas ya
existen; extenderlos en lugar de duplicar lógica inline.

## Notas sobre el Módulo Legacy `Liquidacion`

`Liquidacion` sigue existiendo bajo los helpers de Private porque la migración
no está completa. No usarlo como modelo para nuevo comportamiento de cálculo.

Usarlo solo cuando:

- se mantiene comportamiento viejo durante la transición;
- se compara output 0.1 vs. 0.2;
- se escriben pruebas de migración;
- se construye un adaptador temporal.

El código nuevo debe usar `PropertyTaxCalculationService` para flujos de trabajo
y las clases bajo `app/Private/Calculators/Treasury/PropertyTax` para pruebas
de cálculo aisladas.
