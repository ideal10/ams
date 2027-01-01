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

Ruta: `app/Office/Models/Treasury/Property.php`

- identifica el predio a través de los años;
- almacena `registration_number` y `cadastral_code`;
- posee registros anuales y propietarios;
- expone accessors de último registro y último propietario principal para la UI.

Relaciones importantes: `records()`, `owners()`, `assessments()` (a través de registros).

### PropertyRecord

Ruta: `app/Office/Models/Treasury/PropertyRecord.php`

- representa el estado del predio para una vigencia fiscal;
- contiene los inputs de liquidación: `appraisal_value`, estrato, dirección,
  áreas, tipo de predio y código de destino económico.

Campos importantes:

```
fiscal_year, address, appraisal_value, stratum,
hectares, square_meters, built_area,
property_id, property_type_id, economic_destination_code_id,
paid_at, settled_at, settled_by_type, settled_by_id
```

`paid_at` se llena cuando un pago cubre la vigencia; `settled_at`/`settled_by`
cuando su deuda terminó sin pago (ver "Vigencias Saldadas"). El scope
`outstanding` devuelve las vigencias ni pagadas ni saldadas.

Usar `PropertyRecord` como fuente para el cálculo anual del impuesto predial.
No reconstruir la separación vieja entre `PredioInformacion`, `Avaluo` y
modelos relacionados 0.1.

### PropertyOwner

Ruta: `app/Office/Models/Treasury/PropertyOwner.php`

- almacena información del propietario;
- soporta búsqueda del propietario principal/más reciente.

Las páginas de Counter deben ser cuidadosas con los campos del propietario
(número de documento, nombre completo).

### Assessment

Clase: `App\Office\Models\Treasury\PropertyTax\Assessment`. Los modelos bajo
el namespace `Treasury\PropertyTax` usan nombres de clase cortos, sin prefijo
— el namespace mismo aporta el contexto `PropertyTax` (`Invoice`,
`AccountStatement`, `Assessment`, `Statute`, `Concept`,
`ClearanceCertificate`, `Forgiveness`, etc. — no
`PropertyTaxInvoice`/`PropertyTaxAssessment`/etc.). Esto difiere de la lista
de "nombres preferidos de impuesto predial" de `nomenclatura.md`, que muestra
la forma con prefijo completo; tratar la forma sin prefijo, calificada por
namespace, de abajo como la convención real en el código.

Ruta: `app/Office/Models/Treasury/PropertyTax/Assessment.php`

- almacena el resultado de la liquidación anual como monto a cobrar;
- registra qué estatuto y descuentos se usaron;
- almacena valor total, interés total, descuentos, total a pagar y días de mora.

Relaciones: `details()`, `record()`, `statute()`, `incentive_discount()`,
`interest_discount()`, `assessable()`.

Método importante: `getPreviousAssessment()`.

Los avalúos no son solo datos de presentación — son resultados de dominio
persistidos.

### AssessmentDetail

Clase: `App\Office\Models\Treasury\PropertyTax\AssessmentDetail`.

- almacena el monto generado por un concepto aplicado (`concept()`/`concept_id`);
- rastrea valor, descuento, interés y total de línea.

Cada detalle es producido por `AssessmentDetailCalculator`.

### Estados de Cuenta, Facturas y Documentos Relacionados

