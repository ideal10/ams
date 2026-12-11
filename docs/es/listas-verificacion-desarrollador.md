# Listas de Verificación para Desarrolladores

Usa estas listas de verificación al implementar o revisar trabajo de AMS.

## Incorporación de Nuevos Desarrolladores

1. Lee `./README.md`.
2. Lee `./orientacion-proyecto.md`.
3. Lee `./arquitectura.md`.
4. Lee `./nomenclatura.md`.
5. Inspecciona `bootstrap/app.php`.
6. Inspecciona `app/Models/Tenant.php`.
7. Inspecciona `routes/admin/web.php`.
8. Inspecciona `routes/office/web.php` y `routes/office/web/treasury.php`.
9. Inspecciona `routes/counter/web.php`.
10. Inspecciona `vite.config.ts`.
11. Inspecciona `resources/js/admin.ts`, `office.ts`, y `counter.ts`.
12. Inspecciona `app/Office/Services/Treasury/PropertyTaxCalculationService.php`.
13. Inspecciona `app/Office/Calculators/Treasury/PropertyTax`.
14. Compara con `main` solo después de entender la dirección de 0.2.

## Antes de Comenzar una Tarea

1. Identifica el dueño: Admin, portal Office (funcionarios), portal Counter
   (ciudadanía), o Shared.
2. Identifica si la tarea es trabajo nuevo de 0.2, mantenimiento legacy, migración, o
   compatibilidad.
3. Verifica si el área objetivo ya está migrada o todavía está bajo `pages_`.
4. Verifica los nombres de ruta y los grupos de middleware.
5. Verifica si los datos son centrales o del tenant.
6. Verifica si está involucrada la exposición de datos públicos.
7. Verifica si los nombres antiguos necesitan mapearse a los nuevos nombres de dominio.
8. Decide dónde pertenecen las pruebas.

## Agregar una Página de Treasury en Office

1. Agrega o confirma la ruta en `routes/office/web/treasury.php`.
2. Usa un controlador bajo `App\Office\Http\Controllers\Treasury`.
3. Usa `Inertia::render()` con una ruta bajo `treasury/...`.
4. Agrega la página Vue bajo `resources/js/office/pages/treasury`.
5. Importa `@/office/layouts/Default.vue`.
6. Importa componentes compartidos únicamente desde `@/shared`.
7. Agrega/actualiza los tipos de TypeScript bajo `resources/js/office/types/treasury`.
8. Usa una constante local `routePrefix`.
9. Agrega verificaciones de autorización/policy para las escrituras.
10. Agrega pruebas o documenta la verificación manual.

## Agregar una Página de Counter

1. Agrega o confirma la ruta en `routes/counter/web.php`.
2. Usa un controlador bajo `App\Counter\Http\Controllers`.
3. Usa `resources/js/counter/pages`.
4. Importa `@/counter/layouts/Default.vue`.
5. Da forma explícita a los datos para uso público.
6. No pases credenciales del tenant, notas privadas, ni datos sensibles completos del propietario.
7. Agrega un tipo de Counter si el payload difiere del de Office.
8. Verifica la página bajo un dominio/subdominio de tenant (la entidad debe
   estar activa y con Counter habilitado; si no, `EnsurePortalIsEnabled`
   responde 404).

## Agregar una Página Admin

1. Agrega o confirma la ruta en `routes/admin/web.php`.
2. Usa un controlador bajo `App\Http\Controllers` (ya no existe `App\Admin`).
3. Mantén la ruta en un dominio central.
4. Usa `auth:admin` para las rutas protegidas.
5. Usa `resources/js/admin/pages`.
6. Envuelve la página en `@/admin/layouts/AdminLayout.vue`.
7. No consultes modelos de tenant a menos que la feature inicialice tenancy
   deliberadamente.

## Agregar una Configuración de Treasury

1. Crea el modelo bajo `app/Office/Models/Treasury/PropertyTax` (nombre de clase
   sin prefijo — ver `./nomenclatura.md`).
2. Agrega traits de rango de fechas si la configuración está limitada en el tiempo.
3. Agrega relaciones a las configuraciones dependientes.
4. Agrega un controlador bajo
   `app/Office/Http/Controllers/Treasury/PropertyTax`.
5. Agrega páginas bajo
   `resources/js/office/pages/treasury/settings/<setting>`.
6. Agrega un tipo de TypeScript bajo
   `resources/js/office/types/treasury/settings`.
7. Agrega datos de factory/seeder si es necesario.
8. Agrega pruebas de cálculo si la configuración afecta el assessment.

## Agregar una Regla de Cálculo

1. Identifica el servicio propietario de la regla.
2. Evita colocar la regla en un controlador o en una página Vue.
3. Agrega o actualiza campos/configuraciones del modelo.
4. Agrega pruebas para la regla de forma aislada.
5. Agrega pruebas para la interacción con descuentos/intereses si corresponde.
6. Verifica los detalles del assessment persistidos.
7. Documenta la regla si cambia la semántica del cálculo.

## Migrar una Feature de 0.1

