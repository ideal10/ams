# Orientación del Proyecto

AMS es el Sistema de Administración Contable interno. Comenzó como Financiero
AMS y la versión 0.1 sigue visible en `main`. La rama activa 0.2 es un
refactor mayor que cambia tanto la estructura como el lenguaje del código.

La aplicación es propietaria. La documentación, comentarios y lenguaje interno
deben asumir un equipo privado y un producto de larga vida. Evitar redacción
de proyecto abierto.

## Alcance del Producto

AMS soporta la administración financiera de municipios u organizaciones como
tenants. El dominio más maduro actualmente es el impuesto predial.

Grupos de usuarios:

- **Administradores de plataforma:** gestionan tenants y acceso central al sistema.
- **Funcionarios del municipio:** trabajan dentro del panel interno del municipio.
- **Ciudadanos:** consultan información pública del impuesto predial y realizan pagos.
- **Procesos de fondo:** importaciones e integraciones que mantienen los datos financieros alineados con fuentes legacy o externas.

Capacidades actuales en el código:

- aprovisionamiento de tenants y asignación de dominios;
- inicio de sesión de Admin y gestión de tenants;
- inicio de sesión de funcionarios y puntos de entrada al panel Private;
- portal ciudadano y búsqueda pública de predios;
- registros de predios, propietarios y vigencias anuales;
- configuración tributaria: estatutos, tarifas, filtros, topes, tipos de predio,
  destinos económicos, descuentos de incentivo, descuentos de interés, tasas de
  interés y unidades monetarias;
- liquidación del impuesto predial;
- estados de cuenta, facturas y scaffolding de pagos;
- plantillas PDF para documentos financieros;
- generación masiva de facturas y estados de cuenta;
- análisis de nóminas para el módulo de Recursos Humanos (secundario frente a Tesorería);
- soporte de migración desde el área de trabajo DFU.

## Estado de la Rama Actual

La rama 0.2 está en progreso. No asumir que todo archivo existente está
terminado. Algunos directorios representan la arquitectura objetivo; otros son
áreas de retención de código legacy mientras se completa la migración.

Señales clave del estado actual:

- `app/Admin`, `app/Private` y `app/Public` son los límites de backend
  previstos.
- `resources/js/admin`, `resources/js/private`, `resources/js/public` y
  `resources/js/shared` son los límites de frontend previstos.
- `resources/js/private/pages_` y `resources/js/public/pages_` contienen
  páginas legacy no migradas. El guión bajo al final es una etiqueta de
  advertencia.
- `routes/private/web/treasury.php` contiene rutas activas 0.2 y un bloque
  comentado de rutas 0.1. No reactivar rutas viejas tal como están.
- Algunos métodos tienen `TODO` para brechas deliberadas, no omisiones
  accidentales.
- La rama `main` muestra el 0.1: una app mixta con nombres en español,
  `app/Http/Controllers/Tesoreria`, `app/Models/Tesoreria` y
  `resources/js/Pages`. Usarla solo como referencia de comportamiento.

## Mapa del Repositorio

Rutas de alto valor:

| Ruta | Propósito |
|---|---|
| `app/Admin` | Backend de la plataforma central / Admin |
| `app/Private` | Backend del funcionario municipal y lógica de negocio |
| `app/Public` | Backend ciudadano / público |
| `app/Http` | Middleware compartido y controladores base |
| `app/Models/Tenant.php` | Modelo central de tenant y helper de conexión legacy |
| `app/Providers/TenancyServiceProvider.php` | Ciclo de vida del tenant |
| `bootstrap/app.php` | Registro de rutas, grupos de middleware y wiring de la app |
| `routes/admin` | Rutas web de Admin central |
| `routes/private` | Rutas web y API del funcionario |
| `routes/public` | Rutas web públicas del tenant |
| `resources/js/admin` | Entry Vue de Admin, layouts, páginas, tipos |
| `resources/js/private` | Entry Vue de Private, layouts, páginas, tipos |
| `resources/js/public` | Entry Vue de Public, layouts, páginas, tipos |
| `resources/js/shared` | Componentes, composables, plugins y tipos compartidos |
| `resources/views/*.blade.php` | Vistas raíz de Inertia por subapp |
| `database/migrations/2026_06_02_*` | Migración del esquema central |
| `database/migrations/tenant/2026_06_02_*` | Migración del esquema tenant |
| `tests/Admin`, `tests/Private`, `tests/Public` | Separación de pruebas por subapp |
| `docker/deploy/` | Dockerfile de producción, Caddyfile, entrypoints |
| `.ai/guidelines/ams-internal-docs.md` | Contexto AMS para agentes de IA |

## Contexto de la Rama `main`

Usar `main` solo como contexto histórico. La versión 0.1 usaba:

- `app/Http/Controllers/Tesoreria/*`;
- `app/Models/Tesoreria/*`;
- `app/Helpers/Tesoreria/*` (especialmente `Liquidacion.php`);
- `routes/financiero/tesoreria.php`, `routes/tenant.php`, `routes/public.php`;
- `resources/js/Pages/*` y `resources/js/Layouts/*`;
- nombres en español: `Predio`, `Avaluo`, `Estatuto`, `Descuento`, `Interes`,
  `PazYSalvo`, `FacturaPredial`.

El 0.2 reemplaza esto con subapps separadas y modelado de dominio en inglés.
La rama vieja sigue siendo útil para revisar comportamiento aún no portado.

## Preguntas que Todo Desarrollador Nuevo Debe Responder

Antes de cambiar código, responder estas preguntas:

1. ¿Cuál subapp es dueña de este comportamiento: Admin, Private, Public, o Shared?
2. ¿Es trabajo nuevo 0.2, parche de compatibilidad legacy, o migración de 0.1?
3. ¿El dato es del esquema central o del esquema tenant?
4. ¿El código trabaja con datos públicos/ciudadanos, datos del funcionario, o del administrador de plataforma?
5. ¿La implementación usa el nuevo modelo de dominio en inglés, o está copiando nombres 0.1 por accidente?
6. ¿Qué prueba o verificación manual demuestra que el comportamiento previsto funciona?

Si alguna respuesta no está clara, leer los docs relevantes antes de codificar.