Modelos actuales, todos bajo `App\Office\Models\Treasury\PropertyTax\` (ver
la nota de nomenclatura sobre `Assessment` arriba — ninguno de estos lleva
prefijo `PropertyTax` en el nombre de clase mismo):

- `AccountStatement`;
- `Invoice`;
- `ClearanceCertificate` (stub — ver `gaps.md` §2);
- `Forgiveness` (prescripción) y `Exemption` (exoneración / exento), ver
  "Vigencias Saldadas" abajo;
- `MassAccountStatementGeneration`;
- `PersuasiveInvoice`/`PersuasiveInvoiceGeneration`;
- `AuthorizedInvoice` (factura excepcional que reutiliza los avalúos de un
  estado de cuenta — solo vía Financiero bridge, ver `gaps.md` §6/§7);
- `PaymentReceipt` (conciliación de recibos de caja — solo vía Financiero bridge);
- `Agreement`/`AgreementInstallment`/`AgreementPayment` (dominio de acuerdos
  de pago, ver `gaps.md` §7);
- `App\Office\Models\Treasury\ElectronicPayment` (no bajo `PropertyTax` —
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

Viven bajo `app/Office/Models/Treasury/PropertyTax/` (el subdirectorio
`Settings` que esta sección describía antes no existe — estos modelos están
directamente en el namespace `PropertyTax`, junto a
`Invoice`/`AccountStatement`/etc.), con algunas configuraciones tenant-wide
que no son de `PropertyTax` en `app/Office/Models/Treasury/`:

- `Statute`: período legal/de la regla y comportamiento de inicio de interés.
  El factory es `database/factories/.../PropertyTax/StatuteFactory.php`; el
  `EstatutoFactory` legacy fue eliminado.
- `Concept`: un concepto tributario (predial, bomberil, ambiental,
  alumbrado público) — identidad, vínculo con el estatuto, banderas de
  descuento/interés, vínculo con concepto padre, y topes (`caps()`,
  `BelongsToMany` a `ConceptCap`). Un Concept ya no lleva su propio
  valor/período directamente — ver `ConceptRate`.
- `ConceptRate`: el valor (`value`, `divisor`) de un Concept para un
  segmento de predio — un Concept tiene `hasMany` `ConceptRate`s, y
  distintas tarifas típicamente aplican *al mismo tiempo* a distintos
  segmentos (p. ej. residencial vs. comercial), no a distintos períodos.
  Los filtros que deciden a qué predios aplica una tarifa (`filters()`,
  `BelongsToMany` a `ConceptRateFilter`) están asociados al `ConceptRate`,
  no al `Concept`, ya que la segmentación es lo que varía de una tarifa a
  otra. Una tarifa también lleva una ventana de aplicabilidad *opcional*
  (`applies_from/to_year`, `applies_from/to_month`) para el caso
  excepcional en que un valor deba cambiar a mitad de período — la mayoría
  de las tarifas la dejan sin definir y aplican indefinidamente.
- `ConceptRateFilter`: condiciones que deciden a qué predios aplica una
  tarifa de concepto (tipo de predio, destino económico, estrato, rango de
  unidad fiscal, etc.) — la forma principal en que un Concept termina
  teniendo más de un `ConceptRate`.
- `ConceptCap`: configuración de topes, implementada y conectada en
  `AssessmentDetailCalculator` vía `ConceptCapCallables` (ver "TODOs de
  Cálculo Conocidos" más abajo — esto ya no es un TODO).
- `EconomicDestination`;
- `IncentiveDiscount`;
- `InterestDiscount`.

Tenant-wide (no bajo `PropertyTax`):

- `App\Office\Models\Treasury\InterestRate`;
- `App\Office\Models\Treasury\FiscalUnit`;
- `App\Office\Models\Treasury\FiscalUnitRange`;
- `App\Office\Models\Treasury\FiscalUnitValue`;
- `App\Office\Models\Treasury\PropertyType`.

Nota: el antiguo modelo `EconomicDestinationCode` y su factory fueron
eliminados durante el refactor de impuesto predial. Los códigos de destino
económico ahora están plegados dentro de `EconomicDestination`. No reintroducir
un modelo de código separado en código nuevo.

Las configuraciones de pago electrónico son modelos del tenant (Admin las
gestiona dentro del tenant) porque cada entidad tiene sus propias credenciales:

- `App\Office\Models\Treasury\ElectronicPaymentSetting`.

La mayoría de las configuraciones son dependientes del tiempo. Usar
`InYearRangeScope` y `InMonthRangeScope` donde estén disponibles en vez de
reimplementar el filtrado por fecha. `ConceptRate` es la excepción: su
ventana es configuración opcional/excepcional en lugar de su propósito
principal — ver la nota de `ConceptRate` arriba — pero ambos scopes ya
tratan los límites nulos como abiertos, así que los mismos traits aplican
sin cambios.

Los modelos de impuesto predial viven bajo el namespace `PropertyTax` mientras
que sus tablas tenant usan el prefijo `property_tax_`. La inferencia de nombre
de tabla por defecto de Laravel no incluye namespaces, así que estos modelos
deben declarar su nombre de tabla explícitamente. Mantener
`tests/Office/Unit/PropertyModelContractTest.php` actualizado al agregar o
renombrar un modelo de Impuesto Predial, para detectar regresiones de nombre
de tabla antes de runtime.

## Flujo de Cálculo del Avalúo

Servicios de orquestación principales:

- `App\Office\Services\Treasury\PropertyTaxCalculationService`;
- `App\Office\Services\Treasury\PropertyTaxCalculationContextResolver`.

Calculadores de dominio principales:

- `App\Office\Calculators\Treasury\PropertyTax\PropertyTaxCalculator`;
- `App\Office\Calculators\Treasury\PropertyTax\FiscalYearAssessmentCalculator`;
- `App\Office\Calculators\Treasury\PropertyTax\AssessmentDetailCalculator`;
- `App\Office\Calculators\Treasury\PropertyTax\LateInterestCalculator`.

DTOs de cálculo y objetos de resultado:

- `CalculationContext`;
- `AssessmentCalculationResult`;
- `DetailCalculationResult`.

### Paso 1: Orquestar el Flujo

Los controladores y jobs deben llamar a `PropertyTaxCalculationService`. Este
servicio es responsable de:

- cargar los registros de vigencia fiscal del predio;
- resolver los contextos de cálculo;
- coordinar el calculador a nivel de predio;
- convertir los objetos de resultado en modelos de avalúo;
- envolver la persistencia en una transacción;
- guardar el avalúo y sus detalles.

Usar `calculate()` cuando una pantalla necesite previsualizaciones de avalúo
sin persistir. Usar `calculateAndPersist()` cuando se requieren avalúos
persistidos.

### Paso 2: Resolver el Contexto de Cálculo

`PropertyTaxCalculationContextResolver::resolve()` crea un `CalculationContext`
inmutable para un `PropertyRecord`. Resuelve:

1. el estatuto aplicable;
2. los conceptos aplicables (vía el `ConceptRate` cuyos filtros coincidan con
   este predio, si alguna de sus tarifas lleva una ventana de aplicabilidad);
3. el descuento de incentivo si está habilitado;
4. el calculador de interés de mora si está habilitado;
5. el descuento de interés si está habilitado.

Resolución del estatuto:

- busca un estatuto en la vigencia fiscal del registro;
- además filtra por mes para la vigencia fiscal actual;
- deshabilita el descuento de incentivo fuera de la vigencia fiscal actual;
- puede habilitar/deshabilitar el interés según el año/mes de inicio del
  estatuto.

Resolución de tarifa:

- carga las filas candidatas de `ConceptRate` para la vigencia fiscal del
  registro (vía `inYearRange`/`inMonthRange` en `ConceptRate`, unido a su
  `Concept` padre) — la mayoría de las tarifas no tiene ventana definida,
  así que este paso es un filtro sin efecto para ellas y solo reduce
  candidatos cuando la ventana de una tarifa fue configurada explícitamente;
- aplica los filtros de cada `ConceptRate` candidato contra el registro —
  este es el paso de selección principal: es lo que elige, entre las varias
  tarifas simultáneas de un Concept, la que corresponde al segmento de este
  predio;
- rechaza múltiples tarifas aplicables del mismo tipo de Concept en un
  mismo cálculo (es decir, filtros que no son mutuamente excluyentes para
  este registro), y el `ConceptRate` resuelto se adjunta a su `Concept` vía
  `Concept::withResolvedRate()` para el resto del cálculo.

**Política de tarifa predial.** Para el concepto `property`,
`PropertyTaxCalculationContextResolver::resolvePropertyRate()` cobra una
**vigencia cerrada** (anterior al año de la fecha de cálculo) con la tarifa
registrada en su registro del predio (`rate_per_mille`): es la tarifa con la que
se liquidó ese año. `MigrateDFU` la importa desde el `tasa_por_mil` por avalúo de
v0.1 (las tarifas configuradas en v0.1 se editaron después y solo cubren algunos
años), o se cachea desde el primer cálculo del año. La **vigencia abierta** usa
la `ConceptRate` configurada de arriba (y la cachea en el registro), y recurre a
la tarifa registrada mientras el año aún no tenga tarifa configurada. Un año sin
ninguna de las dos no se puede calcular.

Comportamiento del descuento de incentivo:

- si un descuento de incentivo aplica, el interés y los descuentos de
  interés se deshabilitan para ese avalúo.

Comportamiento del interés:

- resuelve un `LateInterestCalculator` desde la fecha de inicio de interés
  hasta la fecha objetivo/actual;
- la configuración de tasa de interés faltante actualmente resulta en un
  calculador de interés nulo en algunos caminos.

### Paso 3: Calcular Resultados por Predio

`PropertyTaxCalculator` acepta un array de objetos `CalculationContext` y
retorna un array de objetos `AssessmentCalculationResult`. Representa la
jerarquía de negocio donde un predio contiene deuda de múltiples vigencias
fiscales.

`FiscalYearAssessmentCalculator` calcula el avalúo de una vigencia fiscal. No
carga modelos, no persiste registros, ni muta estado compartido del
calculador.

Cada `AssessmentCalculationResult` puede crear un modelo `Assessment` con:

- `record_id`;
- `fiscal_year`;
- referencia al estatuto;
- días de mora;
- referencia al descuento de incentivo;
- referencia al descuento de interés.

### Paso 4: Calcular Detalles

Para cada concepto aplicable, un `AssessmentDetailCalculator` calcula:

1. monto base;
2. valor bruto;
3. descuento de incentivo;
4. ajuste de valor mínimo;
5. interés de mora;
6. descuento de interés;
7. total final del detalle.

Monto base:

- por defecto usa `PropertyRecord::appraisal_value`;
- puede usar el resultado con descuento de un concepto padre
  (`parent_concept_id`, o `parent_concept_type` comparado contra los otros
  conceptos ya resueltos en el mismo cálculo). Cuando el padre aún no está
  resuelto para este registro, `AssessmentDetailCalculator::getBaseAmount()`
  recurre a una búsqueda explícita de `ConceptRate` acotada por año en el
  `Concept` padre.

Interés:

- usa `LateInterestCalculator` y aplica una tasa diaria al valor del
  detalle.

Valor mínimo:

- la lógica actual fija el valor del resultado en `min_value` cuando el
  valor con descuento es menor o igual a `min_value`.

Topes:

- los topes de tarifa están implementados y conectados:
  `AssessmentDetailCalculator` itera `$concept->caps` (aún acotado por
  Concept, no por período), resuelve el callable de cada `ConceptCapType`, y
  lo aplica. `ConceptCapCallables::law44of1990()`/`law1995of2019()`
  implementan las protecciones de cambio de predio y exención por destino
  económico:
  - `law44of1990`: el incremento no puede superar el porcentaje configurado
    sobre el valor del año anterior. Se omite para construcciones nuevas
    (`isNewConstruction()`).
  - `law1995of2019`: igual a la Ley 44, pero además se omite cuando el
    destino económico del predio es `'R'` (residencial) o `'S'` (vivienda
    de interés social). La Ley 44 tiene prioridad y se aplica primero.
  - la Ley 1995 se apoya en la Ley 44: solo aplica el año siguiente a que la
    Ley 44 realmente limitó (queda en los `applied_caps` del detalle previo). El
    primer año en que un tope limita aplica solo la Ley 44, el siguiente año
    consecutivo aplican ambas, y un año en que la Ley 44 no limitó reinicia la
    secuencia. El historial importado de v0.1 no trae topes aplicados, así que su
    primer año en v0.2 inicia la secuencia.
  - ninguna aplica sin un monto previo positivo, a construcciones nuevas, ni a
    los destinos económicos listados en `values[1]` del tope (por defecto
    `['R', 'S']`, lo que exentaba v0.1; el texto de la ley nombra los lotes Q y
    R, así que se espera editarlo como dato).
  - la Ley 1995 además se omite en predios rurales (tipo `'00'`) de 100
    hectáreas o más (Ley 1995 art. 2 par. 7); la Ley 44 sí los limita.
  - un estatuto con `applies_backlog` ("Aplica Rezago" en la interfaz) omite por
    completo el requisito de que la Ley 44 haya limitado el año anterior,
    aplicando su tope incondicionalmente (sujeto a las demás protecciones) para
    poder ponerse al día en años de rezago que nunca fueron limitados.
  - los topes corren en orden ascendente de `priority` (Ley 44 antes que Ley 1995).
  - ver `gaps.md` §1 para el detalle de paridad v0.1 y `tests/Office/Unit`
    para la cobertura de
    `prevAmountPercentage`/`prevAmountPercentageIncrease`/sin-avalúo-previo.

### Paso 5: Acumular Totales

`FiscalYearAssessmentCalculator` acumula los valores de los detalles en:

- `total_value`;
- `total_incentive_discount`;
- `total_interest`;
- `total_interest_discount`;
- `total`.

### Paso 6: Persistir

`PropertyTaxCalculationService::calculateAndPersist()` envuelve la
persistencia en una transacción de base de datos:

- guarda el avalúo;
- guarda cada detalle con `assessment_id`.

Los calculadores no deben guardar modelos. Retornan objetos de resultado
deterministas.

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
  **cerrado** (`calculateResults()` conserva solo las vigencias
  `PropertyRecord::isOutstanding()`, es decir ni pagadas ni saldadas);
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

## Generación de Documentos

La generación de estados de cuenta, facturas y certificados de paz y salvo
está centralizada en
`App\Office\Services\Treasury\PropertyTaxDocumentGenerationService`. Usar
este servicio desde controladores y jobs en lugar de componer PDFs/arrays de
payload inline.

La cobertura de pruebas vive en
`tests/Office/Unit/PropertyTaxDocumentGenerationTest.php`. Agregar casos ahí
al introducir un nuevo tipo de documento tributario o cambiar la forma del
payload.

### Pesos enteros por vigencia (`year_amounts`)

Las liquidaciones conservan centavos; los documentos cobran pesos enteros. Cada
documento (estado de cuenta, factura, factura autorizada y persuasiva, acuerdo,
prescripción, exoneración o exento) guarda al expedirse lo que cobra por vigencia en
`year_amounts`, y todo lo que dice un valor lee esas filas: el PDF, el código de
barras, eCollect y Wompi, el envío y los comprobantes de Financiero, el libro y los
Excel. Nada más redondea.

- `App\Office\Services\Financiero\PropertyTax\YearAmounts::allocate()` es el único lugar
  que redondea. El total es la suma exacta de todas las vigencias redondeada **hacia
  arriba**, más el cargo administrativo (también hacia arriba, en la última vigencia).
  Los pesos que pierde cada componente van a los de mayor fracción, de modo que cada
  vigencia y el documento cuadran. Lo que no se puede expresar así se rechaza
  (`PropertyTaxCalculationException`).
- Un documento hecho desde un estado de cuenta copia las filas de sus vigencias
  (`YearAmounts::copy()`); no reparte otra vez, así que cobra lo que se informó.
- Los acuerdos se hacen y se pagan en pesos enteros: `total_amount`, cada cuota y cada
  abono. Los formularios de Office exigen enteros.
- Se lee con `yearAmounts()` donde se cobra o se contabiliza, y con
  `printedYearAmounts()` donde solo se muestra: este último también responde por los
  documentos viejos que no se pueden contabilizar, con cada cifra redondeada aparte.
- Las filas no salen al serializar un documento; `exposeYearAmounts()` las muestra.
- Las páginas donde se marcan vigencias nunca suman valores: el servidor envía los
  totales de las marcadas (`PropertyTaxDocumentGenerationService::preview()`, u
  `outstandingYears()` para prescripciones y exoneraciones) y `useAmountsPreview` los
  vuelve a pedir cuando cambian (`preview_years`, recarga parcial).

Los documentos anteriores no tienen filas. `treasury:freeze-document-amounts
[--tenant=] [--dry-run]` se las da, una sola vez en la salida a producción, a los que
todavía se pueden pagar. El total sigue siendo el del papel (el valor redondeado hacia
arriba) y los códigos de barras no se rehacen. Un acuerdo con abonos conserva su total,
sus abonos y las vigencias que saldaron; las cuotas pendientes pasan a pesos enteros, la
última toma la diferencia y el libro recibe un ajuste. Una factura abierta se envía de
nuevo a Financiero. El documento cuyas vigencias no suman su total se lista y no se
toca: hay que anularlo y expedirlo otra vez, porque ya no se puede contabilizar.

### Fecha de Vencimiento

`PropertyTaxDueDateResolver::resolve()` calcula la fecha de vencimiento con
esta prioridad:

1. **Deuda de vigencias anteriores:** vence inmediatamente (`now`).
2. **Descuento de incentivo activo:** vence al final del mes de aplicación
   del descuento.
3. **Sin descuento:** último día antes de que empiece `interest_start_month`.

### Plantillas PDF (kit de documentos y apariencia v0.1)

Desde 2026-12 los PDF de Tesorería, salvo las facturas persuasivas y las
notificaciones que se arman con ellas, usan el kit de documentos de
`resources/views/pdf/document/` (ver la versión en inglés de esta guía). El
kit siempre está activo: los controladores renderizan directamente los
documentos del kit con `Pdf::view('pdf.document...')`. No hay función por
tenant ni copia clásica de las vistas v0.1.

Las facturas persuasivas conservan la apariencia v0.1 mediante
`resources/views/pdf/treasury/partials/styles` (banners azul claro `#b5d8fc`,
tablas con bordes, pie de página fijo, marca de agua "anulado", tamaño de
código de barras) y sus propios parciales `persuasive-invoice-*`.

