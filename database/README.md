# Base de datos y entornos

### Estadísticas de jugadores de HQ (15/12/2026)

Instalar las dos migraciones de estadísticas antes de desplegar el reparto por MMR.
El registro público, las altas y bajas administrativas y HQ consultan esta tabla.
El MMR se calcula al leer la plantilla, sin una columna adicional.

El 15/12/2026 se aplicaron ambas migraciones en PRE y PRO, previa copia SQL gzip
verificada de cada base. Se sincronizaron y comprobaron las fichas con las inscripciones
del propio entorno. PRE registró 57 jugadores y 20 asistencias, y PRO 76 jugadores
y 107 asistencias. La habilidad inicial fue 0. No repetir el ALTER en estos entornos.

La migración inicial y el esquema crean `skill` como indicador binario con valor
predeterminado 0. Si la tabla se creó con el valor anterior 1, revisar las fichas
antes de cambiar el valor por defecto y conservar las habilidades marcadas manualmente.

Tras una copia previa, aplicar `database/migrations/2026_12_15_hq_player_stats.sql`
en instalaciones con roles, documento normalizado y control de asistencia. A continuación
aplicar una sola vez `database/migrations/2026_12_15_hq_player_stats_management.sql`
para admitir correcciones, control de versión y borrado lógico. Si ya existe la tabla
inicial, aplicar solo esta segunda migración tras comprobar sus columnas.
La tabla `hq_player_stats` se rellena al entrar en Ajustes de HQ. Las instalaciones
nuevas la incluyen en `database/schema.sql`. Ver [criterios de recuento](../docs/hq.md).

### Subidas de la galería

El límite de la aplicación es de 20 MB por imagen. La columna
`gallery_event_images.image_data` debe ser `LONGBLOB`. La conversión para
instalaciones antiguas está en `20260726_large_image_blobs.sql`. El script
también revisa la columna de Instagram. Para convertir solamente la columna
de la galería, aplicar su `ALTER TABLE` después de verificar una copia.
El servidor HTTP y PHP deben admitir una petición multipart con una imagen de
20 MB más los campos del formulario. MySQL también debe admitir el paquete
correspondiente. El navegador envía cada foto en una petición independiente.
En XAMPP local se aplicó la conversión de la galería a `LONGBLOB` con copia
verificada y se comprobó una subida HTTP de 20 MB.

### Staff de partidas (10/12/2026)

`migrations/2026_12_10_hq_staff_players.sql` crea `hq_staff_players` para guardar
el nombre, el rol de arma y el bando del staff por evento. Aplicar antes de
desplegar el código de HQ y de inscripciones. El evento elimina sus altas de
staff en cascada. El staff se contabiliza en Jugadores del HQ, fuera del aforo
de inscripciones públicas.
Aplicada en XAMPP local con copia SQL previa verificada. Se comprobó la consulta
de Jugadores para la operación 271.
Aplicada en PRE y PRO el 10/12/2026, con copias SQL gzip verificadas antes del
DDL. En cada entorno se verificaron la estructura de la tabla de staff, su vínculo
a eventos y la integridad del esquema y los datos de las 20 tablas previas.

### Compartir mapas de misiones (30/11/2026)

`migrations/2026_11_30_hq_mission_map_reveal.sql` añade `hq_missions.map_revealed`,
desactivado por defecto también para misiones existentes. Aplicar una sola vez con
copia previa después de instalar `2026_11_18_hq_mission_maps.sql` y antes de desplegar
el código de HQ. Aplicada en XAMPP local con copia verificada y conservación de las
10 filas originales. Aplicada también en PRE el 30/11/2026 con copia SQL gzip
verificada de las 20 tablas y comparación de sus datos originales.
Aplicada en PRO el 30/11/2026 mediante `scripts/migrate_hq_pro.php --apply`, con
copia SQL gzip verificada de las 20 tablas y conservación de sus datos originales.
El 10/12/2026 se confirmó en PRE y PRO que la columna existe, es obligatoria y
tiene valor predeterminado 0.
Para inspeccionar esta migración en PRE, usar `scripts/migrate_hq_pre.php --map-reveal`.

