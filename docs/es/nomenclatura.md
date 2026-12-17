# Nomenclatura y Lenguaje

AMS 0.2 usa los nombres como herramienta arquitectural. El codebase 0.1 mezclaba
términos de negocio en español, convenciones del framework en inglés y ubicaciones
genéricas de Laravel. El refactor mueve intencionalmente el código nuevo hacia
nombres de dominio en inglés y namespaces específicos por portal.

## Nombre del Producto

Usar `AMS` como nombre del producto.

Forma expandida: **Accounting Management System**.

Nombre histórico: Financiero AMS. Usar el nombre histórico solo al referirse a
código viejo, configuración legacy, nombres de servicios viejos o artefactos de
despliegue/base de datos que aún contengan esa palabra.

## Nombres de Portal

AMS se divide en la consola central Admin y dos portales que cada entidad con
tenant AMS puede ofrecer. Usar exactamente:

| Nombre | Quién lo usa | Código | URLs |
|--------|--------------|--------|------|
| `Admin` | operadores de la plataforma IDEAL.10 | `app/Models`, `app/Http` (no existe `app/Admin`) | `/admin` en el dominio central |
| `Office` | funcionarios de la entidad, con roles definidos por su administrador | `App\Office`, `routes/office`, `resources/js/office` | `/office` en el dominio del tenant |
| `Counter` | ciudadanía que consulta sus facturas y cuentas | `App\Counter`, `routes/counter`, `resources/js/counter` | sin prefijo en el dominio del tenant |
| `Shared` | código frontend usado por más de uno de los anteriores | `resources/js/shared` | — |

Una **entidad** (`App\Models\Entity`) es la organización atendida: un
municipio o una de sus dependencias. Un **tenant** es la base de datos AMS que
respalda a una entidad; los portales solo existen para una entidad activa, con
tenant y con el interruptor del portal encendido (`App\Enums\Portal`).

