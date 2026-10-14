# 3. Documento de Pruebas Unitarias

> **Nota:** la lista de pruebas de este documento quedó desactualizada frente
> al conjunto actual de `InvoiceQueryTest.php` y `PaymentNotificationTest.php`
> (que ahora cubren `ServiceCode`, ICA, el código de barras en `Reference2`,
> `TranState`, idempotencia, etc.). Ver
> [`01-proyecto-json.md`](./01-proyecto-json.md) y
> [`ecollect-erp-agent.openapi.json`](./ecollect-erp-agent.openapi.json)
> para el comportamiento actual.

Pruebas automatizadas (PHPUnit) que validan el funcionamiento de cada uno
de los dos métodos expuestos. Ubicación:
`tests/Private/Feature/Api/Ecollect/`.

**Resultado de la última ejecución:** 9/9 pruebas exitosas (más 10
adicionales sobre el flujo saliente y el registro de rutas, que también
pasan - ver `tests/Public/Feature/ElectronicPaymentTest.php` y
`tests/Public/Feature/ElectronicPaymentRouteTest.php`).

## Consulta de Factura - `InvoiceQueryTest.php`

| Prueba | Qué valida |
|---|---|
| `test_query_by_reference2_returns_matching_invoice` | Consultar por `Reference2` (número de factura) devuelve la factura correspondiente, con el `ReferenceArray` y `ItemArray` correctamente formados. |
| `test_query_by_reference1_returns_owner_invoices` | Consultar por `Reference1` (identificación del propietario) devuelve las facturas pendientes asociadas a ese predio. |
| `test_query_excludes_paid_invoices` | Una factura ya pagada no aparece en los resultados (`ReturnCode: NO_RECORDS`). |
| `test_query_with_no_match_returns_no_records` | Una referencia sin coincidencias responde `ReturnCode: NO_RECORDS` con `RecordsArray` vacío. |
| `test_query_requires_reference_array` | Una solicitud sin `ReferenceArray` es rechazada por validación. |

## Pago de Factura - `PaymentNotificationTest.php`

| Prueba | Qué valida |
|---|---|
| `test_notification_marks_invoice_paid` | Una notificación válida marca la factura como pagada y persiste el `ElectronicPayment` con el `TicketId` recibido. |
| `test_duplicate_ticket_id_short_circuits_without_reprocessing` | Reenviar el mismo `TicketId` (reintento de eCollect) responde `SUCCESS` sin crear un segundo registro de pago - cumple el requisito de idempotencia del manual. |
| `test_unmatched_reference_returns_fail_system` | Una referencia que no corresponde a ninguna factura responde `ReturnCode: FAIL_SYSTEM` y no crea registros. |
| `test_missing_ticket_id_is_validation_error` | Una solicitud sin `TicketId` es rechazada por validación. |

## Registro de rutas - `ElectronicPaymentRouteTest.php`

Confirma que las rutas `private.api.v1.ecollect.invoices.query` y
`private.api.v1.ecollect.payments.store` están registradas y apuntan a los
controladores correctos.