### Mapas de misiones (18/11/2026)

`migrations/2026_11_18_hq_mission_maps.sql` crea `hq_mission_maps`, con un PNG de
anotaciones por entrada del catálogo. Es independiente de `hq_maps`, que se conserva
por compatibilidad: el mapa general del HQ sigue trabajando en memoria.
La migración está aplicada en local, PRE y PRO con copia previa. El 10/12/2026 se verificó
en PRE y PRO la tabla, su clave primaria, su vínculo al catálogo y el tipo de las anotaciones.
Aplicada en PRE el 18/11/2026 mediante `scripts/migrate_hq_pre.php --apply`, tras
inspeccionar el estado y verificar una copia SQL gzip de las 19 tablas existentes.
La comprobación posterior confirmó que su esquema y sus datos siguen intactos,
incluidas las inscripciones, asistentes y notificaciones. No se importaron registros.
Aplicada en PRO el 18/11/2026 mediante `scripts/migrate_hq_pro.php --apply`, con
autorización expresa, copia SQL gzip completa validada antes del DDL y verificación
posterior de las 19 tablas anteriores. Su esquema y sus datos permanecieron intactos.
No se copiaron datos de PRE, no se duplicaron registros y no se enviaron correos.
Para instalaciones existentes, aplicar este SQL después de crear el catálogo HQ.

El entorno de este equipo es XAMPP: Apache, PHP en `D:\xampp\php\php.exe` y MySQL
compatible en `127.0.0.1:3306`. No arrancar Docker para trabajar aquí. Docker es una
alternativa descrita en [README.md](../README.md).

## Configuración

Usar [config/env.example.php](../config/env.example.php) como plantilla. No publicar credenciales.
`BURNOUT_ENV` selecciona `local`, `pre` o `pro`; si falta, se usa `default`.
`BURNOUT_ENV_FILE` permite indicar un archivo explícito.

`config/env_loader.php` carga el primer archivo existente:

1. La ruta de `BURNOUT_ENV_FILE`.
2. Las rutas privadas fuera del directorio público, calculadas según la ubicación del proyecto.
3. `config/env.php`.
4. `config/env.example.php`.

En PRE/producción conservar la configuración real fuera del directorio público. En este
equipo usar `config/env.php` con entorno `local`. No imprimir la configuración completa.

```powershell
& 'D:\xampp\php\php.exe' scripts/check_database.php
```

## Instalaciones nuevas y existentes

Para una instalación nueva, crear una base vacía e importar `database/schema.sql` mediante
phpMyAdmin o el cliente MySQL de XAMPP. Crear un administrador con una contraseña propia:

```powershell
& 'D:\xampp\php\php.exe' scripts/create_admin_user.php admin "CAMBIA_ESTA_CLAVE" "Burnout Admin"
```

En una base existente no reimportar el esquema completo: comprobar columnas, tablas y migraciones
y aplicar solo las pendientes, con copia previa. No ejecutar migraciones remotas sin autorización.
Los scripts SQL de ALTER se aplican una sola vez; no todos son idempotentes. Las peticiones web
no ejecutan DDL. El esquema completo y las migraciones deben producir estructuras compatibles.

## Roles de arma de asistentes

Cada nueva alta pública o administrativa requiere un rol por asistente: Fusilero,
Tirador Selecto, Apoyo, Francotirador o Escudo. Se guarda en `weapon_role` y se
muestra en el popup de asistentes de `admin_registros.php`. Las filas anteriores
conservan NULL y se muestran como «Sin especificar». La tabla muestra el número
de asistentes en la columna «N. ASISTENTES», separada del botón VER.