1. Lee los archivos de 0.1 en `main`.
2. Anota el comportamiento que se está preservando.
3. Mapea los nombres antiguos en español a los nuevos nombres de 0.2.
4. Decide si el comportamiento antiguo debe preservarse exactamente o mejorarse.
5. Coloca el código backend en Admin, Office, o Counter.
6. Coloca el código frontend en el portal correspondiente (o en Admin).
7. Crea adaptadores de compatibilidad únicamente en el límite.
8. Elimina o pon en cuarentena las páginas/rutas antiguas cuando la nueva ruta funcione.
9. Agrega pruebas en torno al comportamiento, no solo a la existencia de la clase.
10. Actualiza la documentación si la migración establece un nuevo patrón.

## Lista de Verificación de Code Review

1. ¿El código vive en el portal correcto (o en Admin)?
2. ¿Usa nombres de 0.2?
3. ¿Evita copiar la estructura de 0.1?
4. ¿Las rutas están en el archivo de rutas correcto?
5. ¿Los nombres de ruta son consistentes?
6. ¿Los datos de tenant se ejecutan bajo tenancy?
7. ¿Admin evita dependencias accidentales de tenant?
8. ¿Counter evita fugas de datos sensibles?
9. ¿Los cálculos están en servicios?
10. ¿Las pruebas se enfocan en el comportamiento riesgoso?
11. ¿Se evitan los `pages_` antiguos o las rutas legacy comentadas?
12. ¿Se actualiza la documentación si cambiaron las convenciones?

## Scopes de Commit

Al usar scopes de Conventional Commit, prefiere scopes que comuniquen el
portal (o Admin) y la capa que se está modificando:

| Scope | Uso |
| --- | --- |
| `app/backend` | código backend de Laravel compartido |
| `admin/backend` | código backend de Admin |
| `admin/frontend` | código Vue/Inertia de Admin |
| `office/backend` | código backend de Office fuera de un módulo específico |
| `office/treasury` | dominio Treasury de Office: rutas, servicios, modelos y páginas |
| `office/frontend` | código Vue/Inertia de Office fuera de un módulo específico |
| `counter/backend` | código backend de Counter |
| `counter/frontend` | código Vue/Inertia de Counter |

No uses scope cuando un mensaje corto sin scope sea más claro. No inventes un
scope demasiado específico a menos que ayude a los futuros lectores a entender
el historial de commits.

## Señales de Alerta

Investiga esto de inmediato:

- código nuevo bajo `app/Http/Controllers/Tesoreria`;
- código nuevo bajo `app/Models/Tesoreria`;
- páginas Vue nuevas bajo `resources/js/Pages`;
- páginas de Counter que importan componentes o tipos de Office;
- rutas Admin que usan modelos de tenant sin inicialización explícita del tenant;
- fórmulas de cálculo en controladores o páginas Vue;
- credenciales directas de proveedor en código frontend;
- nombres de ruta hardcodeados como strings en muchos lugares sin una constante de prefijo;
- rutas antiguas comentadas reactivadas sin migración;
- cambios silenciosos en migraciones de esquema;
- ausencia de pruebas o verificación manual para cambios en el cálculo del impuesto predial.

## Clasificación de Migración

Antes de comenzar cualquier tarea de migración 0.1 → 0.2, clasifica el trabajo:

**Migración Directa** — el comportamiento antiguo se traslada a un nuevo portal
propietario con un cambio mínimo de lógica. Ejemplo: un CRUD de configuraciones
de Tesorería se convierte en un controlador + página de configuraciones de
Treasury en Office. Trabajo esperado: renombrar clases, mover archivos,
actualizar rutas e imports, agregar pruebas.

**Reescritura de Comportamiento** — el comportamiento antiguo depende de
estructuras de 0.1 que 0.2 reemplaza intencionalmente. Ejemplo: el helper
`Liquidacion` se convierte en calculadoras de assessment + detalles de
assessment persistidos. Trabajo esperado: entender el comportamiento de 0.1 en
`main`, anotar la regla de negocio, implementar contra los nuevos
modelos/servicios, agregar pruebas de las calculadoras.

**Adaptador de Compatibilidad** — el sistema debe comunicarse temporalmente
con bases de datos antiguas, formatos externos, o sistemas de pago. Ejemplo:
importar datos legacy de `predio` hacia las nuevas
`properties`/`property_records`/`property_owners`. Trabajo esperado: aislar el
lenguaje legacy en un adaptador o importador, convertir a los nuevos modelos
lo antes posible, documentar los mapeos de campos.

**Cuarentena** — una página o proceso legacy se mantiene intencionalmente
mientras el destino no está listo. Ejemplos: `resources/js/office/pages_`,
`resources/js/counter/pages_`, rutas legacy comentadas en el archivo de rutas
de treasury. Trabajo esperado: no expandir el código en cuarentena, mantener
explícita la exposición de rutas, registrar un TODO.

## Criterios de Finalización del Refactor

Un área migrada está completa cuando:

- [ ] usa el namespace y la ubicación de frontend de 0.2;
- [ ] usa el nuevo lenguaje de dominio en inglés;
- [ ] es accesible a través del grupo de rutas del portal correcto;
- [ ] no depende de `pages_`;
- [ ] no depende de rutas legacy comentadas;
- [ ] usa servicios para flujos de trabajo no triviales;
- [ ] tiene pruebas significativas o un camino de verificación manual documentado;
- [ ] no filtra datos entre los límites de Counter/Office/Admin.
