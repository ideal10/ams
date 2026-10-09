# 1. Proyecto JSON a consumir en ambiente de pruebas

AMS implementa los dos métodos del manual `eCollectERPAgent` que el
comercio debe exponer, usando **REST/JSON**.

La especificación machine-readable está en
[`ecollect-erp-agent.openapi.json`](./ecollect-erp-agent.openapi.json)
(OpenAPI 3.0). A continuación, el detalle en prosa.

## Método 1 - Consulta de Factura (`GetRecordsForPayment`)

**`POST /invoices/query`**

Permite consultar la cartera pendiente de un predio, por identificación
del propietario (`Reference1`) o por número de factura (`Reference2`).

### Solicitud

```json
{
  "ReferenceArray": [
    { "Reference1": "900123456", "Reference2": null }
  ]
}
```

Cada elemento de `ReferenceArray` es una consulta independiente. Si se
envía `Reference2`, la consulta es por número de factura; si se envía solo
`Reference1`, se devuelven todas las facturas pendientes del propietario
con esa identificación. Se puede consultar por varias referencias en una
sola solicitud.

### Respuesta - éxito

```json
{
  "ReturnCode": "SUCCESS",
  "RecordsArray": [
    {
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

### Respuesta - sin resultados

```json
{ "ReturnCode": "NO_RECORDS", "RecordsArray": [] }
```

### Respuesta - error del sistema

HTTP 500:

```json
{ "ReturnCode": "FAIL_SYSTEM" }
```

## Método 2 - Pago de Factura (`NotifyPayments`)

**`POST /payments`**

Recibe la confirmación de pago desde eCollect. Es **idempotente**: un
`TicketId` repetido (reintento de eCollect) responde `SUCCESS` sin volver
a procesar el pago.

### Solicitud

```json
{
  "TicketId": "TICKET-AGENT-001",
  "TrazabilityCode": "TRZ-001",
  "TransValue": 50000,
  "BankProcessDate": "2026-08-05",
  "DocumentsArray": [
    { "ReferenceArray": ["900123456", "1001"] }
  ]
}
```

`ReferenceArray` de cada documento usa el mismo par
`[Reference1, Reference2]` recibido en `GetRecordsForPayment`.

### Respuesta - éxito

```json
{ "ReturnCode": "SUCCESS" }
```

### Respuesta - referencia no encontrada / error

HTTP 422:

```json
{ "ReturnCode": "FAIL_SYSTEM" }
```
