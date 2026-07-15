# Nomenclatura y Lenguaje

AMS 0.2 usa los nombres como herramienta arquitectural. El codebase 0.1 mezclaba
términos de negocio en español, convenciones del framework en inglés y ubicaciones
genéricas de Laravel. El refactor mueve intencionalmente el código nuevo hacia
nombres de dominio en inglés y namespaces específicos por subapp.

## Nombre del Producto

Usar `AMS` como nombre del producto.

Forma expandida: **Accounting Management System**.

Nombre histórico: Financiero AMS. Usar el nombre histórico solo al referirse a
código viejo, configuración legacy, nombres de servicios viejos o artefactos de
despliegue/base de datos que aún contengan esa palabra.

## Nombres de Subapp

Usar exactamente:

- `Admin`
- `Private`
- `Public`
- `Shared` (solo para código frontend compartido)

No usar:

- `Central` como namespace de código nuevo en Admin;
- `Organization` como nombre primario en Private;
- `Financiero` como namespace del funcionario;
- `Tenant` como nombre de subapp visible al usuario.

`Tenant` sigue siendo un concepto de infraestructura/dominio para organizaciones
gestionadas por el sistema central.

## Nombres de Módulo

Usar `Treasury` para el módulo de tesorería. El nombre viejo era `Tesoreria`.
Clases, rutas y componentes nuevos deben usar `Treasury`.

Usar `HumanResources` para el módulo de recursos humanos refactorizado. El
nombre `GestionHumana` puede permanecer en código no migrado.

## Nombres de Dominio

Los nombres de dominio 0.2 deben ser explícitos.

### Tabla de Migración de Nombres (0.1 → 0.2)

| Nombre 0.1 | Nombre 0.2 |
|---|---|
| Financiero | AMS, Accounting Management System |
| Tesoreria | Treasury |
| Predio | Property |
| PredioInformacion / Avaluo | PropertyRecord |
| PredioPropietario | PropertyOwner |
| PredioTipo | PropertyType |
| HistorialPredio | PropertyRecord o concepto de historial explícito |
| Estatuto | PropertyTaxStatute |
| Interes (tasa) | InterestRate |
| Descuento (incentivo) | PropertyTaxIncentiveDiscount |
| Descuento (interés) | PropertyTaxInterestDiscount |
| DestinoEconomico | PropertyTaxEconomicDestination |
| RangoAvaluo | CurrencyUnitRange o configuración de filtro |
| UnidadMonetaria | CurrencyUnit / FiscalUnit |
| VigenciaUnidadMonetaria | CurrencyUnitValue / FiscalUnitValue |
| FacturaPredial | PropertyTaxInvoice / Invoice |
| EstadoCuenta | PropertyTaxAccountStatement / AccountStatement |
| PazYSalvo | PropertyTaxClearanceCertificate |
| Prescripcion | PropertyTaxForgiveness |
| Liquidacion | PropertyTaxAssessment o resultado del calculador |
| FacturaMasiva | MassInvoiceGeneration |
| CarteraPredial | MassAccountStatementGeneration |

No renombrar mecánicamente si el concepto viejo tenía múltiples
responsabilidades. Dividirlo en conceptos 0.2 explícitos.

## Nombres de Clase

Seguir las convenciones de Laravel:

- **Modelos:** sustantivo singular → `PropertyTaxAssessment`
- **Controladores:** terminan en `Controller` → `PropertyController`
- **Jobs:** imperativo o nombre de proceso → `GenerateMassInvoice`
- **Servicios:** nombre del flujo de trabajo → `PropertyTaxCalculationService`
- **Calculadores:** nivel que calculan → `FiscalYearAssessmentCalculator`
- **Policies:** terminan en `Policy`
- **Form Requests:** describen la acción → `StoreTenantRequest`
- **Enums:** describen el conjunto de valores → `PropertyTaxRateSettingType`

Para código nuevo, mantener el namespace alineado con la ruta:

```php
// Correcto
namespace App\Private\Services\Treasury;

// Incorrecto
namespace App\Http\Controllers\Tesoreria;
```

## Nombres de Ruta

Los nombres de ruta deben indicar subapp, módulo y recurso.

Patrones preferidos:

```
admin.tenants.index
private.treasury.properties.index
private.treasury.properties.show
private.treasury.property_tax_settings.interest_rates.index
public.property-tax.index
public.property-tax.show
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

No importar desde otra subapp:

- Public no importa de Private;
- Private no importa de Public;
- Admin no importa de Public ni de Private;
- las tres pueden importar de Shared cuando el código es neutral.

## Regla de Nombres Legacy

Al tocar código viejo, no renombrarlo todo solo porque el archivo está abierto.
Renombrar como parte de un límite de migración intencional.

**Aceptable:**
- mantener `PrescripcionController` temporalmente si la ruta/página aún es legacy;
- agregar un servicio nuevo `PropertyTaxForgiveness` al migrar el comportamiento.

**No aceptable:**
- crear una feature 0.2 nueva bajo `Prescripcions` porque esa carpeta ya existe;
- agregar un servicio nuevo en inglés que retorne arrays con la forma de
  `Liquidacion::toArray()` salvo que la compatibilidad lo requiera.

## Español en la UI

El código interno puede usar inglés mientras la interfaz permanece en español.
Muchas etiquetas públicas y del funcionario son naturalmente en español porque
los usuarios y el dominio legal son hispanohablantes.

```
Código interno:   PropertyTaxClearanceCertificate
Texto en UI:      Paz y Salvo

Código interno:   PropertyTaxAssessment
Texto en UI:      Liquidación

Código interno:   FiscalUnit
Texto en UI:      Unidad Monetaria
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
