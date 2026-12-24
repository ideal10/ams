# Auditoría Interna (MECI)

Módulo de Office con el que la Oficina de Control Interno evalúa a la entidad:
universo, plan anual, auditorías, hallazgos, informes, planes de mejoramiento e
informes de ley. Sigue la guía de auditoría interna de Función Pública (versión 5,
julio de 2026) y su anexo de planes de mejoramiento, la Ley 87 de 1993 y el
Decreto 1083 de 2015. La guía técnica es [Internal Audit](../internal-audit.md).

En Ideal 10 está en Herramientas MIPG › MECI. Los procesos, en Parametrización ›
MIPG › Procesos.

## Activarlo

1. Desplegar primero Ideal 10, que recibe los procesos, y después AMS.
2. Migrar la entidad y correr `php artisan office:sync-permissions`.
3. **Poner un rol limitado en `OFFICE_EMBED_DEFAULT_ROLE`** y revisar los usuarios
   ya creados. Por defecto es superadministrador: un auditado vería y podría
   cambiar todo.
4. Dar los roles (jefe de control interno, auditor interno, auditado) y escribir
   el número de documento de cada usuario. Sin él, el auditado no ve nada.
5. `php artisan tenants:feature internal-audit --tenant=<id> --on`.
6. Sacar copia de `calprocesos` y correr
   `php artisan dfu:quality --tenant=<id> --user=<documento>`, primero con `--dry-run`. Desde ahí los
   procesos se administran solo en AMS.

## Orden de trabajo

1. **Universo de Auditoría:** agregar los procesos y lo demás que se pueda auditar,
   con su responsable.
2. **Plan Anual:** calificar la prioridad, escribir la capacidad y las actividades, y
   registrar el acta con la que lo aprueba el Comité.
3. **Auditorías:** crear desde el plan, escoger el equipo y escribir la planeación,
   los riesgos y las pruebas. El jefe firma el compromiso, el auditado la
   representación, y el jefe aprueba el programa.
4. **Ejecución:** pedir información, llenar los papeles de trabajo y revisarlos.
5. **Hallazgos:** comunicarlos, recibir la respuesta del auditado y confirmarlos o
   retirarlos.
6. **Plan de mejoramiento:** lo formula la unidad desde Mis Auditorías. Control
   Interno da su concepto, que no es una aprobación, y lo aprueba el Comité.
7. **Informe:** se escribe una vez y sale ejecutivo y detallado. Emitido no cambia;
   corregirlo crea otra versión.
8. **Seguimiento:** la unidad reporta avances con evidencia y Control Interno
   verifica. Al verificar la última acción se cierran el plan y la auditoría.

**Informes de Ley** crea el calendario de cada año. Las fechas marcadas como
sugeridas no salen de una norma: hay que confirmarlas.

## Reglas que más se preguntan

- Una acción dura hasta 52 semanas, o más si se justifica. Se modifica una sola vez,
  no si faltan 30 días hábiles o menos, y sin pasar de 18 meses desde que se formuló.
- Efectividad: la mitad por cumplir la meta y el plazo, la otra mitad porque el
  hallazgo no se repita.
- Un control se prueba si su diseño llega al 70 %. El valor se cambia en cada
  auditoría.
- Los planes de la Contraloría, del Archivo General y de otras fuentes se escriben a
  mano en Planes de Mejoramiento.

## Límites

- La firma en el sistema guarda usuario, fecha y texto aceptado. No es una firma
  digital certificada; las cartas se pueden imprimir y firmar a mano.
- No envía correos ni importa auditorías anteriores.
