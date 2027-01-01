# Puente Financiero

Esta es la guía de la feature para el puente HTTP AMS↔financiero: qué es, cómo
está construido cada lado, y cómo extenderlo. Para el estado puntual (qué está
hecho, qué falta) ver `estado-actual.md` ("Financiero Bridge" bajo Office) y
`brechas.md` §6/§7 — este archivo documenta el patrón, esos archivos rastrean
el progreso respecto a él.

## Qué Reemplaza

financiero es el predecesor legacy de esta app (PHP, sin framework, vive en su
propio repo `ams/financiero`). Bajo v0.1, financiero y AMS compartían datos
accediendo directamente a las bases de datos MySQL de cada uno
(`Tenant::legacyDatabase()` del lado de AMS). Ese acoplamiento se está
reemplazando, dominio por dominio, por APIs HTTP autenticadas — cada lado es
dueño de su propia base de datos y el otro la llama por red. Ver
`docs/superpowers/plans/2026-07-14-financiero-ams-bridge-refactor.md` para el
razonamiento de diseño original.

Existen dos direcciones independientes, cada una con su propia autenticación:

1. **financiero → AMS** (la dirección principal hasta ahora): financiero llama
   a la API JSON `/office/api/financiero/*` de AMS para datos de impuesto
   predial y nómina que ahora viven en AMS.
2. **AMS → financiero**: AMS llama a un pequeño conjunto de endpoints que
   financiero todavía expone, para datos que aún no se han migrado
   (`FinancieroCashReceipt`, `FinancieroBankAccounts`) y para
   registrar comprobantes contables en él (`FinancieroForgivenessVoucher`,
   `FinancieroElectronicPaymentVoucher`).

También existe un **flujo de embed**: financiero renderiza páginas de AMS
dentro de un iframe para que el personal no necesite dos UIs separadas
durante la migración.

## Lado AMS (este repo)

### Autenticación

- Guard `financiero_service` (`config/auth.php`), respaldado por
  `App\Models\FinancieroServicePrincipal` — un modelo del esquema
  **central**, una fila por tenant, usando `HasApiTokens` de Sanctum. Los
  tokens llevan abilities delimitadas: `property-tax:read`,
  `property-tax:write`, `payroll:read`, `payroll:write`, `embed-login:write`.
  Un principal solo funciona en el host del tenant para el que fue acuñado
  (`EnsureFinancieroPrincipalBelongsToTenant`).
- Cada acción de controlador del bridge verifica su ability explícitamente,
  p. ej. `$request->user()->tokenCan('property-tax:read') || abort(403);` —
  el guard por sí solo no implica una ability.

### Rutas y controladores

- Todas las rutas viven en `routes/office/api.php`, bajo
  `Route::name('financiero.')->prefix('financiero')->middleware(['auth:financiero_service', EnsureFinancieroPrincipalBelongsToTenant::class, SerializeMoneyAsWholeUnits::class, 'throttle:financiero-api'])`
  (nombres de ruta `office.api.financiero.*`).
- Los controladores viven bajo
  `app/Office/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`,
  una clase por recurso (`PropertySearchController`,
  `AccountStatementController`, `AgreementController`, etc. — ver
  `routes/office/api.php` para la lista completa actual).
- Patrón para un endpoint de lectura típico (`PropertyOwnerController::index()`):
  1. verificar la ability del token;
  2. `$request->validate([...])`;
  3. consultar mediante modelos/scopes Eloquent normales — sin capa de
     persistencia específica del bridge, son controladores de recursos
     Laravel comunes;
  4. `response()->json(...)` (arrays/colecciones planas, no API Resources, es
     la convención aquí — seguir los controladores existentes en lugar de
     introducir clases `JsonResource` para esta superficie salvo que se
     solicite).
- Rate limiting: `throttle:financiero-api` en todo el grupo de rutas.

### Agregar un nuevo endpoint orientado a financiero

1. Agregar la ruta bajo el grupo `financiero.` existente en
   `routes/office/api.php`, dentro del prefijo `property-tax`/`payroll`
   correcto.
2. Agregar un controlador bajo
   `app/Office/Http/Controllers/Api/Financiero/{PropertyTax,HumanResources}/`.
   Verificar primero `tokenCan()` con la ability correcta (agregar una nueva
   cadena de ability solo si ninguna de las tres existentes encaja — eso es
   un cambio de configuración en los provider tokens de `config/auth.php`,
   coordinar con quien emite el token de financiero).
3. Escribir un feature test bajo `tests/Office/Feature/Api/Financiero/` — ver
   `tests/Office/Feature/PropertySearchControllerTest.php` para el patrón de
   autenticarse con un bearer token real de `FinancieroServicePrincipal` (no
   `Sanctum::actingAs()`), que fue lo que detectó un bug de autenticación
   real durante la auditoría del 2026-07-27 (`brechas.md` §9).
4. Agregar el método correspondiente al cliente del lado financiero (ver
   abajo) — la ruta de AMS es inútil para financiero hasta que algo en
   `ams/` la llame.
5. Actualizar `brechas.md` §6/§8 (o la tabla de cobertura de tests
   correspondiente) para que el seguimiento de estado se mantenga preciso —
   no dejar nuevos endpoints sin documentar allí.

