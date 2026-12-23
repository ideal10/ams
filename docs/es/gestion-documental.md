# Gestión Documental

Módulo de Office que lleva el archivo de la entidad, desde la tabla de retención
hasta la eliminación, según el Acuerdo AGN 001 de 2024. Se portó de Financiero
(`Modules\Mipg\GestionDocumental`); las reglas de cada pantalla están explicadas
en `financiero/docs/es/mipg/`. La guía técnica completa es
[Document Management](../document-management.md).

## Activarlo

Llega apagado. Para una entidad:

1. Desplegar un Financiero que tenga `api/organization.php` (su línea `main`).
2. Migrar el tenant y correr `php artisan office:sync-permissions`.
3. `php artisan tenants:feature document-management --tenant=<id> --on` (pide
   `financiero-main-line`).
4. Dar el permiso `document_management.archive.keep` al encargado del archivo y
   escribir el número de documento de cada usuario: con él se sabe su cargo.

En Financiero se abre dentro de la misma ventana, desde Herramientas MIPG › Gestión
Documental AMS; las tablas y las ubicaciones, desde Parametrización › MIPG › Gestión
Documental AMS. Ahí no aparece la barra de navegación de AMS. Quien entra por primera vez recibe el rol de
`OFFICE_EMBED_DEFAULT_ROLE`, que por defecto es superadministrador y maneja todo el
archivo: antes de dar la opción a los funcionarios hay que poner un rol más limitado.

El archivo empieza vacío. Las pantallas de Financiero siguen funcionando con sus
propios expedientes: los dos archivos no se conocen.

## Quién ve qué

- Cada funcionario ve los expedientes de las dependencias donde tiene cargo en
  Financiero, los que abrió y los que le compartieron.
- Un expediente reservado solo lo ve quien lo abrió y a quien se le dio acceso.
- El encargado del archivo ve todos, pero no lee los reservados sin acceso.
- **Si Financiero no responde**, cada uno ve solo lo que abrió o le compartieron.

## Orden de trabajo

1. **Tablas de retención:** cargar la tabla, ponerla en vigencia y registrar el
   RUSD, sin el cual no se elimina nada.
2. **Ubicaciones** del archivo de gestión y del central.
3. **Expedientes:** abrir, agregar documentos y cerrar.
4. **Inventario:** muestra lo que ya se debe transferir o disponer.
5. **Transferencias:** la primaria va al archivo central; la secundaria, al
   histórico.
6. **Disposición final:** propuesta, 60 días hábiles de publicación,
   observaciones, acta del Comité y ejecución.

## Límites

- Hasta 500 expedientes por transferencia, por eliminación y por inventario en
  PDF. El Excel del inventario no tiene límite.
- Los formatos de la TRD, el CCD y el inventario no se han comparado con los
  anexos 3, 5 y 6 del Acuerdo.