Para bases existentes, instalar `migrations/2026_11_17_registration_weapon_role.sql`
antes de desplegar el código, con copia previa. No reimportar el esquema completo.
Aplicar el SQL desde phpMyAdmin o el cliente MySQL de XAMPP, seleccionando la base
local y haciendo copia previa de `registration_attendees`. El SQL se ejecuta una
sola vez; comprobar antes si existe `weapon_role`. Establece el cotejamiento de la
conexión y reconstruye la expresión de `document_key` con caracteres hexadecimales
equivalentes para evitar conflictos de cotejamiento en MariaDB. Conserva la
normalización y la restricción única de documentos. PRE y PRO requieren autorización
específica. Aplicada y verificada en local el 17/11/2026, con copia privada previa
y conservación de los cinco asistentes existentes. No repetir el ALTER en local.

## Documentos de asistentes por partida

Desde el 09/11/2026 cada asistente incluye `event_id` y una columna generada
`document_key`: documento en mayúsculas, sin guiones, espacios ni tabulaciones o
saltos de línea ASCII. La clave única `(event_id, document_key)` impide repetir
una persona en una partida, incluso entre inscripciones distintas. Puede asistir
a otras partidas. Se conserva la clave primaria `id`; una clave foránea compuesta
garantiza que el evento del asistente coincida con el de su inscripción.

El formulario público y el alta administrativa rechazan documentos repetidos.
El servidor guarda el documento normalizado y comprueba inscripciones previas
dentro de la transacción, después de bloquear el evento. Un conflicto rechaza
la inscripción completa, sin ocupar plazas parcialmente. No se corrigen números
o letras: siguen sujetos a la validación de DNI/NIE/pasaporte.

Para instalaciones existentes, aplicar
`migrations/2026_11_09_registration_document_unique.sql` con copia previa y sin
altas concurrentes durante el despliegue. Instalar el esquema antes de activar
el PHP nuevo. No se eliminan duplicados automáticamente: resolverlos manualmente
antes de añadir la restricción. El SQL no es idempotente; si falla el último
ALTER, resolver el conflicto y reanudar solo ese ALTER. Para XAMPP local:

```powershell
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_local.php
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_local.php --apply
& 'D:\xampp\php\php.exe' scripts/check_registration_documents.php
node scripts/check_registration_documents.js
```

La herramienta local inspecciona sin argumentos; `--apply` verifica una copia
JSON privada con esquema y datos de eventos, inscripciones y asistentes antes
del DDL. Rechaza otros entornos y detecta duplicados sin mostrar documentos.
La prueba PHP usa datos ficticios y rollback (puede avanzar AUTO_INCREMENT).
PRE y PRO requieren aplicar su migración con autorización específica. La herramienta
independiente `scripts/migrate_registration_documents_remote.php` selecciona
explícitamente el destino y rechaza conexiones coincidentes con otros entornos:

```powershell
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pre
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pro
# Solo tras autorización del entorno correspondiente:
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pre --apply
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pro --apply
```

Sin `--apply` solo inspecciona. Si encuentra documentos repetidos, aborta y
muestra únicamente identificadores de evento, inscripción y asistente, sin
documentos ni nombres. No resuelve duplicados automáticamente ni permite
eliminar filas. `--apply` bloquea temporalmente las tablas durante la copia y el
DDL, crea y lee una copia SQL gzip completa en el directorio temporal privado,
incluidos los datos binarios, y conserva un manifiesto de integridad. Después
comprueba la expresión generada, índices, clave foránea, coherencia del evento
y conservación de los datos originales. Repetir la inspección no repite el DDL.
`--verify-backup=RUTA_PRIVADA.sql.gz` compara el contenido actual de las columnas
originales con la copia sin restaurarla ni ejecutar sus sentencias.