Llamar a Office y Counter "portales", no "subapps". Mantener los nombres en
inglés dentro de la prosa en español y describirlos la primera vez ("el portal
Office, de los funcionarios").

No usar:

- `Private` ni `Public` en código nuevo: son los nombres v0.1 de Office y
  Counter (ver `historial-refactorizacion.md`). Solo sobreviven en el alias
  legacy de webhooks ecollect `/private/api/v1` y en las migraciones que
  renombran tablas, guards y tipos morph viejos;
- `Central` como namespace de código nuevo en Admin;
- `Organization` como nombre primario en Office;
- `Financiero` como namespace del funcionario;
- `Tenant` como nombre de portal visible al usuario.

`Tenant` sigue siendo un concepto de infraestructura/dominio para la base de
datos AMS detrás de una entidad.

Las columnas polimórficas `*_type` guardan alias del morph map (`office_user`,
`counter_user`, `admin_user`, `entity`, ...) registrados en
`AppServiceProvider::morphMap()`, nunca nombres de clase. Todo modelo nuevo que
pueda ser destino de una relación morph necesita su alias ahí. Los textos que
incluyen el tipo, como las claves de idempotencia y los flujos de eventos del
libro de tesorería, también se arman con `getMorphClass()`, y el código que
convierte un tipo guardado en clase usa `Model::getActualClassNameForMorph()`.

## Nombres de Módulo

Usar `Treasury` para el módulo de tesorería. El nombre viejo era `Tesoreria`.
Clases, rutas y componentes nuevos deben usar `Treasury`.

Usar `HumanResources` para el módulo de recursos humanos refactorizado. El
nombre `GestionHumana` puede permanecer en código no migrado.

## Nombres de Dominio

Los nombres de dominio 0.2 deben ser explícitos y directos.

Nombres preferidos de impuesto predial. Los modelos bajo el namespace
`App\Office\Models\Treasury\PropertyTax` usan nombres de clase cortos, **sin
prefijo** — el namespace mismo aporta el contexto `PropertyTax`, así que la
clase es `Invoice`, no `PropertyTaxInvoice`. Los modelos que viven
directamente bajo `App\Office\Models\Treasury` (sin sub-namespace
`PropertyTax`) mantienen un prefijo explícito donde sea necesario para no ser
ambiguos:

- `Property`;
- `PropertyRecord`;
- `PropertyOwner`;
- `PropertyType`;
- `Statute` (`Treasury\PropertyTax\Statute`);
- `Concept`;
- `ConceptRate`;
- `ConceptRateFilter`;
- `ConceptCap`;
- `EconomicDestination`;
- `IncentiveDiscount`;
- `InterestDiscount`;
- `InterestRate` (`Treasury\InterestRate`, no bajo `PropertyTax`);
- `FiscalUnit`;
- `FiscalUnitRange`;
- `FiscalUnitValue`;
- `Assessment`;
- `AssessmentDetail`;
- `Invoice`;
- `AccountStatement`;
- `ClearanceCertificate`;
- `Forgiveness` (prescripción);
- `Exemption` (exoneración y exento, diferenciados por `ExemptionKind`);
- `Agreement`, `AgreementInstallment`, `AgreementPayment`;
- `AuthorizedInvoice`;
- `PaymentReceipt`;
- `PersuasiveInvoice`, `PersuasiveInvoiceGeneration`;
- `ElectronicPayment` (`Treasury\ElectronicPayment`, no bajo `PropertyTax`);
- `ElectronicPaymentSetting`;
- `PropertyDataImportResult`;
- `PropertyDataImportResultDetail`.

Los tipos TypeScript del frontend son una excepción parcial — mantienen el
prefijo `PropertyTax` incluso para estos modelos backend calificados por
namespace (ej. `resources/js/office/types/treasury/PropertyTaxAssessment.ts`
refleja el modelo backend `Assessment`), ya que la carpeta de tipos del
frontend no está namespaced de la misma forma. No inferir el nombre de la
clase backend a partir del nombre del tipo frontend, ni viceversa.

Las clases que no son modelos mantienen el prefijo sin importar el namespace
cuando nombran un flujo de trabajo a nivel de dominio en lugar de un
documento/configuración: servicios (`PropertyTaxCalculationService`,
`PropertyTaxDocumentGenerationService`, `PropertyTaxDueDateResolver`,
`PropertyTaxBarcodeService`), el calculador de nivel superior
(`PropertyTaxCalculator`, distinto de los sin prefijo
`FiscalYearAssessmentCalculator`/`AssessmentDetailCalculator` que compone), y
los enums (`RateSettingType`, `ConceptRateFilterType`, `ConceptCapType` —
estos también van sin prefijo, siguiendo la convención de los modelos, no la
de los servicios).

`PropertyTaxPaymentTransaction` y `PropertyTaxEconomicDestinationCode` fueron
retirados durante el refactor de impuesto predial. Usar `ElectronicPayment`
para las nuevas transacciones de pago, y los datos de código de destino
económico ahora están plegados dentro de `EconomicDestination`.

Evitar nombres genéricos sobrecargados:

- `Record` sin contexto;
- `Detail` sin contexto del padre;
- `Document` cuando el documento tiene un tipo de dominio conocido;
- `Process` como nombre de modelo;
- `Data` como sufijo de modelo salvo que realmente almacene datos
  importados/en bruto.

## Nombres de Clase

Seguir las convenciones de Laravel:

- **Modelos:** sustantivo singular → `Assessment` (`Treasury\PropertyTax\Assessment`)
- **Controladores:** terminan en `Controller` → `PropertyController`
- **Jobs:** imperativo o nombre de proceso/evento → hoy existe
  `GenerateFacturaMasiva`, pero los jobs nuevos deben preferir nombres de
  dominio en inglés cuando sea práctico
- **Servicios:** nombre del flujo de trabajo → `PropertyTaxCalculationService`
- **Calculadores:** nivel que calculan → `PropertyTaxCalculator`,
  `FiscalYearAssessmentCalculator`, `AssessmentDetailCalculator`
- **Policies:** terminan en `Policy`
- **Form Requests:** describen la acción → `StoreTenantRequest`,
  `UpdateTenantRequest`
- **Enums:** describen el conjunto de valores → `RateSettingType`,
  `ConceptRateFilterType`, `ConceptCapType` (sin prefijo, igual que la
  convención de modelos anterior)

Para código nuevo, mantener el namespace alineado con la ruta:

```php
// Correcto
namespace App\Office\Services\Treasury;

// Incorrecto
namespace App\Http\Controllers\Tesoreria;
```

## Nombres de Ruta

Los nombres de ruta deben indicar portal, módulo y recurso.

Patrones preferidos:

```
admin.tenants.index
office.treasury.properties.index
office.treasury.properties.show
office.treasury.property_tax_settings.interest_rates.index
counter.property-tax.index
counter.property-tax.show
```

Usar nombres de recurso en plural donde el routing de recursos de Laravel los
espera. Usar snake_case para grupos de ruta internos (`property_tax`,
`account_statements`). No mezclar español e inglés en el mismo nombre de ruta
nuevo salvo que se esté preservando intencionalmente una URL pública.

## Nomenclatura de Base de Datos

Para tablas 0.2 nuevas, preferir nombres en plural en inglés:

```
properties
property_records
property_owners
property_tax_assessments
property_tax_assessment_details
property_tax_rate_settings
```

Columnas deben ser explícitas:

```
fiscal_year
appraisal_value
registration_number
cadastral_code
economic_destination_code_id
days_of_delay
```

Evitar nombres viejos ambiguos en tablas nuevas: `valor`, `vigencia`, `codigo`,
`documento`, `nombre`. Usar solo cuando el nombre legal o de fuente de datos lo
requiera, y considerar un transformer o columna traducida.

## Nombres de Frontend

Archivos de páginas Vue siguen convenciones de recursos de Inertia:

```
Index.vue  Create.vue  Edit.vue  Show.vue
```

Componentes reutilizables nombrados según su rol en la UI o dominio:

```
Table.vue  ActionButtons.vue  AssessmentDetail.vue
```

Tipos TypeScript deben reflejar los nombres de dominio del backend:

```
Property.ts  PropertyRecord.ts  PropertyTaxAssessment.ts  Tenant.ts
```

No importar desde otro portal:

- Counter no importa de Office;
- Office no importa de Counter;
- Admin no importa de Counter ni de Office;
- las tres pueden importar de Shared cuando el código es neutral.

## Regla de Nombres Legacy

Al tocar código viejo, no renombrarlo todo solo porque el archivo está abierto.
Renombrar como parte de un límite de migración intencional.

**Aceptable:**
- mantener un controlador legacy temporalmente mientras su ruta/página siga
  siendo legacy, y eliminarlo cuando exista el reemplazo 0.2 (como se hizo con
  `PrescripcionController` una vez `Forgiveness` saldó sus vigencias).

**No aceptable:**
- crear una feature 0.2 nueva bajo una carpeta legacy en español porque esa
  carpeta ya existe;
- agregar un servicio nuevo en inglés que retorne arrays con la forma de
  `Liquidacion::toArray()` salvo que la compatibilidad lo requiera.

## Español en la UI

El código interno puede usar inglés mientras la interfaz permanece en español.
Muchas etiquetas públicas y del funcionario son naturalmente en español porque
los usuarios y el dominio legal son hispanohablantes.

```
Código interno:   ClearanceCertificate
Texto en UI:      Paz y Salvo

Código interno:   Assessment
Texto en UI:      Liquidación (si es lo que los usuarios esperan)
```

No forzar inglés literal en la UI de cara al usuario en español.

## Cuándo Mantener Nombres en Español

Mantener nombres en español solo cuando:

- el nombre es un documento legal mostrado directamente a los usuarios;
- el nombre es parte de un esquema de proveedor externo;
- el nombre es parte de una tabla/columna legacy no migrada;
- el significado del dominio sería menos claro en inglés porque la ley usa un
  término fijo en español.

En esos casos, aislar el término en español en la frontera. Convertir al modelo
de dominio en inglés tan pronto como sea posible después del import o antes de
renderizar UI 0.2 nueva.