### Dirección AMS → financiero

- `FinancieroApiClient` (cliente HTTP, no acceso directo a BD) es el
  equivalente del lado AMS para llamadas en la dirección contraria.
  Actualmente respalda la auditoría de las planillas (`/payroll-sheet-audit`),
  `FinancieroForgivenessVoucher` (`/forgiveness-vouchers`) y
  `FinancieroElectronicPaymentVoucher` (`/electronic-payment-voucher`) y
  `FinancieroPropertyTaxLiquidation` (`/property-tax-liquidations`, y
  `/property-tax-liquidation-state` en un Financiero anterior; un **espejo
  transitorio**, ver abajo) y
  `FinancieroIcaLiquidation` (`/ica-pending-liquidations`,
  `/ica-electronic-payment-voucher`; ver abajo).
  Seguir el mismo patrón de client-wrapper usado allí para cualquier nueva
  llamada AMS → financiero — no agregar un nuevo sitio de llamada a
  `Tenant::legacyDatabase()`; ese mecanismo se está eliminando gradualmente
  (ver `brechas.md` §6 para los sitios de llamada restantes que aún lo
  usan).

### Funcionalidades por tenant

El registro de tesorería llega apagado. Es una `TenantFeature` (Pennant, guardada en
la base central, por id de tenant), apagada hasta que un operador la enciende para un
tenant:

| Funcionalidad | Apagada (por defecto) | Encendida |
|---|---|---|
| `treasury-ledger` | No se escribe el registro; las pantallas de cuentas del contribuyente responden 404 y el acuerdo no muestra el progreso | Se escribe y se muestra el registro |

El puente no tiene interruptor: todas las entidades envían por el registro de abajo.
La versión de Financiero que tiene cada entidad no es una funcionalidad: AMS se la
pregunta (ver "Qué puede recibir cada Financiero").

- `php artisan tenants:feature` lista las funcionalidades de cada tenant;
  `php artisan tenants:feature treasury-ledger --tenant=<id> --on` (o `--off`)
  cambia una. Sin `--tenant` aplica a todos.
- `FEATURES_FORCE_OFF=treasury-ledger` apaga funcionalidades para todos los tenants,
  sin importar lo guardado.
- Encienda `treasury-ledger` y luego ejecute `treasury:backfill-agreement-ledger`. Los
  comandos de backfill y reparación del registro de tesorería omiten los tenants que lo
  tienen apagado.

### Qué puede recibir cada Financiero

`BridgeHealth` consulta `GET /api/health` y guarda la respuesta en la única fila de
`financiero_bridge_state` del tenant: el contrato que habla y sus `capabilities`.
Pregunta antes del primer mensaje, cada cinco minutos con el mantenimiento, y de inmediato
cuando una respuesta no encaja con lo que sabía. Una respuesta que no es un estado
conserva lo último conocido y anota el motivo (`check_error`).

- **Contrato 1**: responde todo con un mismo sobre (`ok`, `outcome`, `code`,
  `message`). Un mensaje solo está hecho con un 2xx, `ok: true` y uno de sus propios
  resultados. El prefijo de `code` dice qué hacer: `temporary.*` se reintenta,
  `config.*` detiene los mensajes de la entidad, `data.*` necesita al personal.
- **Contrato 0**: cualquier Financiero anterior al sobre. Se juzga por el código HTTP y
  por las claves que ya tenía, nunca por el texto de un error (`BridgeAnswer`).
- Lo que un Financiero anterior haría mal espera en `waiting` y sale solo cuando el
  estado informa la capacidad: la reversa de un pago electrónico
  (`electronic_reversal`) y todo comprobante que se registra otra vez después de una
  reversa (`booking_cycles`). También una línea de auditoría de planilla que quizás ya
  tenga, porque agrega una en cada llamada, y un mensaje cuyo endpoint no tiene.

El contrato son archivos de ejemplo, iguales en ambos repositorios
(`tests/Fixtures/FinancieroBridge/v1` aquí, `tests/Fixtures/AmsBridge/v1` allá). Cada
mensaje tiene una clase en `app/Office/Services/Financiero/Bridge/Messages`; las clases
de `Services/Financiero/Treasury` los arman y `FinancieroApiClient::send()` los envía
todos. Cambiar un ejemplo es cambiar ambas copias y el digest en ambas clases
`Contract`.

### Registro de contabilizaciones

Todo lo que AMS le debe a Financiero es una fila de
`financiero_postings` (`FinancieroPosting`), escrita en la misma transacción que
el pago o documento, de modo que un job perdido nunca la pierde. Reemplaza los
jobs `PostAgreementPaymentVoucher`, `PostSettlementVoucher`,
`PostElectronicPaymentVoucher` y `SyncPropertyTaxLiquidation`, que quedan una versión
más solo para los que ya estaban en cola al desplegar. Cada una tiene una operación
(`voucher`, `voucher_reversal`, `manual_booking`, `sync` para la copia de una factura,
`audit` para la auditoría de una planilla, `issue` y `annulment` para las facturas que
Financiero pide), un estado, una `idempotency_key` única y un ciclo
(`booking_cycle`): cuántas veces se contabilizó y reversó antes el documento. Un
comprobante y su reversa comparten ciclo; el siguiente comprobante usa el
siguiente.

