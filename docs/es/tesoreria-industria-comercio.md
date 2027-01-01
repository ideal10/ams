# Tesorería: impuesto de industria y comercio (ICA)

Mientras la entidad no active la funcionalidad `ica-tax`, el ICA vive en
Financiero, y AMS solo recibe por eCollect los pagos de las liquidaciones de
Financiero. Con la funcionalidad activa, AMS lleva:

- el registro (RIT);
- las declaraciones;
- los recibos de pago;
- la cuenta corriente.

La contabilidad se envía a Financiero. El diseño está en
[../plans/ica-tax.md](../plans/ica-tax.md) y el estado del trabajo en
[../plans/ica-tax-handoff.md](../plans/ica-tax-handoff.md).

## Funcionalidades que requiere

| Funcionalidad | Para qué |
|---|---|
| `ica-tax` | Todo lo de este documento. Apagada, cada ruta de ICA responde 404 y eCollect sigue leyendo Financiero. |
| `parties` | Los contribuyentes son terceros. |
| `treasury-ledger` | Las declaraciones se causan y se pagan en la cuenta corriente. |
| `counter-restyle` | Las páginas de la ventanilla se ven en Tailwind; apagada, en Bootstrap. |

Inscribir un tercero nuevo y contabilizar requieren además un Financiero que los
reciba (capacidades `terceros` e `ica_tax_posting`, ver
[puente-financiero.md](puente-financiero.md)). Mientras tanto no se inscriben
terceros nuevos y las contabilizaciones quedan en espera.

## Oficina

En Tesorería, ICA, el personal tiene:

- la configuración: año, conceptos, actividades CIIU, sanciones, calendario y
  descuentos;
- los contribuyentes;
- las declaraciones: privadas, de anticipo, de retención y de autorretención;
- los recibos de pago;
- los traslados del régimen SIMPLE;
- las solicitudes del portal;
- los reportes: omisos, declaraciones con saldo e ingresos por actividad.

La declaración y el recibo se descargan en PDF. El recibo lleva el código de
barras GS1-128 con el código de servicio de ICA. La declaración lleva un
código QR que lleva a la página pública de verificación.

## Qué se causa con una declaración

Los cargos de la cuenta corriente y las líneas del comprobante salen de las
mismas cifras:

- Las líneas y el ajuste al mil suman el renglón 40 menos el saldo a favor
  (renglón 34). Una declaración que no cuadra, o que tiene un renglón con valor
  y sin concepto para contabilizarlo, no se puede presentar: AMS dice las dos
  cifras y la deja en borrador.
- Los créditos (retenciones, anticipos, descuentos y el redondeo hacia abajo)
  rebajan los cargos en orden. Lo que sobra es el saldo a favor: no se cobra
  nada, y el comprobante lleva igual todos los renglones.
- El pago voluntario (renglón 39) se cobra completo, en pesos enteros (los
  centavos se redondean hacia arriba). El renglón 38 siempre va en miles. Así, un
  recibo se cobra, se recauda y se contabiliza por el mismo valor.
- Una corrección causa y contabiliza solo la diferencia con la versión que
  reemplaza, a favor o en contra. Los recibos abiertos de esa versión se anulan.

Todas las fechas son días de Colombia. Una declaración está en mora, y un recibo
vencido, desde el día siguiente a su fecha.

## Qué se envía a Financiero

| En AMS | En Financiero |
|---|---|
| Se presenta una declaración | Comprobante tipo 3 |
| Se presenta una corrección | Comprobante tipo 3 por la diferencia |
| Se anula una declaración | La reversa de su comprobante |
| Se paga un recibo | Recibo de caja, con su comprobante tipo 5 y su presupuesto |
| Se deshace el pago de un recibo | Se anulan el recibo de caja y su comprobante; las líneas de presupuesto quedan |

**Deshacer pago**, en la página de la declaración, sirve para un pago que el
personal registró por error, y lo puede hacer quien registra pagos. El recibo
vuelve a quedar abierto, o anulado si su declaración fue reemplazada o ya tiene
otro recibo abierto. Si se paga de nuevo, se contabiliza de nuevo. Un pago hecho
en línea o importado no se deshace desde AMS.

Las declaraciones y los recibos entran en la comparación diaria con Financiero
(ver [puente-financiero.md](puente-financiero.md)). Financiero rechaza un
concepto sin código: el contador debe indicar el de los renglones 26, 28 y 32.

## Ventanilla virtual

El número de identificación que un ciudadano escribe al crear su cuenta no
prueba nada. Un usuario actúa por un contribuyente solo si tiene una
representación vigente, y la obtiene de una de dos formas:

1. **Código de acceso.** La tesorería lo genera desde la ficha del
   contribuyente. Se muestra una sola vez y vence entre 1 y 90 días. Se usa
   una vez, se bloquea tras 5 intentos fallidos, y generar uno nuevo anula el
   anterior. Todos los errores dan el mismo mensaje.
2. **Solicitud de inscripción.** El ciudadano pide inscribir un contribuyente
   nuevo. La tesorería la aprueba, marcando si es agente retenedor o
   autorretenedor (el ciudadano no puede hacerlo), o la rechaza con un motivo.
   Si el tercero ya existe, sus datos nunca se toman de la solicitud.

Sin representación vigente, toda página de un contribuyente responde 404. Los
borradores que digita la oficina no se ven en la ventanilla.

La declaración se presenta **firmándola**: el usuario vuelve a escribir su
contraseña y acepta la declaración de veracidad. AMS guarda quién firmó, en
qué calidad, la IP, el navegador y una huella sha256 de los renglones. Luego
el usuario genera el recibo, que vence al final del mes, y lo paga en el banco
o por eCollect.

La página `/industria-comercio/verificar/{código}` es pública. Muestra el
número, el año, el total y el estado de la declaración, con el nombre y la
identificación del contribuyente enmascarados.

## Migración desde Financiero

```
vendor/bin/sail artisan dfu:ica-tax --tenant=<id> --dry-run --report=storage/app/ica.json
vendor/bin/sail artisan dfu:ica-tax --tenant=<id>
vendor/bin/sail artisan dfu:ica-tax --tenant=<id> --verify
```

El comando importa:

- los catálogos, el registro y las declaraciones, con todas sus versiones
  (queda vigente la más reciente);
- las retenciones;
- los recibos de caja, como recibos pagados sin número;
- la cuenta corriente, sin enviar nada a Financiero porque Financiero ya lo
  contabilizó.

Los intereses importados quedan congelados. Si el comando termina con código
2, terminó con advertencias, y estas quedan en el reporte.