El 09/11/2026 se aplicó esta migración en PRE y PRO por petición del usuario,
con copias SQL gzip verificadas de las 19 tablas de cada entorno. PRE tenía
13 asistentes y ningún duplicado; se comprobó que los datos originales
coincidieran con su copia. La primera inspección de PRO detectó un grupo
duplicado y se detuvo sin cambios. Después de que el usuario corrigiera el
documento, se confirmó que sus 80 asistentes no tenían duplicados ni huérfanos
y se completó la migración. Se verificaron la columna generada, la unicidad por
partida, la clave foránea y la conservación de los datos originales de las
19 tablas. No se eliminaron asistentes durante las migraciones. Las copias y
manifiestos quedan en el directorio temporal privado, fuera del repositorio.
Las herramientas locales mantienen sus restricciones originales.

## Tablas HQ

### Reparto de jugadores

`migrations/2026_11_17_hq_players.sql` añade `registrations.hq_team`
(`alpha`/`bravo`, Alpha por defecto). Instalar una sola vez, con copia previa y antes
de subir el código nuevo. Es independiente de `team_name` y asigna siempre todos
los asistentes de la inscripción al mismo equipo. El esquema completo la incluye.
Aplicada en XAMPP local el 17/11/2026, con copia JSON privada de esquema y datos de
inscripciones verificada antes del ALTER y comparación de las siete filas originales
después. Los despliegues en PRE y PRO están documentados más abajo.

### Asistencia de jugadores

`migrations/2026_12_14_hq_player_absences.sql` añade
`registration_attendees.hq_absent`. Los asistentes existentes se consideran
presentes por defecto. Aplicar una sola vez, con copia previa y antes de desplegar
el código de asistencia. El bando sigue asociado a la inscripción.
Aplicada en XAMPP local con copia previa y verificación de los datos existentes.
Aplicada en PRE y PRO el 14/12/2026. En cada entorno se verificó la copia SQL gzip
antes del cambio y se comprobó la integridad de las 21 tablas y el valor inicial
de asistencia de los registros existentes.

### Funciones de jugadores

`migrations/2026_11_17_hq_player_tactical_role.sql` añade
`registration_attendees.tactical_role` (`TL`, `Ingeniero` o NULL para Sin función).
Es independiente del rol de arma y no interviene en el reparto por puntos. Se
conserva al mover la inscripción entre equipos. Instalar una sola vez con copia
previa, después de la migración de roles de arma y antes de desplegar este código.
Aplicada en XAMPP local el 17/11/2026: copia privada de esquema y datos verificada y
comparación de los 25 asistentes originales tras el ALTER. Ver los despliegues PRE y PRO más abajo.

`migrations/2026_11_18_hq_player_functions.sql` amplía ese ENUM conservando `TL`
e `Ingeniero` y añadiendo `Radio Operator` y `Segundo TL`. Requiere la migración
anterior. Aplicada en local el 18/11/2026 con copia privada verificada antes del
ALTER y comparación de los 25 asistentes y funciones originales después.
Ver los despliegues PRE y PRO más abajo.

`migrations/2026_11_18_hq_player_medic.sql` añade `Medico` al ENUM de funciones
(etiqueta visible «Médico»), conservando las cuatro opciones anteriores. Aplicada
en local el 18/11/2026 con copia privada verificada y comparación posterior de
los 25 asistentes y funciones existentes. Ver los despliegues PRE y PRO más abajo.

### Despliegue de roles y jugadores en PRE (18/11/2026)

Las cinco migraciones del 17 y 18 de noviembre se aplicaron en PRE por autorización
del usuario: rol de arma, equipo HQ por inscripción y las tres ampliaciones de
funciones. Se creó y leyó una copia SQL gzip completa de las 19 tablas, con datos
binarios y manifiesto de integridad en el directorio temporal privado del equipo,
fuera del repositorio. Antes del DDL se comparó la copia con la base; después se
verificaron los tipos, la conservación de todos los datos originales, los esquemas
de tablas ajenas al cambio y nuevamente el contenido de la copia.

La herramienta reutiliza el procedimiento remoto de documentos con `--player-roles`
y selección explícita del entorno. Para aplicar en PRO requiere además
`--confirm-production` y autorización expresa; sin `--apply` solo inspecciona:

