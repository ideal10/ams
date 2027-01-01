# Guía de tesorería: AMS y Financiero

Para los funcionarios de tesorería y contabilidad. Explica qué pasa solo entre AMS y
Financiero, y qué hacer cuando algo queda pendiente. Los detalles técnicos están en
[Puente Financiero](./puente-financiero.md).

## Quién hace qué

| En AMS | En Financiero |
|---|---|
| Se liquidan y expiden las facturas de predial | Se recauda en la caja, con el número de la factura |
| Se reciben los pagos en línea | Se contabiliza cada pago |
| Se registran los abonos de los acuerdos de AMS | Se anulan los recibos de la caja |
| Se crean y anulan prescripciones, exoneraciones y exentos | Se abren y cierran los periodos contables |

Cada cosa se corrige **donde se hizo**. Un recibo de la caja se anula en Financiero; un
abono registrado en AMS se reversa en AMS.

## Lo que pasa solo

- Una factura nueva, pagada o anulada en AMS llega a la caja de Financiero en segundos.
- Un pago en línea, un abono o una prescripción se contabiliza en Financiero sin que nadie
  haga nada, con la fecha en que se pagó.
- Un recibo hecho en la caja marca la factura como pagada en AMS. Si se anula, la factura
  vuelve a quedar pendiente.
- Si una de las dos aplicaciones no responde, el envío se repite solo hasta que llegue.
  Repetirlo no contabiliza dos veces.
- Cada noche AMS compara las dos aplicaciones y guarda lo que no coincide.

Todo documento vale pesos enteros, y vale lo mismo en la factura impresa, en la caja, en el
pago en línea y en la contabilidad.

## Dónde mirar

**Tesorería → Contabilización en Financiero.** Use el filtro "Requieren atención". En el
detalle están el motivo, cada intento y los botones "Reintentar" y "Marcar como
registrada".

| Estado | Qué significa | Qué hace usted |
|---|---|---|
| Pendiente, Enviando | Va en camino, o espera su próximo intento | Nada. Si lleva más de una hora, avise a soporte |
| Contabilizado, Registrado en Financiero | Quedó bien | Nada |
| Fallido | Un dato está mal; el motivo dice cuál | Corríjalo y use "Reintentar" |
| Espera actualización de Financiero | El Financiero de la entidad es anterior | Nada: sale solo cuando se actualice |
| Requiere registro manual | AMS no puede contabilizarlo | Regístrelo en Financiero y use "Marcar como registrada" |
| Registrado manualmente | Alguien confirmó que lo registró | Nada |
| Omitido | Se anuló antes de enviarse | Nada |

## Qué hacer cuando falla

| El motivo habla de | Haga esto |
|---|---|
| El periodo está cerrado | Pida que lo abran en Financiero, o que reintente alguien que pueda escribir en él |
| Falta el propietario o su identificación | Complete el propietario principal del predio. La factura sale sola al guardarlo |
| Su usuario o su identificación | Su número de identificación debe ser el mismo en AMS y en Financiero. También puede reintentar otra persona |
| Los valores no suman | Si no está pagada, anule la factura y expídala de nuevo. Si ya se pagó, regístrela a mano en Financiero y márquela como registrada |
| Faltan cuentas, o el token | Nada de la entidad sale hasta que se configure. Avise a quien administra Financiero; después todo sigue solo |
| El documento ya está pagado | Se cobró dos veces: vea abajo |

**Antes de "Marcar como registrada"**, confirme el comprobante en Financiero y escriba su
número. Si lo registró a mano, no use "Reintentar".

## Casos especiales

**Un documento se pagó dos veces** (en línea y en la caja, o con dos recibos). AMS conserva
los dos pagos. Decidan cuál queda, y anulen o devuelvan el otro. La factura sigue pagada
hasta que se deshagan los dos.

**El recibo no dice el mismo valor que la factura.** La caja puede recibir un poco menos o
un poco más, pero hay que decir por qué. La factura queda pagada por su valor completo, y
la diferencia queda con su propio nombre en el recibo.

**Se anuló una factura que alguien ya había pagado en la caja.** Si el recibo es del mismo
día de la anulación o de antes, la factura vuelve a quedar pagada, porque el dinero se
recibió. Si después se anula ese recibo, la factura queda anulada otra vez, no pendiente.

**Hay que reversar un abono que no es el último del acuerdo.** Solo se puede reversar el
último, en AMS y en Financiero. Reverse primero los que se hicieron después.

**El comprobante de un abono tiene otro número.** Financiero usa el número del abono, o el
siguiente libre si la caja ya lo tenía. La página del acuerdo en AMS muestra el que tomó.

**La caja dice que AMS no responde.** No se puede recaudar con seguridad: nadie sabe si la
factura ya se pagó. Espere y pruebe de nuevo.

**La planilla de nómina no deja guardar ni anular** porque Financiero no responde. Intente
más tarde: no se puede saber si la vigencia está abierta o la nómina ya está aprobada.

**Se restauró una copia de seguridad** de AMS o de Financiero. No expida ni recaude nada
hasta que soporte compare las dos aplicaciones.

## Qué decirle a soporte

El número del documento, la fecha y el motivo que muestra la pantalla. No envíe capturas
con datos de los contribuyentes si no se las piden.
