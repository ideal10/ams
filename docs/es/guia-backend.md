# Guía de Backend

El código de backend de AMS es Laravel 13 sobre PHP 8.5 o superior (las imágenes y CI usan 8.6). La estructura 0.2 usa
namespaces por portal para mantener separados el comportamiento de la
plataforma (Admin), el de los funcionarios tenant (portal Office) y el de la
ciudadanía (portal Counter).

## Reglas de Directorios de Backend

Usar estas rutas para código de backend nuevo:

| Área | Ruta |
| --- | --- |
| Controladores Admin | `app/Http/Controllers` |
| Middleware Admin | `app/Http/Middleware` |
| Requests Admin | `app/Http/Requests` |
| Modelos Admin / centrales | `app/Models` |
| Controladores Office | `app/Office/Http/Controllers` |
| Middleware Office | `app/Office/Http/Middleware` |
| Requests Office | `app/Office/Http/Requests` |
| Modelos Office | `app/Office/Models` |
| Jobs Office | `app/Office/Jobs` |
| Servicios Office | `app/Office/Services` |
| Controladores Counter | `app/Counter/Http/Controllers` |
| Middleware Counter | `app/Counter/Http/Middleware` |
| Modelos Counter | `app/Counter/Models` |
| Servicios Counter | `app/Counter/Services` |
| Middleware Laravel compartido | `app/Http/Middleware` |
| Providers compartidos | `app/Providers` |
| Traits transversales | `app/Traits` |
| Enums transversales | `app/Enums` |

El código de Admin vive en el nivel superior (`App\Models`,
`App\Http\Controllers`, `App\Http\Requests`, `App\Http\Middleware`); ya no
existe `app/Admin`. No agregar código nuevo de Office o Counter a
`app/Http/Controllers` de nivel superior: ese espacio es de Admin y de los
controladores base realmente compartidos.

## Controladores

Los controladores deben ser objetos delgados de flujo de request.

Pueden:

- recibir route model bindings;
- autorizar el acceso;
- invocar form requests o validación inline para filtros de lectura pequeños;
- invocar servicios;
- componer props de Inertia;
- redirigir con mensajes flash;
- retornar JSON para endpoints de API pequeños.

No deben:

- contener lógica de fórmulas del impuesto predial;
- contener detalles del protocolo de proveedores de pago externos más allá de
  la orquestación;
- ejecutar importaciones grandes directamente;
- exponer payloads de modelos de Office a páginas de Counter sin transformación;
- duplicar cálculos que ya proveen los servicios.

Usar constantes para los prefijos repetidos de Inertia y de rutas donde el
código local existente ya lo hace:

```php
protected const INERTIA_PREFIX = 'treasury/properties';
protected const ROUTE_PREFIX = 'office.treasury.properties';
```

Algunos controladores actuales todavía usan prefijos de ruta `org.*`. Tratar
esto como transicional y evitar expandirlo a menos que el área circundante
todavía dependa de ello.

## Requests y Validación

Usar clases form request para flujos de creación/actualización con
validación no trivial.

La validación inline es aceptable para:

- parámetros de filtro pequeños;
- lecturas exclusivas de prototipo;
- endpoints temporales simples.

Para escrituras de funcionarios tenant, ubicar los requests bajo el namespace
de Office (`app/Office/Http/Requests`) una vez que esa área tenga carpetas de
requests. Si falta una
carpeta, crearla en lugar de ubicar requests nuevos en rutas 0.1 antiguas de
nivel superior.

La validación debe usar nombres de negocio, no nombres legacy crudos, a
menos que el request sea un adaptador para entrada legacy.

## Modelos

Los modelos deben representar conceptos de dominio persistidos.

Buenas responsabilidades de un modelo:

- relaciones;
- casts;
- campos fillable/guarded;
- scopes locales;
- accessors para datos derivados livianos;
- métodos helper específicos del modelo que no orquestan flujos de trabajo
  completos.

Evitar ubicar esto en los modelos:

- pipelines de cálculo grandes;
- integraciones con proveedores;
- parseo de importaciones;
- shaping de respuesta específico de ruta;
- lógica de redacción pública.

Usar servicios para eso.

## Tipos de Columna de Esquema

Al agregar migraciones nuevas o revisar cambios de migración de esquema,
preferir tipos de columna consistentes para formas de datos recurrentes:

| Forma de dato | Tipo recomendado |
| --- | --- |
| números enteros estándar | `int` |
| números enteros pequeños | `smallint` |
| números enteros grandes e IDs de Laravel | `bigint` |
| valores numéricos aproximados no financieros | `double` |
| porcentajes | `decimal`/`numeric(8,2)` |
| valores exactos no monetarios pequeños a medianos | `decimal`/`numeric(11,2)` |
| valores monetarios grandes | `decimal`/`numeric(29,2)` |
| texto corto variable | `varchar` |
| texto largo | `text` |
| fecha sin hora | `date` |
| timestamp o fecha con hora | `datetime` |

Usar tipos decimal/numeric exactos para dinero, tasas de impuestos,
descuentos y otros valores financieros. No usar tipos de punto flotante para
moneda persistida.

## Instantes y Días Calendario

Los instantes se guardan y comparan en UTC (`app.timezone`). El día calendario
es el de la entidad (`app.user_timezone`, America/Bogota): desde las 19:00 de
allí ya es el día siguiente en UTC. `App\Office\Support\LocalDate` es el único
lugar que convierte:

- `LocalDate::today()` y `LocalDate::of($instant)` dan el día como `Y-m-d`;
- `LocalDate::at($instant)` sirve para leer su año, mes o día (`at()` es ahora);
- `startOfDay()`, `endOfDay()` y `range()` dan los límites de un día para consultas;
- `parse()` lee una fecha u hora escrita por una persona;
- los PDF imprimen con `App\Services\Pdf\DocumentDate` y las páginas de Office
  con `office/formatting/dates.ts`.

No usar `now()->year`, `today()`, `whereDate()` ni `toDateString()` de un
instante para una decisión de negocio. Un valor que ya es un día calendario
(una columna `date`, un día recibido de Financiero) no se convierte; las
columnas `date` usan el cast `date:Y-m-d` para llegar al navegador como ese
día. Ese cast, a diferencia de `date` solo, guarda lo que recibe, y la base de
datos deja como `0000-00-00` lo que no puede leer: esas columnas se escriben
como `Y-m-d`. Este código se prueba a las 23:30 de Bogotá, en un día corriente
y un 31 de diciembre.

## Scopes y Traits

El proyecto tiene traits transversales útiles:

- `InYearScope`;
- `InYearRangeScope`;
- `InMonthScope`;
- `InMonthRangeScope`;
- `TrashedAttribute`;
- `HasEnumMaps`;
- `HandlesSoftDeletes` donde aplique.

Preferir estos en lugar de repetir lógica común de queries de rango de
fechas y soft-delete.

Si un scope es específico del dominio, mantenerlo en el modelo.

Ejemplo:

- `PropertyRecord::latest()` ordena por año fiscal y momento de creación.
  Eso pertenece a `PropertyRecord`.

## Servicios

Los servicios son el lugar preferido para flujos de trabajo de negocio
reutilizables.

Ejemplos actuales:

- `PropertyTaxCalculationService`;
- `PropertyTaxCalculationContextResolver`;
- `PropertyTaxDocumentGenerationService`;
- `ElectronicPaymentService` (con las implementaciones de proveedor
  `WompiElectronicPaymentService` y `EcollectElectronicPaymentService`);
- `FinancieroPostingRecorder` (todo lo que AMS le debe a Financiero, como filas que envía `ProcessFinancieroPosting`; ver `puente-financiero.md`);
- `FinancieroPropertyTaxLiquidation` (arma la copia transitoria de una factura en `tesoliquidapredial*` de Financiero; ver `puente-financiero.md`);
- `FinancieroPayroll` y los demás lectores de `Services/Financiero` (el único lugar que puede llamar a Financiero; `BridgeBoundaryTest` lo revisa).

Usar un servicio cuando:

- la lógica tiene múltiples pasos;
- la lógica es usada por más de un controlador/job;
- la lógica necesita tests directos;
- la lógica combina modelos y estado externo;
- la lógica haría difícil de leer un controlador.

Estilo de servicio:

- inyectar colaboradores en el constructor;
- exponer una API de flujo de trabajo pequeña como `calculate()` o
  `calculateAndPersist()`;
- mantener la persistencia explícita;
- evitar leer la entrada del request directamente.

Patrón de ejemplo:

```php
$assessments = $propertyTaxCalculationService->calculateAndPersist($property);
```

Los objetos exclusivamente de cálculo pertenecen fuera de `Services`. Los
calculadores del impuesto predial viven bajo
`app/Office/Calculators/Treasury/PropertyTax` y reciben objetos de contexto
explícitos en lugar de cargar modelos o almacenar estado de flujo de
trabajo.

## Jobs

Usar jobs para trabajo tenant de larga duración:

- importaciones;
- generación masiva de facturas;
- generación de cuentas grande;
- transferencias desde sistemas legacy;
- jobs de recálculo.