```powershell
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pre --player-roles
# Solo con autorización para PRE y tras revisar la inspección:
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pre --player-roles --apply
```

Sin `--apply` solo inspecciona. Ya están instaladas: no repetir DDL manualmente.
La configuración local no cambia. La aplicación posterior en PRO se detalla abajo.

### Despliegue de roles y jugadores en PRO (18/11/2026)

Las cinco migraciones se aplicaron en PRO con autorización expresa del usuario,
después de inspeccionar su estado y revisar que contienen únicamente cambios de
esquema. Antes del DDL se creó y verificó una copia SQL gzip de las 19 tablas,
incluidos binarios, y un manifiesto privado de integridad. Después se verificaron
las columnas, índices y claves foráneas, se compararon los datos originales de
todas las tablas y se volvió a comparar el contenido completo de la copia.
Se conservaron exactamente las 47 inscripciones y los 86 asistentes existentes.
No se insertaron registros, se enviaron correos ni se copiaron datos desde PRE.

```powershell
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pro --player-roles
# Solo con autorización expresa de PRO; ya aplicadas, no repetir manualmente:
& 'D:\xampp\php\php.exe' scripts/migrate_registration_documents_remote.php --environment=pro --player-roles --apply --confirm-production
```

La réplica anterior de 18 inscripciones y 41 jugadores del evento 5 de PRO al
evento 10 de PRE fue una operación puntual, sin script de importación persistente
en el repositorio. No forma parte de ninguna migración ni se vuelve a ejecutar.

### Estructura de operaciones

| Tabla | Contenido y conservación |
| --- | --- |
| `hq_operations` | Una operación por evento; `event_id` es único y puede quedar NULL si se elimina el evento |
| `hq_access` | Hash del código por equipo; renovarlo revoca sus sesiones |
| `hq_missions` | Copia del nombre y guion asignados, equipo, estado, recepción, origen y orden |
| `hq_messages` | Historial de chat por operación/equipo; remitente determinado por servidor |
| `hq_mission_catalog` | Catálogo global, categoría, hash de contenido y disponibilidad |
| `hq_mission_categories` | Lista independiente de categorías para filtros y creación/edición |
| `hq_maps` | Anotaciones PNG transparentes en MEDIUMBLOB, una fila por operación |

Eliminar un evento conserva la operación y sus datos HQ con `event_id = NULL`. Esas operaciones
no se reasignan ni se ofrecen en el selector. Eliminar físicamente una operación sí tiene
borrado en cascada, por lo que la aplicación no ofrece esa acción.

Las misiones nuevas se guardan como `draft` (Pendiente). Otros estados: `active`,
`completed` y `failed`. `deleted` permanece en el esquema para filas antiguas.
Eliminar desde Gestionar guion borra la fila asignada. Reiniciar vuelve a
`draft` y limpia `acknowledged_at`. Solo una misión por equipo/operación puede iniciarse
mediante la API; la regla se serializa bloqueando primero la operación, no mediante un ENUM.

Borrar del catálogo significa `is_available = 0`, nunca DELETE. El vínculo de las misiones
asignadas y sus textos se conservan. Los duplicados exactos usan SHA-256 de título, salto de
línea y guion; las variantes se mantienen. Crear un guion manual con contenido idéntico puede
reutilizar y reactivar una entrada existente. Editar nombre, guion y categoría es transaccional.
`mission_type` es histórico: la interfaz clasifica solo por categoría y no lo modifica.

Desde el 04/11/2026 las categorías se leen de `hq_mission_categories`, incluso si no
tienen misiones. Para añadir una, ejecutar manualmente en el entorno deseado:

```sql
INSERT INTO hq_mission_categories (name) VALUES ('Nueva categoría');
```

