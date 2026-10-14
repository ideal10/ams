# 1. Proyecto JSON a consumir en ambiente de pruebas

AMS implementa los dos métodos del manual `eCollectERPAgent` que el
comercio debe exponer, usando **REST/JSON**.

La especificación machine-readable está en
[`ecollect-erp-agent.openapi.json`](./ecollect-erp-agent.openapi.json)
(OpenAPI 3.0). A continuación, el detalle en prosa.

## Método 1 - Consulta de Factura (`GetRecordsForPayment`)

**`POST /invoices/query`**

Permite consultar la cartera pendiente de un predio (impuesto predial) o de
un contribuyente (Industria y Comercio, ICA), por identificación
(`Reference1`) o por número de factura / liquidación (`Reference2`).

### Solicitud

Cada elemento de `ReferenceArray` es una consulta independiente:

| Campo | Obligatorio | Descripción |
|---|---|---|
| `Reference1` | No | Identificación del propietario (predial) o del contribuyente (ICA). |
| `Reference2` | No | El campo `8020` del código de barras de la factura, o un consecutivo/número de liquidación ingresado manualmente. |
| `Reference3` | No | Solo aplica a ICA: la cuota, para acotar una liquidación con varias cuotas. Se ignora para predial. |
| `ServiceCode` | Ver nota | El código de servicio (`01` predial, `02` ICA, o los que tenga configurados el tenant). |

**`ServiceCode` es obligatorio siempre que `Reference2` no sea el campo de
código de barras** - esto incluye tanto un consecutivo manual como la
ausencia total de `Reference2` (consulta solo por `Reference1`). Omitirlo en
esos casos es un error (`FAIL_SYSTEM`), no se asume predial por defecto.
Cuando `Reference2` sí es el campo `8020` del código de barras (9+ dígitos,
`{código de servicio de 2 dígitos}{consecutivo de 7 dígitos}{resto
ignorado}`, p. ej. `010000042111005001`), el código embebido en el código de
barras manda sobre cualquier `ServiceCode` enviado, así que puede omitirse.

#### Ejemplo - predial, por código de barras

```json
{
  "ReferenceArray": [
    { "Reference2": "010000042111005001" }
  ]
}
```

#### Ejemplo - predial, consulta manual con ServiceCode

```json
{
  "ReferenceArray": [
    { "Reference1": "900123456", "ServiceCode": "01" }
  ]
}
```

#### Ejemplo - ICA, por ServiceCode

```json
{
  "ReferenceArray": [
    { "Reference1": "900555111", "ServiceCode": "02" }
  ]
}
```

### Respuesta - éxito (predial)

```json
{
  "ReturnCode": "SUCCESS",
  "RecordsArray": [
    {
      "ServiceCode": "01",
      "ReferenceArray": ["900123456", "1001"],
      "ItemArray": [
        {
          "ItemCode": "00",
          "ItemDesc": "Factura Nro. 1001",
          "FlagDbCr": "0",
          "ItemValue": "50000"
        }
      ],
      "MaxDateArray": ["2026-09-04T00:00:00"],
      "ValueDateArray": ["50000"],
      "SrvCurrency": "COP"
    }
  ]
}
```

### Respuesta - éxito (ICA)

`ReferenceArray` es `[identificación del contribuyente, número de
liquidación de Financiero, cuota]`. Financiero no reporta fecha límite para
una liquidación de ICA, así que `MaxDateArray` es el fin del año en curso.

```json
{
  "ReturnCode": "SUCCESS",
  "RecordsArray": [
    {
      "ServiceCode": "02",
      "ReferenceArray": ["900555111", "700001", "1"],
      "ItemArray": [
        {
          "ItemCode": "00",
          "ItemDesc": "Industria y Comercio 2025 cuota 1 de 2",
          "FlagDbCr": "0",
          "ItemValue": "600000"
        }
      ],
      "MaxDateArray": ["2026-12-31T23:59:59"],
      "ValueDateArray": ["600000"],
      "SrvCurrency": "COP"
    }
  ]
}
```