Ubicar los jobs tenant nuevos bajo `app/Office/Jobs/<Module>`.

Los jobs deben ser tenant-safe. Verificar si el job se despacha desde una
ruta tenant, una ruta central, el scheduler o un comando. Si puede
ejecutarse fuera de un tenancy inicializado, debe inicializar el tenant
explícitamente o aceptar contexto tenant.

## Policies

Las policies viven cerca de los modelos que protegen, especialmente dentro
de las rutas de módulos tenant.

Las policies legacy de Treasury con nombres en español (`DescuentoPolicy`,
`EstatutoPolicy`, `PredioEstratoPolicy`, etc.) se eliminaron durante el
refactor del impuesto predial. Treasury actualmente no tiene clases de
policy activas; agregar policies con nombres en inglés junto al modelo
`PropertyTax\*` correspondiente cuando se reintroduzca el control de acceso.

No depender únicamente de la visibilidad del frontend para los permisos.
Las rutas de funcionarios deben autorizar las acciones de escritura del
lado del servidor.

## Excepciones y Mensajes Flash

- usar redirects con payloads flash explícitos cuando la falla es esperada
  y accionable por el usuario;
- usar excepciones de dominio específicas para la lógica de servicio nueva
  cuando sea posible;
- evitar lanzar `RuntimeException` genéricas para fallas de validación
  visibles al usuario;
- mantener los detalles crudos de las excepciones fuera de las respuestas
  de Counter.

Props flash de Inertia compartidas (con namespace por portal — ver
`./arquitectura.md`):

- `flash.error`;
- `flash.warning`;
- `flash.success`;
- `flash.info`.

Establecer el flash usando el prefijo del portal:
`session()->flash('office.success', '...')`.

## Procesamiento de Pagos

El procesamiento de pagos se está consolidando bajo servicios explícitos de
pago electrónico. Tratar el código de proveedor como código de frontera de
integración.

Puntos de entrada de dominio:

- `ElectronicPayment` (transacción persistida del lado tenant);
- `App\Office\Models\Treasury\ElectronicPaymentSetting` (configuración por
  proveedor, en la base de datos del tenant);
- `App\Office\Services\Treasury\ElectronicPaymentService` (flujo de
  trabajo compartido);
- `WompiElectronicPaymentService` y `EcollectElectronicPaymentService`
  (implementaciones específicas de proveedor).

Reglas específicas de proveedor:

- aislar las firmas de proveedor, las formas de payload de webhook y los
  datos de redirect dentro del servicio de proveedor;
- persistir el estado de la transacción a través del modelo
  `ElectronicPayment`;
- validar la autenticidad del webhook antes de mutar el estado de pagado;
- hacer explícita la idempotencia;
- mantener las credenciales de proveedor en `ElectronicPaymentSetting`
  (Admin la gestiona dentro del tenant), nunca en páginas Vue.

Las clases de pago antiguas como `PropertyTaxPaymentTransaction` se
eliminaron. No reintroducirlas en código nuevo. Nuvei ya no está conectado a
través de los servicios nuevos; si regresa, debe entregarse como otra
implementación de `ElectronicPaymentService`.

## Generación de PDF

Las plantillas de PDF viven en `resources/views/pdf`.

Reglas:

- mantener las plantillas de PDF enfocadas en presentación;
- preparar los datos en controladores/servicios;
- evitar queries de base de datos dentro de las vistas PDF;
- usar nombres de dominio explícitos en las plantillas nuevas;
- preservar las etiquetas legales en español donde se requiera.

## Comandos

Los comandos pertenecen a `app/Console/Commands`.

Crear o mantener comandos cuando:

- una operación es iniciada por un desarrollador/administrador;
- una migración de datos legacy necesita ejecución repetible;
- una migración puntual es suficientemente riesgosa como para requerir code
  review y repetibilidad.

No usar comandos como la única implementación de flujos de trabajo de
producción que deberían dispararse desde la app. Extraer la lógica
compartida a servicios/jobs e invocarlos desde el comando.

## Agregar una Nueva Feature de Backend

1. Elegir el dueño: Admin, Office o Counter.
2. Agregar la ruta en el archivo de rutas correcto.
3. Agregar el controlador en el namespace correcto.
4. Agregar clases request si hay escrituras.
5. Agregar o reutilizar modelos.
6. Agregar un servicio si hay lógica de flujo de trabajo o cálculo.
7. Agregar policies para las acciones protegidas de los modelos.
8. Agregar tests a nivel de servicio o de feature.
9. Agregar/actualizar la página de frontend y los types si la feature tiene
   UI.
10. Documentar patrones nuevos si esta feature establece uno.