`name` es único y admite hasta 80 caracteres. Recargar HQ para actualizar los desplegables.
«Sin clasificar» corresponde al valor vacío del catálogo, no a una fila de categorías.
No renombrar categorías en uso sin actualizar también `hq_mission_catalog.category`
en una misma transacción. No hay interfaz de gestión de categorías.

La migración `2026_11_04_hq_mission_categories.sql` crea la lista, conserva categorías
previas y clasifica las 45 misiones por su hash exacto, sin cambiar títulos ni guiones.
Se aplicó y verificó en local, PRE y PRO el 04/11/2026. En ambos remotos se comprobó
la coincidencia exacta de las 45 misiones, se creó y leyó una copia SQL gzip de todas
las tablas antes del DDL y se verificó que solo cambiaran las categorías previstas.
El resto de tablas conservó su esquema y datos. Las copias quedan en el directorio
temporal privado del equipo, fuera del repositorio.
El esquema completo ya la incluye. Para revisar o aplicar exclusivamente en XAMPP local:

```powershell
& 'D:\xampp\php\php.exe' scripts/update_hq_categories_local.php
& 'D:\xampp\php\php.exe' scripts/update_hq_categories_local.php --apply
```

La herramienta compara ambos documentos con el catálogo, exige coincidencia exacta,
guarda y verifica una copia JSON previa en el directorio temporal y actualiza los datos
en transacción. No usarla como prueba rutinaria: `--apply` reasigna esas categorías.

Para esta migración concreta en PRE o PRO se utiliza `--categories` en las herramientas
del entorno. Sin `--apply` solo inspeccionan; con `--apply` requieren autorización
expresa del entorno correspondiente y hacen copia completa antes de modificarlo:

```powershell
& 'D:\xampp\php\php.exe' scripts/migrate_hq_pre.php --categories
& 'D:\xampp\php\php.exe' scripts/migrate_hq_pro.php --categories
# Solo con autorización; ya aplicadas el 04/11/2026:
& 'D:\xampp\php\php.exe' scripts/migrate_hq_pre.php --categories --apply
& 'D:\xampp\php\php.exe' scripts/migrate_hq_pro.php --categories --apply
```

Estas opciones comparten `scripts/migrate_hq_categories.php`. Si el catálogo cambia
durante la copia se aborta antes de actualizar los datos. Una segunda inspección
verifica la instalación sin repetir el SQL. El modo sin `--categories` conserva el
procedimiento de las siete migraciones HQ anteriores.

Los mapas admiten data URLs PNG limitadas a 4.000.000 bytes y dimensiones máximas de
2000 × 2000. El guardado no mezcla cambios de varios administradores: prevalece el último.
Incluir las seis tablas HQ y las imágenes de galerías/Instagram en las copias de seguridad.

## Migraciones HQ para instalaciones existentes

Aplicar en este orden, omitiendo las que ya estén instaladas:

| Orden | Archivo | Cambio |
| --- | --- | --- |
| 1 | `2026_10_30_add_hq.sql` | Operaciones, accesos, misiones y mensajes |
| 2 | `2026_10_30_link_hq_events.sql` | Relación única con eventos; conserva operaciones antiguas sin evento |
| 3 | `2026_11_02_add_hq_mission_catalog.sql` | Catálogo inicial de 45 misiones, origen y vínculo en las asignadas |
| 4 | `2026_11_03_hq_deleted_missions.sql` | Estado `deleted` en misiones asignadas |
| 5 | `2026_11_03_add_hq_maps.sql` | Persistencia del mapa por operación |
| 6 | `2026_11_03_hq_mission_order.sql` | `sort_order`, conservando inicialmente el orden anterior |
| 7 | `2026_11_03_hq_mission_classification.sql` | Categoría y campo histórico `mission_type` |