### Respuesta - sin resultados

```json
{ "ReturnCode": "NO_RECORDS", "RecordsArray": [] }
```

### Respuesta - error del sistema

HTTP 500. Ocurre tanto por una falla interna (p. ej. Financiero
inalcanzable para una consulta ICA) como por una referencia ambigua: un
`Reference2` manual (o ausente) sin `ServiceCode`.

```json
{ "ReturnCode": "FAIL_SYSTEM" }
```

## Método 2 - Pago de Factura (`NotifyPayments`)

**`POST /payments`**

Recibe la confirmación de pago desde eCollect. Es **idempotente**: un
`TicketId` ya registrado como exitoso responde `SUCCESS` sin volver a
procesar el pago. Un intento previamente rechazado para el mismo `TicketId`
sí se reintenta (no se asume exitoso) y reutiliza el mismo registro de
auditoría.

### Solicitud

| Campo | Obligatorio | Descripción |
|---|---|---|
| `TicketId` | Sí | Identificador único de la transacción; la base de la idempotencia. |
| `TrazabilityCode` | No | Código de trazabilidad de eCollect. |
| `TransValue` | Sí | Valor total pagado; debe ser igual a la suma de los documentos de `DocumentsArray`. |
| `TranState` | No | Por defecto `OK`. Cualquier otro valor se rechaza antes de buscar los documentos (no se hace ninguna llamada a Financiero ni a la base de datos). |
| `BankProcessDate` | No | Fecha de proceso bancario. |
| `SessionToken` | No | Se acepta pero se descarta antes de guardar la auditoría; no se usa para nada más. |
| `DocumentsArray` | Sí | Al menos un documento. |

Cada elemento de `DocumentsArray` tiene:

| Campo | Obligatorio | Descripción |
|---|---|---|
| `ServiceCode` | Ver nota | Misma regla que en la consulta: obligatorio salvo que `Reference2` sea el campo de código de barras. |
| `ReferenceArray` | Sí | `[Reference1, Reference2]` o `[Reference1, Reference2, Reference3]` — el mismo arreglo devuelto por `GetRecordsForPayment` (`Reference3` solo aplica a ICA). |

### Ejemplo - predial, por código de barras

```json
{
  "TicketId": "TICKET-AGENT-001",
  "TrazabilityCode": "TRZ-001",
  "TransValue": 50000,
  "BankProcessDate": "2026-08-05",
  "DocumentsArray": [
    { "ReferenceArray": ["900123456", "010000042111005001"] }
  ]
}
```

### Ejemplo - ICA, consulta manual con ServiceCode

```json
{
  "TicketId": "TICKET-ICA-001",
  "TransValue": 600000,
  "DocumentsArray": [
    { "ServiceCode": "02", "ReferenceArray": ["900555111", "700001", "1"] }
  ]
}
```

### Respuesta - éxito

```json
{ "ReturnCode": "SUCCESS" }
```

### Respuesta - referencia ambigua, no encontrada o error

HTTP 422. El mismo `ReturnCode` cubre una referencia sin coincidencia, un
`ServiceCode` faltante para un `Reference2` manual, un `TranState` distinto
de `OK`, y un monto que no coincide con la suma de los documentos.

```json
{ "ReturnCode": "FAIL_SYSTEM", "ReturnDesc": "Payment notification rejected." }
```

Toda notificación — aceptada o rechazada — queda registrada como un
`ElectronicPayment` para auditoría (ver "Audit trail" en
[`treasury-property-tax.md`](../treasury-property-tax.md)).

## Autenticación

Ninguno de los dos métodos requiere autenticación de la solicitud — fue
confirmado directamente con el equipo de integración de eCollect. Ver
"No request authentication" en
[`treasury-property-tax.md`](../treasury-property-tax.md).