Plantillas de documento bajo `resources/views/pdf/treasury/property-tax/`:
`Invoice` (+ los talonarios de pago "Copia contribuyente /
Copia banco" con el código de barras GS1-128), `AccountStatement` (secciones
lettered A–D), `PersuasiveInvoice`, y `OfficialLiquidationNotice` (+ bundle)
para las notificaciones legales públicas.

`PersuasiveInvoice` tiene variantes de diseño por tenant, seleccionadas con
`App\Office\Enums\Treasury\PropertyTax\PersuasiveInvoiceTemplate`
(`persuasive_invoice_template`, leída con `EntitySetting::current()` y
editable en la configuración de predial). Cada caso apunta a un parcial de contenido, encabezado y pie, más un
parcial opcional de estilos. `BOXED` y `CODED_HEADER` comparten el cuerpo y
solo cambian encabezado/pie. `IPU_BILLING_SYSTEM` porta el formato Word
"MODELO FACTURA IPU" de San Juan de Arama: papel carta, redacción legal y
tabla de liquidación propias (sobretasas y sus intereses en columnas
separadas), y un encabezado de control documental y pie de firmas repetidos
en cada página como elementos fijos. Su arte del escudo vive en
`resources/images/pdf/persuasive-invoice-ipu-billing-system/`; los códigos de
control documental, las citas normativas y el revisor son texto literal de
ese formato aprobado. El formato Word usa Arial Narrow; la plantilla usa
Nimbus Sans Narrow, de métricas compatibles, incluida en
`resources/fonts/nimbus-sans-narrow/` (URW, AGPL-3.0 con excepción de
incrustación de fuentes, por lo que incrustarla no afecta los PDF generados).