El esquema nuevo ya incluye todos estos cambios. Las siete migraciones HQ están aplicadas
en XAMPP local, PRE y PRO. PRE se actualizó el 03/11/2026 tras autorización expresa, con copia
SQL comprimida de las 12 tablas previas. Se verificaron las seis tablas HQ, las claves foráneas,
los estados, las 45 misiones y sus hashes. Las pruebas de escritura se revirtieron con rollback
y la comparación de las tablas previas confirmó que sus datos y estructura se conservaron.
Los INSERT de prueba pueden avanzar contadores AUTO_INCREMENT, aunque sus filas se reviertan.
PRO se actualizó posteriormente el mismo 03/11/2026, también con autorización expresa,
copia SQL gzip de sus 12 tablas previas y comprobación de la copia antes del primer SQL.
Se verificaron las seis tablas HQ, las seis claves foráneas, las 45 misiones y sus hashes,
los estados y las escrituras de mapa/chat/misiones mediante rollback. Se conservaron los
datos y estructura de las tablas previas. Una segunda inspección detectó las siete migraciones
como instaladas, sin repetirlas. Para cualquier instalación pendiente hacer copia previa,
aplicar solo los SQL necesarios y subir también los PHP/JS/CSS.

## Comprobaciones y mantenimiento

```powershell
& 'D:\xampp\php\php.exe' scripts/check_hq.php
& 'D:\xampp\php\php.exe' scripts/check_http_security.php
node scripts/check_hq_catalog_tables.js
node scripts/check_hq_map_state.js
node scripts/check_rate_limit_concurrency.js
```

`check_hq.php` solo admite configuración local, utiliza Apache y las sesiones de XAMPP,
crea datos ficticios y los elimina. `--install-local` aplica antes las migraciones que falten:
revisar el estado y hacer copia completa antes de usarlo. El instalador guarda además una
copia SQL de `hq_missions` antes de instalar catálogo o estado eliminado; esa copia no
sustituye el backup completo de la base.

`scripts/reset_hq_pending.php` es una utilidad CLI exclusivamente local: guarda una copia
JSON de las misiones activas en el directorio temporal y las devuelve a Pendiente. No
invocarla como comprobación ni ejecutarla durante una partida en marcha.

Los límites de solicitudes de `config/rate_limit.php` actualizan contadores bajo bloqueo
transaccional. Las sesiones administrativas y de enlace no exigen tablas ni migraciones nuevas
por la revisión de seguridad. Detalle funcional: [docs/hq.md](../docs/hq.md).

### Herramienta específica de PRE

`scripts/migrate_hq_pre.php` usa explícitamente la conexión `pre` de `config/env.php`, sin
cambiar el entorno de la aplicación. Sin argumentos inspecciona las migraciones pendientes.
Con `--apply`, y únicamente con autorización para modificar PRE, guarda una copia SQL gzip
en el directorio temporal privado, aplica las migraciones pendientes y verifica el resultado.
No ejecutar esta opción como una prueba rutinaria. No utiliza la conexión PRO ni elimina
misiones activas; no sustituye las pruebas HTTP o de navegador del sitio desplegado.

### Herramienta específica de PRO

`scripts/migrate_hq_pro.php` fija `BURNOUT_ENV=pro` solo para su proceso y lee la conexión
`pro` de `config/env.php`, sin imprimir credenciales. Rechaza un destino coincidente con local
o PRE. Sin argumentos inspecciona. `--apply` requiere autorización explícita de producción:

1. Comprueba que las tablas previas sean InnoDB y crea una copia SQL gzip en el directorio
   temporal privado, conservando campos binarios y valores de columnas con DEFAULT_GENERATED.
2. Verifica las escrituras y lee la copia completa antes de ejecutar las migraciones pendientes.
3. Comprueba columnas, claves, unicidad de evento, estados y catálogo.
4. Prueba las escrituras en una transacción con rollback y compara los datos y estructura previos.

No ejecutarlo como comprobación rutinaria, ni repetir DDL tras un fallo sin inspeccionar el
estado. Las pruebas pueden avanzar AUTO_INCREMENT, aunque sus filas no persistan. La copia
no se guarda en el repositorio. Esto verifica la base de datos, no el sitio PRO en navegador.
