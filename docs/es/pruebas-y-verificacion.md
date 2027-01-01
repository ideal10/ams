# Pruebas y Verificación

La rama 0.2 actualmente tiene directorios de pruebas para Admin, Office y
Counter, pero la cobertura de pruebas está incompleta porque el refactor sigue
en progreso. El trabajo nuevo debe mejorar la cobertura alrededor del
comportamiento modificado en lugar de esperar a una revisión completa de
pruebas.

## Estructura de Pruebas

Ubicación objetivo de las pruebas:

- `tests/Admin/Feature`;
- `tests/Admin/Unit`;
- `tests/Office/Feature`;
- `tests/Office/Unit`;
- `tests/Counter/Feature`;
- `tests/Counter/Unit`.

Usar `tests/TenantTestCase.php` cuando una prueba necesite contexto tenant.
Esta es la única clase base tenant-aware; la antigua `TestTenantCase` fue
eliminada y todas las pruebas unitarias de Office ahora extienden
`TenantTestCase` en lugar de la `TestCase` plana.

## AMS y Financiero juntos

`just test-bridge` ejecuta `tests/Bridge`: AMS y el Financiero real, sobre bases de datos
desechables. No es parte de `just test-all`; ejecútelas después de cambiar lo que cruza
[el puente](./puente-financiero.md#pruebas).

## Qué Probar Primero

Priorizar pruebas alrededor de:

- cálculo del impuesto predial;
- reglas de aplicabilidad de fecha y mes;
- interacciones entre intereses y descuentos;
- exposición de datos públicos;
- acceso a rutas tenant (incluido el 404 de `EnsurePortalIsEnabled` cuando
  la entidad está inactiva o el portal está apagado);
- idempotencia y validación de firma del webhook de pagos;
- mapeo de importación/migración;
- aprovisionamiento de tenants y comportamiento de dominios.

Prioridad más baja:

- páginas Vue simples de solo visualización;
- layout puro de Bootstrap;
- páginas CRUD índice triviales sin lógica de negocio.

## Pruebas de Calculadoras

Las calculadoras del impuesto predial y la orquestación de cálculo deben tener
pruebas unitarias o de integración directas.

Los casos de prueba deben cubrir:

- ningún statute aplicable;
- un statute aplicable;
- descuento de incentivo del año fiscal actual;
- ningún descuento de incentivo del año fiscal anterior;
- año y mes de inicio de intereses;
- tasa de interés faltante;
- filtros de tasa aplicables y no aplicables;
- tipo de rate setting duplicado;
- rate settings padre;
- comportamiento de valor mínimo;
- comportamiento de descuento de intereses;
- cálculo determinístico a partir de objetos `CalculationContext` explícitos;
- persistencia del assessment y sus detalles.

No depender únicamente de pruebas de controlador para la corrección del
cálculo.

## Aislamiento de pruebas con tenant

`TenantTestCase` aprovisiona una base de datos tenant por proceso de pruebas
(la primera prueba que la necesita) y, después de cada prueba, trunca las
tablas en las que escribió y restaura las filas que siembran las migraciones
del tenant (catálogo de permisos, roles por defecto). Cada worker en paralelo
tiene su propia base central (`DatabaseTruncation`) y su propia base tenant,
que se elimina al terminar el proceso.

Consecuencias al escribir pruebas:

- no depender de que las tablas se eliminen o alteren entre pruebas: una prueba
  que elimina una tabla del tenant se detecta y la base se reaprovisiona para
  la siguiente prueba, lo cual es lento;
- una prueba que elimina el tenant también se detecta y la siguiente recibe
  una base tenant nueva;
- no agregar `RefreshDatabase` a una subclase de `TenantTestCase`.

## Pruebas de Tenant

Las pruebas de tenant deben verificar que la base de datos tenant esté activa
antes de consultar modelos tenant.

Para pruebas de rutas:

- usar un dominio/subdominio tenant que dispare el middleware de tenancy;
- crear datos tenant en el contexto tenant;
- evitar usar accidentalmente factories de conexión central para modelos
  tenant.

Para pruebas de Admin:

- verificar que las rutas centrales no requieran inicialización tenant;
- verificar que los cambios de gestión de tenants modifiquen correctamente
  los datos y dominios centrales.

## Pruebas de Datos Públicos

Las pruebas de Counter deben verificar tanto el comportamiento como la ausencia de
datos sensibles.

Ejemplos:

- la búsqueda de predios retorna los campos públicos esperados;
- el detalle del predio no expone credenciales tenant;
- los datos del propietario están censurados o limitados según lo previsto;
- los registros soft-deleted/internos no se exponen salvo que se requiera
  explícitamente.

## Pruebas de Pagos

Las pruebas de proveedores de pago deben cubrir:

- creación de la transacción;
- cálculo del monto esperado;
- forma del payload del proveedor;
- ruta de redirección;
- verificación de firma del webhook;
- webhooks repetidos idempotentes;
- estados fallidos/rechazados;
- configuración de proveedor específica por tenant.

Las pruebas de proveedor no deben requerir llamadas de red en vivo. Usar
payloads falsos y clientes de proveedor mockeados cuando sea necesario.

El punto de entrada actual para las pruebas de electronic-payment es
`tests/Office/Unit/ElectronicPaymentServiceTest.php`. Agregar nuevos
comportamientos de proveedor ahí o en un archivo hermano bajo
`tests/Office/Unit` en lugar de en una prueba de controlador.

## Pruebas de Generación de Documentos

La generación de documentos del impuesto predial tiene cobertura dedicada en
`tests/Office/Unit/PropertyTaxDocumentGenerationTest.php`. Actualizarla o
extenderla al cambiar `PropertyTaxDocumentGenerationService` o al agregar un
nuevo tipo de documento tributario.

## Pruebas de Importación

Las pruebas de importación deben cubrir:

- mapeo de filas válidas;
- reporte de filas inválidas;
- manejo de duplicados;
- comportamiento de rollback o falla parcial;
- conversión de campos legacy a los nuevos nombres;
- resúmenes de resultado de importación.

## Verificación de Frontend

Para cambios de frontend:

- ejecutar `npm run build` antes de mergear cuando cambien assets o tipos;
- revisar manualmente la página Inertia relevante en el portal correcto;
- verificar que los nombres de ruta resuelvan a través de Ziggy;
- verificar que el texto y las columnas de tabla encajen con la UI en español
  esperada;
- verificar que las páginas de Counter no muestren controles de staff/admin.

## Comandos de Verificación de Backend

Comandos útiles:

```bash
php artisan test --compact --parallel
```

La suite completa corre en pocos minutos en paralelo; en serie tarda horas
porque la mayoría de las pruebas necesitan un tenant. Ejecutar un archivo o
filtro individual en serie.

```bash
php artisan test --compact tests/Office/Unit/ElectronicPaymentServiceTest.php
```

```bash
php artisan test --compact --filter=PropertyTaxDocumentGenerationTest
```

```bash
./vendor/bin/pint
```

```bash
composer dump-autoload
```

```bash
npm run build
```

Ejecutar localmente el conjunto más pequeño que tenga sentido. Si un comando
no puede ejecutarse porque el entorno local carece de un servicio, documentar
eso en el PR o en la entrega final.

## Lista de Verificación Manual

Para una feature migrada:

1. Visitar la URL correcta del portal.
2. Confirmar que la ruta usa el grupo de middleware correcto.
3. Confirmar que la página usa el layout correcto.
4. Confirmar que los route helpers resuelven.
5. Confirmar que los datos provienen de la conexión de base de datos correcta.
6. Confirmar que los flujos de crear/actualizar/eliminar muestran flash
   messages correctamente.
7. Confirmar que las páginas de Counter no exponen campos exclusivos de Office.
8. Confirmar que el estado soft-deleted se comporta según lo esperado.
9. Confirmar que ninguna página `pages_` antigua siga siendo referenciada
   accidentalmente.
10. Confirmar que las pruebas o notas manuales cubran el comportamiento de
    riesgo.