Las fuentes incluidas se cargan con una regla `@font-face` que apunta a la ruta
absoluta del archivo. `App\Services\Pdf\DomPdfDriver` (registrado sobre
`laravel-pdf.driver.dompdf` de spatie/laravel-pdf) agrega `resources/fonts` al
chroot de dompdf y guarda las métricas de fuentes en `storage/fonts` central,
no en `vendor/`. dompdf multiplica `line-height` por la altura propia de la
fuente (ascendente + descendente + interlineado), no por su tamaño, así que el
interlineado se ajusta contra un render y no con aritmética de CSS.

Las plantillas que renderizan referencias a artículos legales o la firma del
tesorero, y el firmante del paz y salvo, leen los parámetros de documentos
prediales del tenant (`App\Office\Models\Treasury\PropertyTax\DocumentSetting`,
tabla `property_tax_document_settings`, una fila). El personal los edita en
Parámetros → Parámetros de Documentos (`property_tax_settings.document_settings`);
`php artisan treasury:import-document-settings [--tenant=…] [--force]` los copia
una vez desde Financiero (`tesoparametros.nombreteso`, `configbasica.art_predial`
/ `art_notificacion`, `firmaspdf_det` idfirmas 8, `codigosbarras` tipo 01),
conservando los valores ya definidos en AMS salvo que se fuerce. Un parámetro
vacío se omite del documento.

El cuerpo por defecto de la factura persuasiva (plantillas de encabezado
clásico y con control documental) cita tres textos legales configurables, uno
por párrafo: `legal_basis_text` (tras "…artículo 354 de la Ley 1819 de
2016,"), `appeal_text` (tras "en virtud de") y `notification_text` (tras
"conforme al artículo No.354 Ley 1819 de 2016,"). El `art_predial` de
Financiero pasa a ser el fundamento legal, y el texto del recurso se compone
como "los {art_notificacion} y siguientes del {art_predial}". A diferencia de
los demás parámetros, un texto legal vacío no se omite: el PDF imprime su
etiqueta en mayúsculas sobre fondo amarillo para que el personal lo note. Las
etiquetas y la redacción fija alrededor de cada texto viven en
`DocumentSetting` (`PERSUASIVE_INVOICE_TEXT_LABELS`,
`PERSUASIVE_INVOICE_TEXT_CONTEXT`) y alimentan la vista previa en vivo del
formulario; su botón "Vista previa PDF" renderiza una factura de ejemplo
ficticia (no lee datos de contribuyentes) con los textos sin guardar, sin
almacenar nada. La vista previa la descarga la página y la muestra en un modal,
nunca en una pestaña nueva: embebida en Financiero, la cookie de sesión está
particionada al iframe y una pestaña nueva pediría iniciar sesión otra vez. El
interruptor `issuer_uses_treasurer_title` hace que el cuerpo empiece con el
cargo del tesorero ("{La|El} {treasurer_title} del {municipio}") en lugar de
la entidad del tenant. El artículo es el parámetro `treasurer_title_article`,
un selector antes del cargo en el formulario; por defecto es "El".


### Reglas de Negocio de la Factura

