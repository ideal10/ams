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
- aislamiento de base de datos por tenant;
- inicio de sesión de Admin y gestión de tenants;
- inicio de sesión de funcionarios y puntos de entrada al portal Office;
- portal Counter (ciudadanía) y búsqueda pública de predios;
- directorio central de entidades (`entities`, gestionado en `/admin/entities`),
  con interruptores por entidad para habilitar Office y Counter y módulos de
  Office (`OfficeModule`) activables como features de Pennant;
- registros de predios, propietarios y vigencias anuales;
- configuración tributaria: estatutos, tarifas, filtros, topes, tipos de predio,
  destinos económicos, incentivos, descuentos de interés, tasas de interés y
  unidades fiscales (antes "unidades monetarias" — renombradas en todo el stack);
- cálculo de la liquidación del impuesto predial, incluyendo topes de tarifa e
  interacciones con descuentos (ver `tesoreria-impuesto-predial.md`, `../gaps.md` §1);
- flujos de facturas, estados de cuenta, generación masiva y factura de cobro
  persuasivo (aviso de cobro), incluyendo códigos de barras GS1-128;
- procesamiento de pagos electrónicos (Ecollect completamente conectado; Wompi
  parcialmente — ver `../gaps.md` §3);
- un dominio de acuerdos de pago `Agreement`/`AgreementInstallment`/
  `AgreementPayment` (acuerdos de pago por cuotas contra deuda de impuesto
  predial), alcanzable por ahora solo a través del Financiero API bridge
  (`../gaps.md` §7);
- un Financiero HTTP bridge (`../gaps.md` §6) que reemplaza el acceso directo
  entre bases de datos de AMS y financiero (el predecesor legacy de esta app,
  que sigue corriendo en paralelo bajo `financiero` para los
  dominios aún no migrados) — lecturas/escrituras de impuesto predial, lecturas
  de nómina, login por embed-token;
- plantillas PDF para documentos financieros;
- análisis y configuración de hojas de nómina en bruto para el módulo de
  Recursos Humanos a través del Financiero bridge — el análisis y aprobación
  completos de nómina permanecen intencionalmente en financiero en lugar de
  portarse a AMS 0.2 (ver `../gaps.md` §0);
- soporte de migración desde el área de trabajo DFU cuando está presente bajo
  `ams-dfu/`.

Todavía solo stub (enrutado a una página de marcador, sin funcionalidad real):
paz y salvo (`ClearanceCertificate`) y condonación de deuda/prescripción
(`Forgiveness`) — ver `../gaps.md` §2.

## Estado de la Rama Actual

La rama 0.2 está en progreso. No asumir que todo archivo existente está
terminado. Algunos directorios representan la arquitectura objetivo; otros son
áreas de retención de código legacy mientras se completa la migración.

Señales clave del estado actual:

- `app/Office` y `app/Counter` son los límites de backend previstos para los
  portales; el backend de Admin vive en el nivel superior (`app/Http`,
  `app/Models`), ya no existe `app/Admin`.
- `resources/js/admin`, `resources/js/office`, `resources/js/counter` y
  `resources/js/shared` son los límites de frontend previstos.
- `resources/js/office/pages_` y `resources/js/counter/pages_` contienen
  páginas legacy no migradas. El guión bajo al final es una etiqueta de
  advertencia.
- `routes/office/web/treasury.php` contiene rutas activas 0.2 y un bloque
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
| `app/Office` | Backend del portal Office (funcionario municipal) y lógica de negocio |
| `app/Counter` | Backend del portal Counter (ciudadanía) |
| `app/Http` | Controladores, requests y middleware de Admin, más middleware compartido y controladores base |
| `app/Models` | Modelos centrales (Admin, `Tenant`, `Entity`, `EntityLevel`, ...) |
| `app/Models/Tenant.php` | Modelo central de tenant y helper de conexión legacy |
| `app/Providers/TenancyServiceProvider.php` | Ciclo de vida del tenant |
| `bootstrap/app.php` | Registro de rutas, grupos de middleware y wiring de la app |
| `routes/admin` | Rutas web de Admin central |
| `routes/office` | Rutas web y API de Office (funcionario) |
| `routes/counter` | Rutas web de Counter (ciudadanía) del tenant |
| `resources/js/admin` | Entry Vue de Admin, layouts, páginas, tipos |
| `resources/js/office` | Entry Vue de Office, layouts, páginas, tipos |
| `resources/js/counter` | Entry Vue de Counter, layouts, páginas, tipos |
| `resources/js/shared` | Componentes, composables, plugins y tipos compartidos |
| `resources/views/*.blade.php` | Vistas raíz de Inertia por portal (`admin`, `office`, `counter`) |
| `database/migrations/2026_06_02_*` | Migración del esquema central |
| `database/migrations/tenant/2026_06_02_*` | Migración del esquema tenant |
| `tests/Admin`, `tests/Office`, `tests/Counter` | Separación de pruebas por Admin y portal |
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

El 0.2 reemplaza esto con Admin y portales separados (Office, Counter) y
modelado de dominio en inglés.
La rama vieja sigue siendo útil para revisar comportamiento aún no portado.

## Preguntas que Todo Desarrollador Nuevo Debe Responder

Antes de cambiar código, responder estas preguntas:

1. ¿Quién es dueño de este comportamiento: Admin, Office, Counter, o Shared?
2. ¿Es trabajo nuevo 0.2, parche de compatibilidad legacy, o migración de 0.1?
3. ¿El dato es del esquema central o del esquema tenant?
4. ¿El código trabaja con datos públicos/ciudadanos, datos del funcionario, o del administrador de plataforma?
5. ¿La implementación usa el nuevo modelo de dominio en inglés, o está copiando nombres 0.1 por accidente?
6. ¿Qué prueba o verificación manual demuestra que el comportamiento previsto funciona?

Si alguna respuesta no está clara, leer los docs relevantes antes de codificar.