| Estado | Significado |
|---|---|
| `pending`, `processing` | en cola, enviándose o esperando su próximo intento (`next_attempt_at`) |
| `waiting` | el Financiero de la entidad no puede recibirla hasta que se actualice (`capability`) |
| `posted` | Financiero la confirmó; `financiero_reference` guarda su respuesta |
| `failed` | hay que corregir sus datos; `error_code` y `last_error` dicen por qué |
| `skipped` | ya no hay nada que enviar: el documento se retiró antes de que saliera el comprobante, o la reversa ya lo cubre |
| `external` | ya estaba en Financiero (recibo de caja, abono registrado desde Financiero) |
| `manual_required` | el personal la registra a mano: Financiero no tiene endpoint (Agente ERP `03`/`04`), o el documento se retiró después de registrarlo a mano |
| `resolved` | registrado a mano y confirmado en AMS |

`ProcessFinancieroPosting` envía cada una (cada intento queda en
`financiero_posting_attempts`, con lo enviado y la respuesta) y sigue escribiendo las
columnas `financiero_*`.

- **Reintentos**: los lleva la fila, no la cola: 30 s, 2 min, 10 min, 30 min y luego
  cada hora, sin límite. Un `Retry-After` manda, hasta un día. La que no ha salido en
  una hora se muestra como pendiente de atención.
- **Se reenvía el mismo contenido** mientras un intento anterior pueda haber quedado
  registrado (`may_be_booked`). Solo una respuesta que prueba que no quedó nada permite
  armarlo de nuevo. El contrato 0 no compara, así que allí siempre se arma de nuevo.
- **Un Financiero mal configurado detiene la entidad** (`config.*`: token, cuentas). No
  sale ningún otro mensaje y no se cuenta el intento. Cada cinco minutos se reenvía el
  mensaje que lo descubrió; con cualquier otra respuesta termina la pausa y siguen los
  demás.

Las de un mismo documento salen en orden (`FinancieroPostingOrder`):

- al retirar un pago o documento, un comprobante que nunca empezó se cancela
  (`skipped`) y no necesita reversa; uno que se envió al menos una vez, aunque
  fallara, recibe un `voucher_reversal` y no se vuelve a enviar; uno registrado a mano
  recibe una reversa `manual_required`;
- la reversa espera mientras el comprobante pueda seguir en curso en Financiero:
  hasta que quede `posted`, o 15 minutos después de su último intento si no se
  sabe en qué terminó;
- el siguiente comprobante espera a que la reversa anterior quede `posted`, o
  `resolved` a mano. Si esa reversa falla, lo retiene: se reintenta o se registra a
  mano, y el comprobante sigue.

Los envíos tienen su propia cola, `financiero`, y su propio worker (`bridge` en
`docker/deploy/supervisord.conf`, con `BRIDGE_WORKERS` procesos): una generación masiva
en la cola por defecto no los retrasa.

`financiero:maintain` (cada minuto; antes `treasury:dispatch-stalled-postings`, que
todavía funciona) pone en esa cola un `BridgeMaintenance` por entidad activa. Actualiza
el estado si tiene más de cinco minutos, reintenta el mensaje que detuvo la entidad,
libera las que estaban en `waiting`, reenvía las detenidas (200 por vez, las más antiguas
primero) y pide a Financiero que envíe lo que le debe a AMS (`/ams-outbox-flush`, si
informa `outbox`), también con la entidad en pausa. Escribe `worker_seen_at`: más de cinco
minutos sin él significa que el worker o el scheduler está caído.

`treasury:list-unposted-vouchers` lista las que requieren atención. Tesorería →
Contabilización en Financiero las muestra y permite reintentar una fallida, en espera o
detenida, y marcar como registrada una fallida, en espera o manual.

`treasury:backfill-financiero-postings [--tenant=]` se ejecuta una vez por entorno,
justo después de las migraciones y antes de que vuelvan el tráfico y los workers, para
todos los tenants activos. Crea las de documentos
anteriores al registro sin enviar nada; no toca los que ya tienen un comprobante o
una reversa. **Vaciar la cola antes de ejecutarlo.** Si
aún queda en cola un job antiguo, su contabilización parece terminada pero no
tiene intentos, y el job la envía de todos modos. Un abono sin columnas de
sincronización queda `external`: nada en él distingue un job perdido de un abono
que llegó de Financiero.

`treasury:freeze-document-amounts [--tenant=] [--dry-run]` se ejecuta después, una vez por
entorno: da a los documentos sin pagar anteriores a los pesos enteros sus valores por
vigencia y vuelve a enviar las facturas abiertas. Ver `tesoreria-impuesto-predial.md`,
"Pesos enteros por vigencia".

### Mensajes de Financiero

Financiero le envía a AMS sus recibos de caja, los abonos que recauda y el pedido de las
facturas autorizadas que una de sus pantallas necesita. El que habla el contrato
(`X-Bridge-Contract`) le da a cada mensaje una clave (`Idempotency-Key`, `fin:...`), e
`InboundMessages` lo recibe en dos pasos: lo escribe en el registro de contabilizaciones
con `direction = 'in'` y lo confirma, y luego lo aplica en una transacción que bloquea
esa fila.