- **Código de barras**: `App\Office\Services\Treasury\PropertyTaxBarcodeService`
  construye el código de barras de pago GS1-128 (`barcode_bytes` crudo,
  `barcode_string` legible) al crear la factura con el prefijo y el código de
  entidad de los parámetros de documentos (importados de `codigosbarras` de
  Financiero). No se genera código de barras hasta que ambos estén definidos. Existe un
  único formato de código de barras fijo (AI 8020 = el código de servicio de
  eCollect de 2 dígitos, `01` para predial, + el consecutivo de 7 dígitos;
  monto AI 3900 de 10 dígitos, fecha de vencimiento AI 96; ver "Códigos de
  servicio del Agente ERP de eCollect" más abajo); la ramificación de formato basada en `tipo_barras` legacy fue
  eliminada ya que solo un formato está en uso.
- **Traslape de facturas pendientes**: no se puede generar una factura normal
  cuando alguna de sus vigencias aparece en una factura pendiente (sin pagar,
  no vencida, no anulada) del mismo predio. El job de generación masiva
  omite esta verificación. El flujo de pago de Counter reutiliza una factura
  pendiente que cubra las vigencias solicitadas en lugar de fallar.
- **Anulación automática**: `treasury:annul-expired-invoices` (programado
  todos los días a las 00:30, hora de Bogotá, en `routes/console.php`) anula las facturas sin
  pagar pasada su fecha de vencimiento — ya no pueden pagarse y dejan de
  bloquear la regeneración.
- **Anulación** (`HasAnnulment`): facturas, facturas autorizadas y
  persuasivas, paz y salvos, prescripciones y exoneraciones se anulan con
  `annulled_at`. No se eliminan: las consultas las devuelven salvo que pidan
  `notAnnulled()`. Un documento pagado no se puede anular, ni una factura con
  un pago electrónico en proceso. `annul()` lo verifica sobre la fila
  bloqueada y `PaymentReconciliationService` bloquea la misma fila, así que un
  pago y una anulación no pueden quedar ambos en firme. Si la anulación llegó
  primero y la pasarela o un recibo de caja confirma el pago después, el pago
  vale y la anulación se suspende (`suspended_annulled_at`). Cuando se deshace el
  último pago del documento, este vuelve a quedar anulado, no pendiente, con su
  primera fecha; la auditoría conserva quién lo había anulado. Las vigencias que
  cubre otro documento pagado siguen pagas. El personal anula solo desde la página del documento
  (`POST …/annul`, `POST …/restore`), siempre con confirmación, nunca desde
  un listado.

### Vigencias Saldadas (Prescripción, Exoneración, Exento)

La deuda de una vigencia puede terminar sin pago.
`PropertyTaxSettlementDocumentService` crea los dos documentos que lo hacen:
`Forgiveness` (prescripción, comprobante 18 en Financiero) y `Exemption`
(`ExemptionKind::EXONERATION`, comprobante 32, o `EXEMPTION`, comprobante 33):

- el personal selecciona vigencias pendientes; el documento vincula sus
  liquidaciones persistidas y su `amount` es el total de ellas;
- lo autoriza un documento soporte cargado (sin resolución ni motivo
  digitados; `resolution_number` solo existe en filas importadas por
  `migrate:dfu`), y `created_by` registra quién lo hizo;
- `PropertyRecordSettlementService` apunta todas las versiones de los
  registros de esas vigencias al documento (`settled_by`, `settled_at`); la
  vigencia debe estar pendiente y no estar en una factura pendiente ni en un
  acuerdo vigente;
- anular reabre solo las vigencias que saldó ese documento y
  encola la reversa del comprobante; restaurar vuelve a verificarlas;
- el comprobante se envía por vigencia y concepto mediante el registro de
  contabilizaciones (`puente-financiero.md`).

El artículo 817 del Estatuto Tributario aplica solo a la prescripción y es
obligatorio: `PropertyTaxStatuteOfLimitations` considera prescrita una vigencia
cinco años después del `interest_start_month` de su estatuto (1 de enero si no
está definido), y una prescripción solo puede incluir vigencias prescritas.

Pagos y saldos siguen siendo las marcas que lee el cálculo de deuda; el libro de
tesorería (abajo) registra los mismos hechos en paralelo, y `brechas.md` §12 sigue
el traslado del cálculo a él.


### Mutaciones Prediales (Cancela / Inscribe)

El personal corrige datos de predios a mano como lo hace una resolución IGAC.
Cada línea indica un código catastral y una vigencia y **cancela** el o los
registros y propietarios vigentes de ese año (`cancel`, soft delete; el editor
los muestra sin poder editarlos) o **inscribe** los nuevos (`inscribe`). Para
reemplazar una vigencia se usa una línea de cada tipo para el mismo código y
vigencia; el aplicador ejecuta todas las líneas `cancel` antes que las
`inscribe`, así que el orden no importa. No existe una operación combinada.
Ruta `treasury.property_mutations.*`; el embed "Actualización IGAC" de
Financiero (`update_igac.index`) redirige allí.

- **Borrador → validar → aplicar.** `PropertyMutationDraftService` guarda
  borradores (las líneas pueden estar incompletas; toda edición descarta la
  validación anterior). `PropertyMutationValidator` reporta errores (bloquean la
  aplicación) y advertencias (deben aceptarse) como claves de traducción bajo
  `exceptions.office.treasury.property_mutation.issues`, guardadas en
  `property_mutation_issues`, más una huella por línea del registro que
  cancelaría. `PropertyMutationApplier` revalida con bloqueo de filas, se niega
  si algo difiere de lo que el usuario revisó y aplica todas las líneas en una
  sola transacción.
- **Autorización:** documento soporte cargado (sin resolución digitada), con
  `created_by` / `applied_by` / `annulled_by`; permisos
  `treasury.property_mutations.{view,create,apply,annul,download}`.
- **Traslado de estado:** el registro inscrito conserva `paid_at` y
  `settled_by` / `settled_at` del cancelado. Su `rate_per_mille` ("Tasa por
  mil") es el valor de la línea, que el editor precarga del registro actual; si
  se deja vacío, la liquidación toma la tarifa de la configuración, y la
  validación advierte cuando el registro cancelado tenía una. Sus liquidaciones pasan al
  registro nuevo, porque los pagos marcan registros pagados a través de
  `assessment.record_id` y omiten los registros eliminados.
- **Propietarios:** se cancelan solo los de la vigencia de la línea (a
  diferencia de `IgacMutationApplier`, que cancela por documento en todos los
  años).
- **Libro de efectos:** `property_mutation_effects` lista cada fila que una
  línea canceló, inscribió, creó, restauró o trasladó. `PropertyMutationAnnuller`
  lo recorre en reversa; se niega si los datos inscritos se pagaron, saldaron,
  documentaron o reemplazaron después de aplicar.
- **Depuración:** toda actividad registrada al aplicar/anular lleva
  `properties.property_mutation_id` (`AuditContext::scope()`), filtrable en el
  visor de auditoría; `treasury:inspect-property-mutation {consecutivo}
  --tenant=` imprime líneas, issues guardados, el libro de efectos, una
  revalidación y los bloqueos de anulación sin escribir nada.

La importación de archivos RES del IGAC sigue usando `IgacMutationApplier`
directamente; falta llevarla a borradores de este flujo.

### Reglas de la Factura de Cobro Persuasivo

- Las vigencias fiscales deben ser **consecutivas e incluir la última
  vigencia con deuda pendiente**; la deuda más antigua se agrega en los
  campos persistidos "Años anteriores" (`prior_years_amount`,
  `prior_years_from/to`) porque ya fue detallada en una factura anterior.

### Notificaciones Legales Públicas

`App\Counter\Http\Controllers\Page\LegalNotificationController` publica las
facturas generadas masivamente como actos de liquidación oficial bajo
`/notificaciones` (búsqueda + descarga de PDF individual/masiva),
reemplazando al `NotificacionesController` v0.1 que leía la tabla
`facturas_masivas` poblada externamente.

## Libro de Tesorería

AMS lleva su propio registro de lo que cada contribuyente debe y pagó, por
vigencia y concepto, antes e independientemente de lo que registra la
Contabilidad de Financiero.

- **Cuentas** (`TaxpayerAccount`): una por identificación e impuesto
  (`property_tax`, `ica`).
- **Transacciones** (`Ledger\Transaction`): de solo inserción (`charge`,
  `payment`, `settlement`, `adjustment`, `reversal`). Una corrección es una reversa que niega
  las líneas originales.
- **Líneas** (`TransactionLine`): predio, registro, vigencia, concepto y valor
  con signo (positivo se debe, negativo reduce la deuda). `concept_code` y
  `period` (1 a 12) son para ICA; los códigos distinguen mayúsculas de minúsculas.
- **Imputación** (`ImputationAllocator`): artículo 804 del Estatuto Tributario;
  la vigencia más antigua primero y, dentro de ella, sanciones, intereses e
  impuesto. Lo que sobra es saldo a favor.

**Nunca bloquea un pago.** El libro se escribe después de confirmar el pago
(`LedgerOutbox`): dentro de su transacción, cada flujo solo guarda un
`LedgerEvent` (`treasury_ledger_events`), que luego se registra en el libro. Un
fallo queda en el log y en el evento, nunca rechaza el pago, y
`treasury:repair-ledger [--tenant=]` (idempotente, cada 15 minutos) registra lo
que faltó, en orden. El tablero cuenta lo que sigue pendiente. Los flujos nuevos
deben usar `LedgerOutbox::record()`, no `TreasuryLedger`.

Lo escriben los acuerdos y sus abonos, los pagos electrónicos (predial e ICA), los
recibos de caja y las prescripciones y exenciones, junto con sus reversas. Un
recibo de caja con `allocation` conserva el reparto que hizo Financiero. Crear una
factura o una factura autorizada no escribe nada; solo pagarla.

El libro funciona en paralelo con `paid_at` / `settled_by`, que el cálculo de
deuda sigue leyendo. `treasury:backfill-agreement-ledger [--tenant=]` incorpora
los acuerdos anteriores.

## Servicios de Pago Electrónico

El código de integración de proveedores vive bajo
`app/Office/Services/Treasury`:

- `ElectronicPaymentService` (abstracción compartida);
- `WompiElectronicPaymentService`;
- `EcollectElectronicPaymentService`.

Estos servicios son dueños de los detalles del protocolo del proveedor
(firmas, payloads, redirects). Los controladores y jobs orquestan el flujo y
la persistencia a través de la abstracción compartida. El estado persistido
vive en el modelo `ElectronicPayment`.

Las pruebas unitarias viven en
`tests/Office/Unit/ElectronicPaymentServiceTest.php`.

### Flujo de pago saliente (checkout)

`ElectronicPaymentController::initiate()` (Counter) redirige al ciudadano a
la página de checkout alojada del proveedor. Cada servicio de proveedor
construye su propia URL de callback de webhook al crear la transacción,
identificada por el ULID propio del `ElectronicPayment` (parámetro de ruta
`{electronicPayment}`) como medida de redundancia — el callback no depende
únicamente de que el proveedor devuelva el ticket/referencia correcto. Los
controladores de webhook son específicos por proveedor
(`EcollectWebhookController`, `WompiWebhookController` bajo
`App\Office\Http\Controllers\Api`), cada uno resolviendo su
`ElectronicPayment` vía route-model binding en lugar de buscar por
`service_transaction_id`. Las rutas viven bajo
`office/api/v1/electronic-payments/{ecollect,wompi}/{electronicPayment}/webhook`
en `routes/office/api.php`.

### Agente ERP de eCollect (entrante)

Separado del flujo de pago saliente de arriba: la integración del Agente
ERP de eCollect permite que su propia red de recaudo (cajeros bancarios,
ATMs, apps) consulte y pague facturas de AMS sin que el ciudadano visite
nunca la página de checkout de eCollect. Según el manual de eCollect,
exactamente dos métodos son entrantes (AMS los expone para que eCollect los
llame) — todos los demás métodos de ese manual (`getSessionToken`,
`GetUserExternalLogin`, `SendRecordsForPayment`, comandos de pago recurrente)
son salientes, llamados *por* AMS. El equipo de integración de eCollect
confirmó que por ahora solo se requieren estos dos endpoints entrantes para
la integración.

- `App\Office\Http\Controllers\Api\Ecollect\InvoiceQueryController@store`
  (`POST office/api/v1/ecollect/invoices/query`) — "Consulta de Factura",
  el `GetRecordsForPayment` de eCollect. Resuelve filas de `Invoice`
  pendientes por `Reference1` (número de identificación del propietario)
  y/o `Reference2` (`consecutive` de la factura).
- `App\Office\Http\Controllers\Api\Ecollect\PaymentNotificationController@store`
  (`POST office/api/v1/ecollect/payments`) — "Pago de Factura", el
  `NotifyPayments` de eCollect. Idempotente sobre `TicketId` (una repetición
  retorna directamente `SUCCESS` sin reprocesar, según el requisito de
  reintento del manual), crea un `ElectronicPayment` y lo concilia a través
  del mismo camino `updateStatus()`/`PaymentReconciliationService` que usa
  el webhook saliente.

Los agentes de eCollect configurados con las URLs anteriores siguen llegando
por el alias legacy `/private/api/v1/ecollect/...` (nombres de ruta
`office.api.legacy.v1.ecollect.*`); es el único alias `/private` que se
conserva.

Ambos endpoints comparten la lógica de resolución de referencia vía
`App\Office\Services\Treasury\EcollectAgentInvoiceLookupService`, ya que el
manual especifica que el mismo `ReferenceArray` identifica un documento
tanto en la consulta como en la notificación de pago.

#### Códigos de servicio del Agente ERP de eCollect

eCollect asigna un código de servicio por tipo de documento pagado por el
Agente ERP: **`01` es impuesto predial, `02` es Impuesto de Industria y
Comercio (ICA) y `04` es una cuota de acuerdo de pago predial de
Financiero**. Son los valores por defecto
(`ElectronicPaymentSetting::DEFAULT_PROPERTY_TAX_SERVICE_CODE`,
`DEFAULT_ICA_SERVICE_CODE` y `DEFAULT_AGREEMENT_INSTALLMENT_SERVICE_CODE`) y
el `ElectronicPaymentSetting` de eCollect del tenant puede sobrescribir cada
uno (formulario de Admin: "Property Tax ERP Agent Service Code" y "Agreement
Installment ERP Agent Service Code", exactamente dos dígitos, e "ICA ERP
Agent Service Code"; guardados como `property_tax_service_code`,
`agreement_installment_service_code` e `ica_service_code`). Se leen con
`propertyTaxServiceCode()`, `agreementInstallmentServiceCode()` e
`icaServiceCode()`.

Se usan en tres lugares:

- el segmento `8020` del código de barras de la factura: `(8020)` + código de
  servicio + consecutivo de 7 dígitos, así `(8020)010000042` es la factura
  predial 42. Ahí va el código de predial, por eso la sobrescritura se limita
  a dos dígitos;
- el `ServiceCode` de cada registro que devuelve `GetRecordsForPayment`;
- el enrutamiento en ambos endpoints: un documento cuyo `ServiceCode` es el
  de ICA es una cuota de ICA, uno con el código de cuotas de acuerdo es una
  cuota de acuerdo de Financiero, cualquier otro es una factura de predial. (No
  tiene relación con el `service_code` del setting, el `SrvCode` de la API de
  checkout de eCollect, p. ej. `1001`.)

#### `Reference2` es el campo `8020` del código de barras

`Reference2` llega como el campo `8020` del código de barras de la factura,
p. ej. `010000042111005001`: los caracteres 1-2 son el código de servicio
(`01` predial, `02` ICA, o las sobrescrituras del setting), los caracteres
3-9 el consecutivo de 7 dígitos (`0000042` es la factura 42; en ICA, el
número de liquidación de Financiero; en `04`, el número de acuerdo de
Financiero), y el resto se ignora por ahora.
`EcollectAgentReference` lo lee para ambos endpoints; el código de servicio
del campo prevalece sobre el `ServiceCode` de la solicitud, y un código que
no sea ninguno de los configurados significa que esta entidad no lo recauda
(`NO_RECORDS` en la consulta, rechazo en la notificación).

Algunos agentes envían el código de servicio y el consecutivo separados por
un carácter no numérico, p. ej. `01-0000042` o `02 700001`. Esa forma se lee
igual y con las mismas reglas: el código prevalece sobre `ServiceCode` y un
código desconocido no se recauda. Solo califican exactamente dos dígitos
iniciales, una secuencia de no dígitos y dígitos hasta el final; cualquier
otra cosa no es código de barras.

Cuando `Reference2` no tiene ninguna de esas formas — un consecutivo simple,
o ausente del todo (el modo de consulta solo por `Reference1`, "todas las
facturas pendientes de este propietario") — no hay código de barras del cual
leer el código de servicio, así que el `ServiceCode` de la solicitud es
obligatorio para elegir el tipo. Un `ServiceCode` vacío en ese caso es un
error duro (`missing_service_code`, `FAIL_SYSTEM`: `500` en la consulta,
`422` en la notificación) y no un valor por defecto silencioso a predial.

#### Impuesto de Industria y Comercio (ICA) por los mismos endpoints

Un documento cuyo `ServiceCode` es el código de servicio de ICA (`02` salvo
que se sobrescriba) es una cuota de ICA y no una factura de impuesto
predial.

- Las liquidaciones de ICA siguen en Financiero (`tesoindustria*`). AMS lee
  las pagables con `FinancieroIcaLiquidation::pending()`
  (`GET /ica-pending-liquidations`) a través de
  `EcollectAgentIcaLookupService`; cada coincidencia es un `IcaPayment` sin
  guardar.
- `ReferenceArray` = `[identificación del contribuyente, número de
  liquidación en Financiero, cuota]`. El tercer elemento vuelve en
  `NotifyPayments`, de modo que una liquidación en varias cuotas no es
  ambigua.
- Financiero no informa fecha límite: `MaxDateArray` es el fin del año en
  curso y los intereses son los fijados al liquidar.
- Con una notificación verificada, AMS guarda el `IcaPayment` (`ica_payments`,
  único por liquidación y cuota) y un `ElectronicPayment`; al conciliarlo
  se registra la cuota en la cuenta de ICA del contribuyente y se crea una
  contabilización `voucher`, que registra el recibo de caja con
  `FinancieroIcaLiquidation::postVoucher()`
  (`POST /ica-electronic-payment-voucher`). Si el pago sale de `SUCCEEDED`, el
  recibo se reversa automáticamente. Financiero recalcula la cuota,
  rechaza un valor distinto o una cuota que ya no sea la siguiente, y es
  idempotente sobre pago + liquidación + cuota. Ver
  [puente-financiero.md](puente-financiero.md).

#### Cuotas de acuerdo de pago de Financiero (código de servicio `04`)

Los tenants que aún llevan los acuerdos de pago predial en Financiero
(`tesoacuerdopredial`, sus cuotas en `tesoacuerdopredial_pagos`, los abonos en
`tesoabono`) imprimen la factura de cada cuota desde
`teso-acuerdoCuotaPredialPdf.php`, cuyo código de barras lleva `(8020)04` + el
número de acuerdo de 7 dígitos + `111005057`. Un documento con el código de
cuotas de acuerdo (`04` salvo que se sobrescriba) es una de esas cuotas. AMS
la lee de Financiero y **solo registra** su pago: nada se contabiliza en
Financiero y no se crea un `AgreementPayment` de AMS.

- AMS lee la cuota por pagar con `FinancieroAgreementInstallment::pending()`
  (`GET /property-tax-agreement-installments`) a través de
  `EcollectAgentAgreementInstallmentLookupService`. Cada acuerdo abierto
  informa una cuota: la primera que sus abonos activos no cubren por
  completo, por lo que falte de ella (la regla de la pantalla de abonos de
  Financiero). Los acuerdos cuyas cuotas no suman el total del acuerdo se
  omiten para la caja.
- `ReferenceArray` = `[identificación del contribuyente, Reference2 tal como
  llegó (o el número de acuerdo), cuota]`. `MaxDateArray` es la `fecha_pago`
  de Financiero mientras no haya pasado; una fecha vencida o ausente (`--`)
  se puede pagar hasta el fin del año en curso.
- Una notificación aceptada convierte la fila de auditoría del ticket en el
  pago: `succeeded`, sin payable, la cuota nombrada en `external_reference`
  (`financiero-agreement:{acuerdo}:installment:{n}`) y las cifras de
  Financiero en la entrada `financiero_agreement_installment` de los datos
  del servicio. No pasa por `updateStatus()`, así que nada se marca pagado ni
  se encola comprobante. Ese documento debe ser el único de su ticket y su
  valor debe coincidir con la cuota por pagar.
- Financiero sigue mostrando la cuota por pagar hasta que el personal
  registre el abono, así que una cuota con un pago `succeeded` ni se ofrece en
  la consulta ni se acepta de nuevo con otro ticket (se verifica con bloqueo).
- El personal registra cada una como abono en Financiero desde **Tesorería →
  Recaudo → Cuotas de Acuerdo Pagadas en Línea**
  (`office.treasury.agreement_installment_payments.index`, permiso
  `treasury.agreement_installment_payments.view`).

#### Rastro de auditoría

Cada llamada a `NotifyPayments` se guarda como un `ElectronicPayment`
(`provider = ecollect`, `service_transaction_id = TicketId`), también las
rechazadas, de modo que las notificaciones falsificadas o fallidas quedan
auditables en la misma tabla que usa el webhook. La fila se crea al llegar
la llamada con el payload (nunca el `SessionToken`) en
`ecollect_agent_notification`; un rechazo pone su estado en `error` (o
`declined` si `TranState` no es `OK`) y guarda el motivo en
`ecollect_agent_rejection`. Una fila rechazada no tiene payable
(`payable_type`/`payable_id` admiten nulos desde
`2026_10_14_060000_make_electronic_payments_payable_nullable`). Los
reintentos de eCollect reutilizan la misma fila, y el reintento aceptado la
convierte en el pago del primer documento (los demás documentos del mismo
ticket tienen sus propias filas). Solo las filas `succeeded` cuentan como
ticket ya registrado. `invoices/query` se registra en log (`Log::info` por
respuesta, `Log::error` si falla) pero no se guarda en tabla.

Un `TicketId` repetido sigue respondiendo `SUCCESS` antes de llamar a
eCollect. Una colisión de unicidad solo se confirma si ese ticket ya está
registrado; cualquier otra (por ejemplo un segundo ticket para una cuota ya
pagada) se rechaza.

#### Sin autenticación de solicitud (confirmado con eCollect)

**`invoices/query` y `payments` no tienen autenticación de solicitud.** El
propio manual del Agente ERP de eCollect no documenta ningún endpoint de
login/emisión de token expuesto al comercio (el único campo `Password` en
todo el manual es un campo opcional suelto en la solicitud de
`GetRecordsForPayment`, sin un username que lo acompañe), y el equipo de
integración de eCollect confirmó directamente que la autenticación en estos
dos endpoints es opcional y típicamente no la implementan los
integradores. AMS los publica sin autenticación en consecuencia — esto
coincide con el patrón de integración esperado por eCollect, no es una
decisión pendiente. Qué implica esto en `payments`: el `TicketId` no se
confirma con eCollect (una verificación anterior contra
`getTransactionInformation` se retiró a propósito), así que una llamada se
acepta cuando su `EntityCode` (opcional: se revisa solo si la llamada y el tenant
lo tienen), las referencias y el valor coinciden con un documento abierto.
`SessionToken` es opcional y se ignora, y un documento sin `ServiceCode` es
una factura de predial. El rastro de auditoría de abajo es
lo que mantiene visibles las llamadas falsificadas.

Las pruebas viven en `tests/Office/Feature/Api/Ecollect/`.

## Flujo del Impuesto Predial en Counter

Rutas activas del portal Counter (ciudadanía):

```
GET  /predial                                           → búsqueda de predios
GET  /predial/buscar                                    → resultado de búsqueda
GET  /predial/{property}                                → detalle del predio
POST /predial/{property}/pagar                          → iniciar pago electrónico
GET  /pago/{electronicPayment}       → resultado del pago
GET  /predial/{property}/facturas/{invoice}/descargar   → descarga de factura
GET  /predial/{property}/estados/{account}/descargar    → descarga de estado de cuenta
```

Controladores de Counter:

- `App\Counter\Http\Controllers\Page\PropertyTaxController`;
- `App\Counter\Http\Controllers\Page\ElectronicPaymentController` (actualmente
  un placeholder que se está conectando junto con los servicios de pago
  electrónico).

Comportamiento actual en Counter:

- busca por ID de predio, número de registro, código catastral o dirección;
- muestra registros y propietarios con paginación;
- usa las páginas de Counter bajo `resources/js/counter/pages/property-tax`.

**Riesgo:** el controlador de Counter actualmente consulta modelos de Tesorería
de Office directamente. Eso solo es aceptable si los campos retornados son
seguros. Antes de expandir los payloads de Counter, agregar transformación
explícita o un resource de Counter para evitar exponer campos sensibles.

## Flujo del Impuesto Predial en Office

Páginas del portal Office (funcionarios):

- `resources/js/office/pages/treasury/properties`;
- `resources/js/office/pages/treasury/assessments`;
- `resources/js/office/pages/treasury/account-statements`;
- `resources/js/office/pages/treasury/settings`.

Rutas de Office activas (bajo `office.treasury.*`):

- `properties.*` — índice y detalle del predio;
- `properties.invoices.*` — facturas anidadas por predio (create, store,
  show, download);
- `properties.account_statements.*` — estados de cuenta anidados (create,
  store, show, download);
- `invoices.*` — índice plano de facturas;
- `account_statements.*` — índice plano de estados de cuenta;
- `mass_invoice_generations.*` — generación masiva de facturas;
- `mass_account_statement_generations.*` — generación masiva de estados de
  cuenta;
- `property_tax_settings.*` — configuración tributaria.

El archivo de rutas de Office actual contiene rutas activas y rutas legacy
comentadas. Al habilitar una funcionalidad de Office, conectarla a través de
controladores y páginas 0.2 activos en lugar de descomentar grupos de rutas
viejos.

## Reglas de Implementación de Configuraciones de Tesorería

Al agregar una configuración:

1. Crear un modelo bajo `app/Office/Models/Treasury/PropertyTax/` (nombre
   de clase sin prefijo — no existe un subdirectorio `Settings` separado).
2. Agregar scopes/traits de aplicabilidad por año/mes cuando corresponda.
3. Crear un controlador bajo
   `App\Office\Http\Controllers\Treasury\PropertyTax` (p. ej.
   `StatuteController`, `ConceptController` — mismo namespace que el
   modelo, no un namespace `Settings` separado).
4. Crear páginas bajo
   `resources/js/office/pages/treasury/settings/<resource>`.
5. Agregar tipos TypeScript bajo
   `resources/js/office/types/treasury/settings`.
6. Agregar datos de seed solo cuando se necesiten para comportamiento
   local/de pruebas.
7. Agregar pruebas para cualquier regla que afecte el cálculo del avalúo.

## Notas sobre el Módulo Legacy `Liquidacion`

`Liquidacion` sigue existiendo bajo los helpers de Office porque la migración
no está completa. No usarlo como modelo para nuevo comportamiento de cálculo.

Usarlo solo cuando:

- se mantiene comportamiento viejo durante la transición;
- se compara output 0.1 vs. 0.2;
- se escriben pruebas de migración;
- se construye un adaptador temporal.

El código nuevo debe usar `PropertyTaxCalculationService` para flujos de trabajo
y las clases bajo `app/Office/Calculators/Treasury/PropertyTax` para pruebas
de cálculo aisladas.

## Refactors Planeados

### Gestión de Logo y Firma

Las plantillas PDF actuales (vistas Blade renderizadas por dompdf) incrustan
logos y firmas como strings codificados en base64, lo que dificulta
actualizarlos y acopla activos binarios al código de las plantillas.

Dirección prevista:

- **UI de Admin para logos de tenant**: un flujo de carga de archivos en la
  consola Admin donde un operador central puede subir y gestionar el logo de
  cada tenant. Los logos se almacenan vía la Storage API (disco local por
  ahora, compatible con S3 después). La plantilla Blade referencia el logo
  vía `Storage::path()` para que dompdf pueda leerlo directamente del
  sistema de archivos sin codificación base64.

- **UI de Office para firmas**: un flujo de carga similar en el portal
  Office donde el personal del tenant puede gestionar la imagen de firma
  del firmante autorizado usada en facturas y otros documentos oficiales.

- **Limpieza de plantillas**: una vez existan ambos flujos de carga,
  eliminar todos los datos de imagen base64 codificados en las plantillas
  Blade y reemplazarlos con referencias directas a `Storage::path()`. Esto
  también facilita cambiar el driver de disco (p. ej. a S3) sin tocar las
  plantillas, ya que dompdf siempre recibirá una ruta absoluta local
  resuelta por Storage.
