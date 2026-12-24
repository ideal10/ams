# Documentación Interna de AMS

AMS significa Accounting Management System (Sistema de Administración Contable).

Esta es la documentación interna para desarrolladores del sistema AMS. No está
escrita como un README de proyecto abierto. Su propósito es mantener coherencia
en las decisiones de implementación mientras avanza el refactor 0.2.

La rama activa es el trabajo en progreso de 0.2. La forma 0.1 puede inspeccionarse
en `main`, pero el trabajo nuevo debe seguir la arquitectura 0.2 salvo que la
tarea sea explícitamente de mantenimiento en un área no migrada.

## Empezar Aquí

Leer estos archivos en orden al incorporarse al proyecto:

1. [Orientación del Proyecto](./orientacion-proyecto.md)
1. [Arquitectura](./arquitectura.md)
1. [Instalación para Desarrollo Local](./instalacion.md)
1. [Desarrollo Local](./desarrollo-local.md)
1. [Nomenclatura](./nomenclatura.md)
1. [Tesorería e Impuesto Predial](./tesoreria-impuesto-predial.md)
1. [Tesorería: Industria y Comercio](./tesoreria-industria-comercio.md)
1. [Despliegue](./despliegue.md)

## Documentación Adicional

- [Guía de Backend](./guia-backend.md)
- [Guía de Frontend](./guia-frontend.md)
- [Datos, Tenancy y Sistemas Legacy](./datos-tenencia-legado.md)
- [Pruebas y Verificación](./pruebas-y-verificacion.md)
- [Estado Actual](./estado-actual.md)
- [Brechas](./brechas.md)
- [Historial de Refactorización](./historial-refactorizacion.md)
- [Listas de Verificación para Desarrolladores](./listas-verificacion-desarrollador.md)
- [Puente Financiero](./puente-financiero.md)
- [Guía de tesorería: AMS y Financiero](./guia-tesoreria-financiero.md) (para funcionarios)
- [Gestión Documental](./gestion-documental.md)
- [Auditoría Interna (MECI)](./auditoria-interna.md)
- [Documentos de Calidad y Mapa de Procesos](./documentos-calidad.md)

Para temas más avanzados sin traducción, los documentos en inglés son la
referencia primaria:

- [AI Agent Integration](../ai-agent-integration.md)
- [Property Tax AMS Migration Plan](../property-tax-ams-migration-plan.md)

## Límite de Documentación

La carpeta `docs/` es la guía interna para la dirección 0.2. Cuando el código y
la documentación contradigan:

1. Priorizar el código actual como verdad de comportamiento.
2. Priorizar `docs/` para la dirección e intención del 0.2.
3. Actualizar los docs cuando un patrón nuevo se vuelva autoritativo.

## Qué es AMS

AMS es una aplicación Laravel + Vue para la administración financiera municipal
u organizacional. El dominio más maduro actualmente es tesorería, específicamente
la gestión del impuesto predial unificado.

Grupos de usuarios principales:

- **Administradores de plataforma:** gestionan municipios (tenants) y el acceso central.
- **Funcionarios del municipio:** trabajan dentro del panel de cada municipio (portal Office).
- **Ciudadanos:** consultan información pública de predios y realizan pagos (portal Counter).
- **Procesos de fondo:** importaciones e integraciones con sistemas legacy.

Capacidades actuales:

- aprovisionamiento de municipios (tenants) y asignación de dominios;
- directorio de entidades (`entities`) con portales Office y Counter activables por entidad;
- inicio de sesión de administrador y gestión de municipios;
- panel de funcionarios y flujos de tesorería;
- portal ciudadano con búsqueda de predios e impuesto predial;
- registros de predios, propietarios e histórico por vigencia;
- configuración tributaria: estatutos, tarifas, filtros, topes, descuentos, intereses;
- liquidación de impuesto predial;
- estados de cuenta y facturas prediales en PDF;
- generación masiva de facturas y estados de cuenta;
- integración con pasarelas de pago (Wompi, Ecollect);
- importación y migración desde el sistema legacy Financiero.

## Regla No Negociable

No agregar código 0.2 nuevo a la estructura mixta 0.1.

Usar los límites de Admin y de cada portal:

- operaciones centrales de plataforma (Admin) → `app/Http`, `app/Models` y `resources/js/admin`;
- operaciones del funcionario municipal (portal Office) → `app/Office` y `resources/js/office`;
- operaciones ciudadanas (portal Counter) → `app/Counter` y `resources/js/counter`;
- utilidades compartidas de frontend → `resources/js/shared`.

Usar el lenguaje de dominio en inglés para código nuevo:

- `Treasury`, no `Tesoreria`;
- `Property`, no `Predio`;
- `PropertyRecord`, no `PredioInformacion` ni `Avaluo`;
- `PropertyOwner`, no `PredioPropietario`.

Los términos en español pueden existir en código no migrado. No copiar esos
nombres a código nuevo salvo que la tarea sea un adaptador de compatibilidad
explícito.