| Mensaje | Ruta (`property-tax/...`) | Lo aplica |
|---|---|---|
| `payment_receipt`, `payment_receipt_reversal` | `POST payment-receipts`, `POST payment-receipt-reversals` | `CashReceipts` |
| `authorized_invoice`, `invoice_annulment` | `POST authorized-invoices`, `POST invoice-annulments` | `AuthorizedInvoices` |
| `agreement_payment`, `agreement_payment_reversal` | `POST agreement-payments`, `POST agreement-payment-reversals` | `AgreementPayments` |

- **Cada uno una sola vez.** Uno ya aplicado (`external`) recibe la misma respuesta, con
  `replayed: true`; la misma clave con otro contenido es un `data.idempotency_conflict`.
  Uno rechazado se aplica cuando vuelve a llegar, así que basta corregir la causa. Con
  `data.*` queda `failed`, con cualquier otro código `pending`. Solo Financiero lo
  reenvía: AMS no reintenta ni barre estas filas.
- **La reversa puede llegar primero.** Una reversa o anulación que no encuentra nada
  responde `nothing_to_reverse` y queda como marca: el mensaje que deshace se rechaza
  después con `data.booking_reversed`. Lo busca por su clave. Si no lo hay, busca lo que
  registró una versión anterior, y nunca deshace otro recibo de la misma factura.
- **Un recibo paga todo el documento.** `amount` es el documento y `allocation` sus
  valores por vigencia y concepto, en pesos enteros; `received` solo puede diferir por
  `desk_fee` y `adjustment` (`short` o `excess`), y estos tres pueden traer centavos. Un documento pagado responde `data.document_paid`
  con `paid_by`. Uno anulado solo recibe lo recaudado hasta el día de su anulación, y eso
  deshace la anulación.
- **Un documento con dos pagos sigue pagado** hasta que se deshagan ambos
  (`PaymentReconciliationService::standingPayment()`).
- **Las facturas autorizadas** se rechazan para vigencias ya pagadas, saldadas o en otra
  factura pendiente (`data.years_not_open`). `purpose: agreement_payment` deja por fuera
  el cobro administrativo, que los acuerdos no tienen.
- **Las versiones anteriores** no envían clave y conservan sus respuestas. Su recibo puede
  traer hasta 100.000 pesos por encima del documento (el cobro propio de Financiero) y,
  solo en una factura autorizada, omitir el cobro administrativo y un peso por vigencia.
  Lo que enviaron queda en el `payload`. El mismo recibo otra vez responde 200 con el
  primero; cualquier otro sobre un documento pagado es un 409.

Todo error de estas rutas lleva el sobre del contrato (`InboundErrors`), y una entidad
puede hacer 600 solicitudes por minuto.

### Los valores son pesos enteros

Todo valor que cruza el puente sale de las `year_amounts` guardadas en el documento y es
un número entero de pesos.

- Un comprobante cuyo pago, total, vigencias o detalles no cuadran no se envía: su
  contabilización falla con `data.amount_mismatch` (`VoucherAmounts`). El abono que
  termina un acuerdo debe además haber pagado exactamente lo que saldan sus vigencias.
- Una factura abierta cuyas vigencias no cuadran no se refleja. Una pagada o anulada sí,
  porque Financiero debe conocer su estado; la última vigencia toma la diferencia.
- `account-statements` responde `year_amounts` por estado de cuenta, con los nombres de
  `YearAmounts`. Los acuerdos y las facturas autorizadas cobran esas filas.
- `POST agreements` y `POST agreement-payments` exigen enteros a un Financiero que envía
  `X-Bridge-Contract`. A uno anterior se le aceptan centavos, redondeados hacia arriba, y
  la última cuota toma la diferencia.

### A quién se le informa a Financiero (`user_document`)

Financiero registra o reversa el comprobante de un abono, una prescripción o una
exoneración / exento solo a nombre de un usuario con el periodo contable abierto
(`usuarios.cc_usu`, que corresponde al `identification_number` de AMS).
`FinancieroPostingUser` elige el documento que se envía:

1. el de quien reintenta la contabilización desde la pantalla;
2. si no, el de quien hizo el cambio (`requested_by`, el usuario con sesión cuando se
   registró). Las anteriores a esa columna usan el evento del libro
   (`treasury_ledger_events.created_by`), el creador del documento y la auditoría.

Si ninguno tiene documento, el campo se omite y Financiero decide: la línea que lo
necesita responde 422 y la contabilización queda `failed`. Hay que completar el documento
de ese usuario o pedir a otro que la reintente. AMS lo toma de Financiero: un usuario sin
documento lo recibe la próxima vez que entre a AMS desde Financiero
(`EmbedTokenController`). Si el periodo está cerrado para ese usuario también responde
422: abrirle el periodo, o que la reintente alguien que lo tenga abierto. Un abono o
acuerdo deshecho por el puente no tiene usuario, así que su reversa puede esperar un
reintento del personal.

Una reversa también se rechaza (422) si el comprobante tiene movimientos en una
conciliación bancaria cerrada; hay que reabrirla en Financiero antes de reintentar.

### Comprobantes de pagos electrónicos y su reversa

Los pagos de predial (facturas y facturas autorizadas) y de ICA se contabilizan y
reversan automáticamente al entrar y salir de `SUCCEEDED`:

- `POST api/electronic-payment-voucher.php` y
  `POST api/ica-electronic-payment-voucher.php` aceptan un entero
  `booking_cycle` (0 por defecto). Con un registro vigente responden
  `already_processed`. Si el último se reversó, registran de nuevo solo cuando
  `booking_cycle` es mayor que el reversado; si no, no registran nada y responden
  `{ok: true, already_reversed: true}`. AMS toma esa respuesta a un comprobante
  de un pago exitoso como un fallo, porque nada quedó registrado.
- `POST api/electronic-payment-voucher-reversal.php`
  `{electronic_payment_id, booking_cycle}` deshace ambos tipos. Responde
  `reversed`, `nothing_to_reverse` o `already_reversed`, y nunca toca un registro
  de un ciclo mayor.
- **Dónde está esto en Financiero.** La `main` de Financiero (`092c2da5c`) pasó sus
  clases a `modules/` con nombres en español: el registro de contabilizaciones es
  `Modules\Tesoreria\PagoElectronico\ContabilizacionRegistry` y la reversa es
  `PagoElectronicoReversal` (con `ReversalRefused`), todo en
  `modules/Tesoreria/PagoElectronico/`. La revisión del periodo cerrado es
  `Modules\Contabilidad\PeriodoCerrado::isOpenForAnyone()` junto con
  `Modules\Contabilidad\Comprobante\WriteGuard::forAnyUser()`. Los endpoints
  `api/*.php` conservan sus rutas.
- **Periodo contable cerrado.** El comprobante lleva la fecha en que se registra y
  no se revisa; la reversa cambia uno anterior y responde 422 si esa fecha está
  cerrada. Sin `user_document` la fecha debe estar abierta para al menos un usuario
  activo de Financiero; con él, para ese usuario. Para completarla: abrir el periodo a
  alguien en Financiero y que esa persona la reintente.
- **Cuándo se da por hecha.** Ver "Qué puede recibir cada Financiero". Ninguna llamada
  sigue redirecciones, porque Financiero responde a un endpoint que no tiene con una
  redirección a su inicio (302 y luego la página de ingreso con 200), no con 404.
- El pago de una factura anulada entretanto igual se contabiliza y se reversa: el
  dinero se recibió. Si la factura ya no existe, la contabilización falla.

Los pagos `03`/`04` del Agente ERP no tienen endpoint de registro y siguen igual:
un registro manual, y nada automático si luego se deshacen.

Orden de despliegue: primero AMS. Con un Financiero anterior los primeros comprobantes
salen (ignora los campos que no conoce), y las reversas y los comprobantes siguientes
esperan a que se actualice.

**Ambos lados usan `/office`.** El Financiero fijado (su línea `main`) llama a AMS por
`/office/api/financiero` e inicia la sesión embebida en `/office/embed/login`, que es
lo que AMS sirve desde el cambio de nombre a Office. La línea `master` de Financiero
todavía llama a `/private/api/financiero` y aquí recibe 404: debe pasar a `main` junto
con esta versión.

### Abonos de acuerdos de pago

AMS es dueño de los acuerdos de pago (`Agreement`, `AgreementInstallment`,
`AgreementPayment`); Financiero conserva la contabilidad. Al registrar un abono
en AMS se crea una contabilización `voucher` (ver "Registro de
contabilizaciones"), que usa `FinancieroAgreementPaymentVoucher` (dos endpoints estrechos, idempotentes por
el `consecutive` del pago en AMS):

- `POST api/agreement-payment-voucher.php` — etapa 1: comprobante tipo 34,
  débito al banco (o a `tesoparametros.cuentacaja` si es efectivo) y crédito a
  `tesoparametros.cuentapuente`. Etapa 2: por cada vigencia que el pago deja
  totalmente cubierta (`AgreementPayment::settled_years`, la más antigua
  primero, calculada por `Agreement::coveredYears()`), un recibo de caja
  predial construido con `ContabilidadPredialShared.php` cuyos asientos se
  saldan contra la cuenta puente.
- `POST api/agreement-payment-voucher-reversal.php` — anula el comprobante tipo
  34 y los recibos que creó. Solo se puede reversar el último abono vigente de
  un acuerdo.
- `GET api/treasury-bank-accounts.php` — cuentas bancarias del formulario de
  abono; si la lista llega vacía se usa la `bank_account` del tenant.

Los pagos que llegan por el puente `agreement-payments` (páginas de abono
retiradas de Financiero) y por el backfill DFU se crean con
`syncToFinanciero: false`: su contabilidad ya existe en Financiero. Orden de
despliegue: primero Financiero, luego AMS.

**Mientras los acuerdos se lleven en Financiero** (hasta que los endpoints de
acuerdos lleguen a producción), la pantalla de abonos de Financiero registra los
abonos contra su propio `tesoacuerdopredial` y salda las vigencias que un abono
deja totalmente pagas con endpoints que AMS ya tiene: `POST authorized-invoices`
desde el estado de cuenta del que se hizo el acuerdo (su consecutivo es
`tesoacuerdopredial.recibo`) con solo las liquidaciones de esas vigencias, y luego
`POST payment-receipts` con el número del recibo de caja local. Su consecutivo es
el `cierre` del abono y el `id_recaudo` del recibo, y el reflejo le da a
Financiero las filas de `tesoliquidapredial*`. Una reversión verifica el
documento (`GET documents/{consecutive}`) y luego llama
`DELETE invoices/{consecutive}/payment-receipt` y `DELETE invoices/{consecutive}`.
Esa última llamada anula la factura. Responde 409 con el motivo mientras la
factura esté pagada o tenga un pago electrónico en proceso, así que el recibo va primero.
Ver `SettledYearsInvoice` en Financiero.

