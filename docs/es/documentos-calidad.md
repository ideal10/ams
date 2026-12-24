# Documentos de Calidad y Mapa de Procesos

Los procedimientos, formatos, manuales y políticas de cada proceso, con todas sus
versiones, y el mapa de los procesos de la entidad. La guía técnica es
[Quality Documents](../quality-documents.md).

En Ideal 10 están donde estaban las pantallas antiguas: en Herramientas MIPG, Procesos ›
Documentos de Calidad, y Reportes › Mapa Procesos e Historial de Cambios. Los tipos de
documento y las políticas, en Parametrización › MIPG › Tipo de Documento.

## Activarlo

1. Desplegar primero Ideal 10 y después AMS.
2. Migrar la entidad y correr `php artisan office:sync-permissions`.
3. Dar el rol «Encargado de calidad» a quien administra los documentos.
4. `php artisan tenants:feature quality-documents --tenant=<id> --on`.
5. Traer los datos. Es un paso interno, sin botón en las pantallas:

```bash
vendor/bin/sail artisan dfu:quality --tenant=<id> --dry-run
vendor/bin/sail artisan dfu:quality --tenant=<id> --user=<documento>
vendor/bin/sail artisan dfu:quality --tenant=<id> --verify
```

Trae los procesos, los documentos y sus archivos, y se puede repetir. **Desde ahí los
procesos se administran en AMS.** Con `--dry-run` no guarda nada, ni aquí ni en Ideal
10. Lo que haya que revisar queda en `dfu_migration_log`, y el comando termina con
código 2.

En Ideal 10 no se borra nada: sus pantallas y tablas siguen. Pero **no se
sincronizan**: desde que se traen, hay que seguir solo en AMS.

## Las pantallas

- **Mapa de Procesos:** un diagrama con las entradas y salidas a los lados, los procesos
  misionales en el centro entre los estratégicos y los de apoyo, y la evaluación debajo. Clic en un proceso para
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
