# 2. Endpoints de pruebas

> **Nota:** los ejemplos de este documento muestran una versión anterior y
> simplificada del protocolo (sin `ServiceCode`, ICA, ni el código de barras
> en `Reference2`). Ver [`01-proyecto-json.md`](./01-proyecto-json.md) y
> [`ecollect-erp-agent.openapi.json`](./ecollect-erp-agent.openapi.json)
> para el comportamiento actual.

## Rutas

Base: `https://demo.stg.webams.co/private/api/v1/ecollect`

| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/invoices/query` | Consulta de Factura (`GetRecordsForPayment`) |
| `POST` | `/payments` | Pago de Factura (`NotifyPayments`) |

## Formato

- Content-Type: `application/json`
- Sin autenticación.
- Los cuerpos de solicitud/respuesta están documentados en
  [`01-proyecto-json.md`](./01-proyecto-json.md) y en
  [`ecollect-erp-agent.openapi.json`](./ecollect-erp-agent.openapi.json).

## Ejemplo de invocación (curl)

```bash
curl -X POST "https://demo.stg.webams.co/private/api/v1/ecollect/invoices/query" \
  -H "Content-Type: application/json" \
  -d '{"ReferenceArray": [{"Reference1": "900123456", "Reference2": null}]}'

curl -X POST "https://demo.stg.webams.co/private/api/v1/ecollect/payments" \
  -H "Content-Type: application/json" \
  -d '{
        "TicketId": "TICKET-AGENT-001",
        "TrazabilityCode": "TRZ-001",
        "TransValue": 50000,
        "BankProcessDate": "2026-08-05",
        "DocumentsArray": [{"ReferenceArray": ["900123456", "1001"]}]
      }'
```