### Cuotas de acuerdo pagadas por eCollect

Para los tenants cuyos acuerdos de pago predial siguen en Financiero,
`GET api/property-tax-agreement-installments.php?tercero=&idacuerdo=` es de
solo lectura: la cuota que cada acuerdo abierto tiene por pagar
(`tesoacuerdopredial` `estado='S'`, `tesoacuerdopredial_pagos` cubiertas en
orden por las filas activas de `tesoabono`), por lo que los abonos dejen de
ella. Los acuerdos cuyas cuotas no suman `valor_pago` se omiten. AMS responde
con ella el código de servicio `04` de eCollect y solo registra el pago como
`ElectronicPayment`; no hay endpoint de escritura, el personal registra el
abono en Financiero (ver `tesoreria-impuesto-predial.md`, "Cuotas de acuerdo
de pago de Financiero (código de servicio `04`)").

### Pagos de Industria y Comercio (ICA)

ICA (`tesoindustria*`) no tiene dominio en AMS; Financiero lo liquida y
registra sus recibos de caja. Dos endpoints acotados sirven al Agente ERP de
eCollect (ver `tesoreria-impuesto-predial.md`, "Impuesto de Industria y
Comercio (ICA) por los mismos endpoints"):

- `GET api/ica-pending-liquidations.php?tercero=&id_industria=` — solo
  lectura. Liquidaciones abiertas (`estado='S'`, `tipo_mov='201'`) como la
  próxima cuota por pagar, con el valor de la cuota (`valortotal / ncuotas`).
  Una liquidación cuyas cifras no se pueden conciliar para un pago en línea
  se omite.
- `POST api/ica-electronic-payment-voucher.php` — registra el recibo de caja
  (`tesoreciboscaja` tipo 2, comprobante tipo 5, `pptorecibocajappto`,
  `tesoreciboscaja_det`) y avanza `tesoindustria` (`pagos`, `estado` P en la
  última cuota) en una transacción, con bloqueo de fila. Recalcula la cuota y
  responde 422 si el valor es distinto, 409 si la liquidación no está abierta
  o no está en esa cuota. Idempotente sobre
  `(electronic_payment_id, id_industria, installment)` mediante
  `ams_ica_payment_vouchers`.

Las reglas contables viven en
`financiero/Modelos/Tesoreria/Industria/ContabilidadIcaShared.php`, tomadas de
la pantalla del cajero (`teso-recibocaja.php`, rama ICA) con estas
diferencias deliberadas: las columnas se leen por nombre, toda sentencia es
preparada, cada componente (intereses y anticipo incluidos) se divide por el
número de cuotas, el id del recibo sale de `insert_id`, y las cifras que no
concilian con el valor pagado se rechazan en vez de absorberse en el ajuste
de redondeo. El recibo es por la cuota, no por toda la liquidación.

### Espejo transitorio: `tesoliquidapredial*`

Las facturas de AMS se reflejan en las tablas legacy `tesoliquidapredial` /
`_det` / `_desc` de financiero, con el `consecutive` de la factura como clave
(el `idpredial` de financiero está definido para coincidir con él). Esto
reemplaza a `OldLiquidacion` de v0.1. Cada cambio que Financiero debe ver crea un envío
(`FinancieroPostingRecorder::sync()`) en su misma transacción: una factura se emite, se
paga o se revierte el pago (`PaymentReconciliationService`), se anula o se restaura
(`IsPayableInvoice`). El personal no puede eliminarla: eliminar la anula, porque su número
sigue en Financiero, en los códigos de barras y en la pasarela.

- La clave es `invoice:{consecutive}:sync:{revision}`. El contenido
  (`FinancieroPropertyTaxLiquidation::message()`, con estado `S`/`P`/`N`) se lee al salir,
  así que los cambios anteriores a la salida comparten la revisión. Un cambio posterior
  recibe la siguiente y cancela las anteriores (`skipped`).
- Financiero conserva la revisión más alta. Si responde `superseded` con una a la que AMS
  nunca llegó, AMS se restauró de una copia de seguridad: la factura sale otra vez por
  encima de ella.
- Una factura cuyo predio no tiene propietario principal, o lo tiene sin identificación,
  se rechaza (`data.payer_missing`) y sale otra vez cuando se guarda un propietario del
  predio.
- Un Financiero que no reporta `invoice_state` (uno anterior, o uno que ya habla el
  contrato pero todavía escribe toda copia como abierta) la recibe en dos llamadas,
  contenido y luego estado (`OldInvoiceSync`). El estado de una factura pagada o anulada se
  envía aunque rechace el contenido.

Se reflejan `Invoice` y `AuthorizedInvoice`:
comparten una serie de consecutivos, así que no colisionan en `idpredial`; los
acuerdos tienen su propia serie y no se reflejan.

Existe solo porque `teso-recibocaja.php`, las páginas `*-recibocaja-reflejar*` /
`presu-reflejarrecibosmasivo.php` y `ReconocimientoLiquidacionModel` todavía
leen esas tablas. **Intención: AMS es dueño de la factura de punta a punta.**
El espejo se retira haciendo que esos lectores obtengan la factura desde AMS
(ver `brechas.md` §6, "Retirar el espejo `tesoliquidapredial*`"), y luego se
eliminan los dos endpoints `api/property-tax-liquidation*.php`, el servicio, su
handler y sus mensajes.

### Rutas de lectura que reemplazan el espejo y las tablas gen-1

Las páginas de financiero leen los datos prediales de estas rutas (todas bajo
`financiero/property-tax`, con `property-tax:read`) en lugar del espejo y sus
tablas gen-1. Los valores van en pesos enteros como texto y las vigencias usan
los nombres de `App\Office\Services\Financiero\PropertyTax\YearAmounts`
(`property`, `fire_department`, `environmental`, cada uno con `_interest`
bruto y `_interest_discount`, más `incentive_discount`, `street_lighting`,
`administrative_charge`, `total`), las mismas cifras que escribe el espejo.
`BridgePresenter` arma cada respuesta.

| Ruta | Controlador | Para |
|---|---|---|
| `GET documents/{consecutive}` | `DocumentController@show` | Una factura o factura autorizada (serie compartida): estado, contribuyente, valores por vigencia, consecutivo anterior/siguiente |
| `POST documents/lookup` | `DocumentController@lookup` | Varios documentos por consecutivo (`data`, `missing`), para listados de recibos y reflejar masivo |
| `GET documents` | `DocumentController@index` | Documentos por fecha de expedición, estado y/o código catastral, paginados con cursor |
| `POST agreement-payments/lookup`, `GET agreement-payments` | `AgreementPaymentReadController` | Abonos por consecutivo o por fecha de pago, con las vigencias que saldaron |
| `GET property-debt`, `GET property-debts` | `PropertyDebtController` | Lo que debe un predio a una fecha, calculado sin guardar, de un predio o de un rango de códigos (paginado con cursor) |
| `GET property-directory`, `POST property-directory/lookup`, `GET property-directory/history` | `PropertyDirectoryController` | Búsqueda y listado de predios, lote por códigos con el estado de cada vigencia, histórico de un predio |
| `GET settlements` | `SettlementReadController` | Prescripciones o exenciones creadas entre dos fechas, con valores por vigencia |

El `id_recaudo` de un recibo de caja predial puede ser una factura, un abono de
AMS o un acuerdo gen-1, así que financiero busca cada tipo por separado.
De una versión anterior al contrato, `POST payment-receipts` además recibe
`financiero_receipt_number` y una `allocation` opcional (fiscal_year, concept,
amount), que debe sumar el valor y saldar cada vigencia del documento: los pagos
parciales no se admiten. Ver "Mensajes de Financiero".

### Chequeos de salud y vista general en Admin

Cada dirección tiene un endpoint `/health` autenticado y barato:
`GET /office/api/financiero/health` en AMS (token de servicio de financiero,
atado al tenant, sin acceso a BD) y `api/health.php` en financiero
(`ams_require_inbound_token()`, sin acceso a BD). En AMS Admin → *Financiero
Bridge* (`/admin/financiero-bridge`) se ve por tenant qué configuración existe
(nunca los valores secretos), se ejecuta el chequeo AMS → financiero y se puede
generar un nuevo token de servicio (`MintFinancieroServiceToken`, compartido
con `financiero:ensure-service-token`; el texto plano se muestra una sola
vez). Financiero tiene la página espejo en
`/administracion/sistema/ams-bridge/estado` (solo superusuario, a propósito
fuera del menú) que verifica financiero → AMS.
Ambas páginas también editan la configuración de su lado, solo escritura: AMS
guarda el `financiero_api_token` de cada tenant; financiero actualiza
`AMS_SCHEME/HOST/PORT/TOKEN` en su `.env` (sin tocar las demás líneas) y puede
generar un nuevo `AMS_INBOUND_TOKEN`, mostrado una sola vez, para pegarlo en la
página de AMS.

### Inicio de sesión embed

- financiero emite un token de Sanctum de TTL corto (2 minutos) mediante
  `EmbedTokenController::store()` (`POST /office/api/financiero/embed-tokens`,
  ability `embed-login`).
- `GET /office/embed/login` (`EmbedLoginController`, deliberadamente fuera de
  `auth:office`) canjea ese token, inicia sesión con el `OfficeUser`
  mapeado, y redirige a `{redirect}?embedded=1` (el `redirect` que envía financiero
  apunta a rutas `office/...`).
- La tabla `usuarios` de financiero sigue siendo la fuente de verdad de
  identidad; `OfficeUser` es un espejo. Si AMS no ha visto al usuario antes,
  `EmbedTokenController` crea la fila espejo directamente a partir de los
  campos de identidad que financiero afirma en el cuerpo del request
  (`identification_number`, `email`, `name`) — sin desafío de credenciales,
  ya que financiero ya es un llamador servidor-a-servidor autenticado en ese
  punto.

## Lado financiero (repo `ams/financiero`)

Todo el código del bridge de este lado vive bajo el namespace PHP `\AMS` en
`ams/`:

| Archivo | Propósito |
|---|---|
| `ams/Client.php` | Wrapper HTTP de bajo nivel (Guzzle). Agrega el bearer token, decodifica las respuestas JSON, y normaliza cualquier fallo en `ApiException`. |
| `ams/ApiException.php` | Lanzada por `Client` ante fallo de transporte, respuesta no-2xx, o cuerpo no-JSON. Lleva `statusCode` y el cuerpo de error decodificado cuando está disponible. |
| `ams/PropertyTax.php` | Un método por endpoint de impuesto predial (`searchProperties()`, `getAccountStatement()`, `createAgreement()`, etc.) — wrappers delgados sobre `Client::get/post/put/delete()`. |
| `ams/Payroll.php` | Mismo patrón para los endpoints de nómina. |
| `ams/Auth.php` | `issueEmbedToken()` — llama a `POST /embed-tokens` para emitir el token usado por el flujo de embed. |
| `ams/Embed.php` | Construye el iframe/URL de embed, envuelve el shell de la página de embed, y renderiza una página de error de respaldo amigable si AMS no está disponible (captura `ApiException`). |
| `ams/Helpers.php` | Plumbing de configuración (`ams_env()`, `ams_api()`, `ams_tenant_host()`, `ams_service_token()`) y `ams_require_inbound_token()`, el guard para la propia superficie de API entrante de financiero. |

### Configuración

La configuración del bridge vive en su propio `.env` (ver `.env.example`),
cargado una vez por `ams_load_env()` — separado de la ruta de configuración
legacy de credenciales de BD (`zxy.inc.php`/`funcion_empalme()`). Claves
requeridas: `AMS_SCHEME`, `AMS_HOST`, `AMS_PORT`, `AMS_TOKEN` (bearer token
saliente que financiero presenta a AMS), `AMS_INBOUND_TOKEN` (bearer token
que AMS debe presentar de vuelta a la superficie `api/*.php` de financiero).
`ams_env()` lanza una excepción inmediatamente si falta alguna clave
requerida — no hay valores por defecto silenciosos.

La resolución del tenant es provisional: `ams_tenant_host()` deriva el
subdominio del tenant a partir del header `Host` del request actual y prefija
`AMS_HOST` con él (p. ej. `demo.` + `AMS_HOST`). Esto es un mecanismo
temporal hasta que AMS/financiero cuenten con un esquema real y compartido de
identificación de tenant.

### Llamar a un endpoint del bridge desde código de financiero

```php
use AMS\PropertyTax;
use AMS\ApiException;

try {
    $result = (new PropertyTax)->getAccountStatement($consecutive);
} catch (ApiException $e) {
    // Degrade gracefully — log and show a friendly message, don't let this
    // propagate as an uncaught fatal. See gaps.md §6 for call sites that
    // still don't do this.
    error_log('AMS bridge call failed: ' . $e->getMessage());
    // ... friendly fallback UI ...
}
```

Toda llamada a `\AMS\PropertyTax`/`\AMS\Payroll` puede lanzar `ApiException`
(fallo de red, 4xx/5xx de AMS, o respuesta malformada) y **debe** envolverse
en un `try/catch` en el sitio de la llamada — `Client` no absorbe los fallos
por sí mismo. `brechas.md` §6 lista las páginas a las que todavía les falta
esto; no agregar un nuevo sitio de llamada sin protección.

### Agregar una nueva llamada al bridge del lado financiero

1. Agregar primero el endpoint de AMS (ver "Agregar un nuevo endpoint
   orientado a financiero" arriba) y confirmarlo con un request contra una
   instancia de AMS en ejecución.
2. Agregar un método a `ams/PropertyTax.php` o `ams/Payroll.php` que llame a
   `$this->client->get/post/put/delete()` con la ruta correcta — mantenerlo
   como un wrapper delgado, sin lógica de negocio en esta clase.
3. Envolver cada sitio de llamada que use el nuevo método en
   `try { ... } catch (\AMS\ApiException $e) { ... }`, siguiendo el estilo de
   degradación ya usado en `teso-buscapredial.php` o en `validData()` de
   `Validar.php` (recurrir a un valor vacío/por defecto y registrar el
   error, en lugar de dejar que la excepción se propague).
4. Todavía no hay configuración de PHPUnit en el repo financiero, así que
   esto no puede cubrirse hoy con un test automatizado — es una brecha
   conocida (`brechas.md` §6). Ejercitar manualmente la página/flujo antes de
   considerar el cambio terminado.

### Exponer un nuevo endpoint de financiero a AMS (la dirección contraria)

1. Agregar un script PHP plano bajo `api/` (ver `api/payroll-sheet-audit.php`
   para el patrón actual) que llame primero a `ams_require_inbound_token()`,
   antes de tocar cualquier dato del request.
2. Hacer que `FinancieroApiClient` (lado AMS) lo llame, siguiendo las clases de
   mensaje existentes y el registro de contabilizaciones, en lugar de
   agregar una nueva lectura directa con `Tenant::legacyDatabase()`.
