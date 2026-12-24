# Documentos de Calidad y Mapa de Procesos

Los procedimientos, formatos, manuales y políticas de cada proceso, con todas sus
versiones, y el mapa de los procesos de la entidad. La guía técnica es
[Quality Documents](../quality-documents.md).

En Ideal 10 están en Herramientas MIPG › Calidad AMS. Los tipos de documento y las
políticas, en Parametrización › MIPG › Calidad AMS.

## Activarlo

1. Desplegar primero Ideal 10 y después AMS.
2. Migrar la entidad y correr `php artisan office:sync-permissions`.
3. Dar el rol «Encargado de calidad» a quien administra los documentos.
4. `php artisan tenants:feature quality-documents --tenant=<id> --on`.
5. En Procesos, «Traer de Ideal 10». **Desde ahí los procesos se administran en AMS.**
6. En Documentos de Calidad, «Traer de Ideal 10».

En Ideal 10 no se borra nada: sus pantallas y tablas siguen. Pero **no se
sincronizan**: desde que se traen, hay que seguir solo en AMS.

## Las pantallas

- **Mapa de Procesos:** entradas, las cuatro clases y salidas. Clic en un proceso para
  ver su responsable y sus documentos.
- **Documentos de Calidad:** buscar, filtrar por estado y ver como lista, por proceso o
  por tipo (el listado maestro). El Excel lleva lo filtrado.
- **Un documento:** sus datos, sus versiones y lo que se puede hacer con él.
- **Historial de Cambios:** las versiones aprobadas en cada año, por mes.

## Reglas

- El código se arma solo y no cambia: prefijo del proceso, código DANE, prefijo del tipo
  y consecutivo.
- **Nueva versión** debe ser mayor que la anterior, y las anteriores se conservan.
  **Corregir** es para errores: cambia la versión actual.
- **En mejora** el documento sigue aplicando. Vuelve a vigente con la nueva versión.
- Un documento no se elimina: se deroga con un motivo y se puede restablecer.

## Al traer los de Ideal 10

- Los documentos de un proceso que ya no existe llegan sin proceso. Se les asigna con
  «Corregir».
- Algunos llegan sin versión, fecha ni responsable: Ideal 10 no los guardó y mostraba los
  de otro documento. Hay que completarlos.
