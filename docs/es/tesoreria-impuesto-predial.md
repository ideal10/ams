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
5. El resultado de la liquidación es un `PropertyTaxAssessment`.
6. Cada tarifa aplicada genera un `PropertyTaxAssessmentDetail`.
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

### PropertyTaxAssessment

Ruta: `app/Private/Models/Treasury/PropertyTaxAssessment.php`

- almacena el resultado de la liquidación anual como monto a cobrar;
- registra qué estatuto y descuentos se usaron;
- almacena valor total, interés total, descuentos, total a pagar y días de mora.

Relaciones: `details()`, `record()`, `statute()`, `incentive_discount()`,
`interest_discount()`, `assessable()`.

Los avalúos no son solo datos de presentación — son resultados de dominio
persistidos.

### PropertyTaxAssessmentDetail

- almacena el monto generado por una tarifa aplicada;
- rastrea valor, descuento, interés y total de línea.

Cada detalle es producido por `AssessmentDetailCalculator`.

### Estados de Cuenta, Facturas y Certificados

Modelos actuales:

| Modelo | Concepto |
|---|---|
| `Invoice` | Factura predial |
| `AccountStatement` | Estado de cuenta |
| `MassInvoiceGeneration` | Generación masiva de facturas |
| `MassAccountStatementGeneration` | Generación masiva de estados de cuenta |
| `ClearanceCertificate` | Paz y Salvo (stub) |
| `Forgiveness` | Prescripción (stub) |
| `ElectronicPayment` | Transacción de pago electrónico |

No colapsar estos en un modelo genérico de documento salvo que el producto lo
decida explícitamente.

## Modelos de Configuración

Viven bajo `app/Private/Models/Treasury/Settings`:

| Modelo | Propósito |
|---|---|
| `Statute` | Estatuto / período legal y comportamiento de interés |
| `RateSetting` | Una tarifa configurada a aplicar |
| `RateFilter` | Condiciones que deciden si una tarifa aplica |
| `RateCap` | Configuración de topes (Ley 44/1990, Ley 1995/2019) |
| `PropertyType` | Tipo de predio |
| `EconomicDestination` | Destino económico y su código |
| `IncentiveDiscount` | Descuento de incentivo por pronto pago |
| `InterestDiscount` | Descuento sobre intereses |
| `InterestRate` | Tasa de interés por período |
| `FiscalUnit` | Unidad monetaria (ej. UVT, salario mínimo) |
| `FiscalUnitValue` | Valor de la unidad monetaria por vigencia |

Las configuraciones son dependientes del tiempo. Usar `InYearRangeScope` y
`InMonthRangeScope` en vez de reimplementar el filtrado por fecha.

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

`RateCapCallables` implementa los topes legales:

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
  crear la factura, leyendo la configuración bancaria desde Financiero
  (`codigosbarras`). Null-safe cuando Financiero no está configurado.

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

**Pendiente:** los controladores de webhook de Wompi y Ecollect tienen
namespaces incorrectos y no están conectados a ninguna ruta.

## Brechas Conocidas (ver `gaps.md` para lista completa)

Funcionalidades pendientes de implementar:

- `recibo_caja` (cargo por emisión de documento) en el estatuto;
- código de barras GS1-128 en las facturas (PDF funciona, barcode no);
- exportación CSV de estados de cuenta;
- Paz y Salvo (modelo es stub, sin controlador ni servicio);
- cobro persuasivo (requiere reconstrucción en patrones 0.2);
- prescripción/condonación (modelo es stub);
- webhooks de Wompi y Ecollect (namespace incorrecto, sin rutas);
- servicio de redacción de PII para rutas públicas;
- validación de consistencia de `interest_start_month` vs. período de descuento de incentivo.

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
