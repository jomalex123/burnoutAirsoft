# Burnout Airsoft

Aplicación web de Burnout Airsoft para presentar el equipo y el campo, consultar partidas, gestionar inscripciones y mostrar galerías de eventos. Incluye un panel privado de administración y una integración con Instagram.

El entorno local habitual del proyecto utiliza **XAMPP**: Apache y MySQL locales, configuración en `config/env.php` y acceso mediante `http://localhost/burnoutAirsoft/`. Las instrucciones de Docker se conservan como alternativa.

## Funcionalidades

- Páginas públicas de inicio, equipo, campo, normativa y privacidad.
- Calendario de partidas con turnos de mañana, tarde y noche, aforo y asistentes inscritos.
- Inscripción a partidas con varios asistentes, validación y notificaciones por correo.
- El límite de intentos de inscripción por IP y correo se omite en el entorno `local` para facilitar pruebas. Se mantiene en PRE y PRO; el entorno se obtiene de `BURNOUT_ENV` o de `default` en la configuración.
- Rol de arma obligatorio por asistente, visible en el popup de administración; total de asistentes por inscripción en la columna «N. ASISTENTES». Las inscripciones anteriores muestran «Sin especificar».
- Control de documentos repetidos dentro de una inscripción y entre inscripciones de la misma partida, con normalización y restricción única en MySQL. Una persona puede inscribirse en otras partidas.
- Galerías por evento con imágenes administrables.
- La galería admite hasta 20 MB por imagen y envía las selecciones múltiples de una en una, con recuento y errores por archivo.
- Publicaciones de Instagram en la página «Nosotros», con carga adicional y visualización en modal.
- Administración de partidas, registros, galerías y contenido de la normativa.
- Comunicados desde Gestionar Partidas: elegir evento, escribir asunto y mensaje y enviarlo individualmente al correo principal de cada inscripción. Los listados de Borrar evento y Enviar comunicado muestran 5 eventos por página, ordenados por fecha descendente. Solo Borrar evento muestra el aforo.
- HQ por partida: mapa temporal en memoria, misiones secuenciales, catálogo y canales Alpha/Bravo.
- Jugadores en HQ permite mover inscripciones completas entre Alpha y Bravo y equilibra puntos, roles, número de jugadores y MMR. Cada jugador aporta 1 de MMR, más 0,25 por estrella y 0,25 desde la cuarta partida jugada. La asignación se guarda por partida.
- El enlace HQ muestra los jugadores en un panel plegable. Al pulsar un nombre, un popup con cinco iconos permite asignar Team Leader, Ingeniero, Radio Operator, Segundo TL o Médico a sus propios jugadores, sin modificar armas ni puntuaciones. Las filas con función se resaltan suavemente.
- El enlace incluye un mapa de solo lectura debajo de Misiones, con zoom y pantalla completa. La sección de chat se llama Canales tanto en el enlace como en administración.
- Los mapas comparten el componente `config/map_component.php`, `assets/js/map.js` y `assets/css/map.css`, con modos de edición y lectura y estado independiente por instancia.
- Consulta, filtrado, ordenación, eliminación y exportación CSV/PDF de inscripciones, además de reenvío de notificaciones.

## Tecnologías

| Área | Implementación |
| --- | --- |
| Backend | PHP procedural con Apache; local XAMPP, alternativa Docker con PHP 8.3 |
| Base de datos | MySQL compatible y PDO con consultas preparadas; Docker alternativo con MySQL 8.4 |
| Frontend | HTML, CSS propio y JavaScript nativo con jQuery 3.7.1 |
| Interacciones | Anime.js, Swiper y librerías locales de galería |
| Exportación PDF | PDFLib en el navegador |
| HQ | Canvas 2D, Pointer Events, Fullscreen API, Fetch y JSON; mapa en memoria y misiones, accesos, catálogo y chat en MySQL |
| Pruebas | Scripts PHP (cURL/DOM) y Node.js integrado, sin dependencias npm |
| Desarrollo local | Apache/PHP/MySQL de XAMPP; Docker es una alternativa |

El diagnóstico local del 03/11/2026 detectó PHP 8.0.30. Es compatible con la sintaxis actual,
pero esa rama está fuera de soporte: planificar una actualización a una
[rama con soporte de PHP](https://www.php.net/supported-versions.php). No se ha actualizado XAMPP.

El proyecto no utiliza framework de aplicación, Composer, npm ni un proceso de compilación del frontend. Las librerías se incluyen directamente desde `assets/`.

## Estructura

```text
burnoutAirsoft/
├── AGENTS.md                   # Instrucciones para agentes de desarrollo
├── context.md                  # Contexto y convenciones del proyecto
├── index.html                  # Inicio
├── burnout.html                # Equipo e integración de Instagram
├── campo.html                  # Información del campo
├── partidas.html               # Calendario público
├── registro.html               # Interfaz de inscripción
├── registro.php                # Flujo dinámico y procesamiento de inscripciones
├── galeria_eventos.html        # Álbumes por evento
├── galeria.html                # Fotos del álbum seleccionado y visor Unite Gallery
├── normativa.html              # Normativa pública y contenido editable
├── privacidad.html             # Política de privacidad
├── admin*.php                  # Páginas de administración
├── events.php                  # Datos públicos de partidas
├── gallery_items.php           # Datos públicos de galerías
├── gallery_event_image.php     # Imágenes de galerías de eventos
├── instagram_feed.php          # Feed de Instagram
├── instagram_image.php         # Imágenes de Instagram almacenadas
├── assets/
│   ├── css/                    # Estilos globales, por página y librerías
│   └── js/                     # Scripts propios y librerías
├── config/                     # Entornos, PDO, autenticación y funciones compartidas
├── database/
│   ├── schema.sql              # Esquema para instalaciones nuevas
│   ├── migrations/             # Cambios para bases existentes
│   └── README.md               # Documentación de base de datos y entornos
├── images/resources/           # Logos e imágenes del sitio
├── scripts/                    # Utilidades de administración y sincronización
├── docker/                     # Configuración del entorno Docker
├── Dockerfile
├── docker-compose.yml
└── .htaccess                   # Protección de archivos y cabeceras HTTP
```

## Puesta en marcha con XAMPP

1. Situar el proyecto dentro de `htdocs`, por ejemplo en `D:\xampp\htdocs\burnoutAirsoft`.
2. Activar Apache y MySQL y comprobar que PHP tiene PDO y `pdo_mysql` disponibles.
3. Crear una base de datos e importar `database/schema.sql` mediante phpMyAdmin o el cliente MySQL.
4. Copiar `config/env.example.php` a `config/env.php` y ajustar la conexión `local` con los datos de esa base. Mantener `default` en `local` o seleccionar el entorno mediante `BURNOUT_ENV`.
5. Comprobar que no haya una configuración privada de mayor prioridad que sustituya el archivo local; el orden de carga se describe abajo.
6. Crear el administrador desde la raíz:

   ```powershell
   php scripts/create_admin_user.php admin "CAMBIA_ESTA_CLAVE" "Burnout Admin"
   ```

   Si PHP no está en el `PATH`, utilizar la ruta del ejecutable de XAMPP:

   ```powershell
   & 'D:\xampp\php\php.exe' scripts/create_admin_user.php admin "CAMBIA_ESTA_CLAVE" "Burnout Admin"
   ```

7. Abrir [http://localhost/burnoutAirsoft/](http://localhost/burnoutAirsoft/) y entrar al panel mediante `admin.php`.

Apache debe permitir las directivas de `.htaccess` y disponer de los módulos correspondientes para aplicar las cabeceras de seguridad.

## Puesta en marcha con Docker

Requisitos: Docker y Docker Compose. Ejecutar los comandos desde la raíz del repositorio.

1. Revisar `docker-compose.yml` y la configuración local de `docker/env.php`. La conexión de PHP dentro de Docker debe utilizar `db` como host y coincidir con la base y el usuario definidos en el servicio MySQL.
2. Comprobar que los puertos locales `8080` y `3306` están disponibles. Si MySQL de XAMPP ya ocupa `3306`, detener ese servicio o ajustar el puerto publicado de Docker.
3. Construir y arrancar los servicios:

   ```sh
   docker compose up -d --build
   ```

4. Abrir [http://localhost:8080](http://localhost:8080).
5. Crear un administrador con una contraseña propia:

   ```sh
   docker compose exec web php scripts/create_admin_user.php admin "CAMBIA_ESTA_CLAVE" "Burnout Admin"
   ```

6. Acceder a [http://localhost:8080/admin.php](http://localhost:8080/admin.php).

El esquema se importa automáticamente en la primera inicialización del volumen MySQL. Los datos persisten en el volumen `burnoutairsoft_mysql_db`; reiniciar los contenedores no vuelve a importar el esquema.

Comandos de uso habitual:

```sh
docker compose ps
docker compose logs --tail=100 web
docker compose logs --tail=100 db
docker compose down
```

`docker compose down` detiene los servicios y conserva el volumen de datos.

## Configuración y entornos

La configuración es un archivo PHP que devuelve un array. Usar `config/env.example.php` como plantilla, sin publicar credenciales ni tokens reales.

- `BURNOUT_ENV`: selecciona `local`, `pre` o `pro`. Si no está definido, se utiliza `default` del archivo de configuración.
- `BURNOUT_ENV_FILE`: permite indicar una ruta explícita al archivo de configuración.
- `connections`: parámetros de MySQL por entorno.
- `mail`: configuración de correo por entorno.
- `instagram`: configuración de la integración y su sincronización.

`config/env_loader.php` utiliza el primer archivo existente de esta búsqueda:

1. Ruta indicada en `BURNOUT_ENV_FILE`.
2. Rutas privadas calculadas según el directorio del proyecto: para `httpdocs`, `../private/env.php`; para `burnoutairsoft.com`, `../private/burnoutairsoft/env.php`; en otros directorios se prueban ambas rutas privadas, empezando por la de `burnoutairsoft`.
3. `config/env.php`.
4. `config/env.example.php`.

En PRE y producción, guardar la configuración real fuera del directorio público. Docker selecciona su archivo local mediante `BURNOUT_ENV_FILE` en Compose.

### Correo

Revisar `config/mail.php` y la sección `mail` de la plantilla para configurar el envío y, cuando corresponda, el servidor SMTP. La plantilla desactiva el correo en local. Las notificaciones de inscripción tienen auditoría y posibilidad de reenvío desde administración.

### Instagram

La integración utiliza los archivos `instagram_feed.php`, `instagram_image.php`, `assets/js/instagram_gallery.js` y el script de sincronización. La base de datos contiene tablas de caché para publicaciones, imágenes y estado de sincronización.

Configurar la sección `instagram` con los parámetros de la cuenta y la API necesarios. Con la integración configurada, ejecutar:

```sh
docker compose exec web php scripts/sync_instagram_gallery.php
```

En un entorno con PHP local:

```sh
php scripts/sync_instagram_gallery.php
```

El script puede ejecutarse desde una tarea programada del servidor. Esa tarea debe utilizar una versión de PHP con PDO y `pdo_mysql`, y acceder al archivo de configuración del entorno correcto. Mantener la verificación SSL activa y configurar `ca_file` si el entorno necesita un certificado CA explícito.

## Base de datos y migraciones

El 18/11/2026 se aplicó `database/migrations/2026_11_18_hq_mission_maps.sql` en
PRE y PRO; local también está actualizado. Crea `hq_mission_maps` para guardar
las anotaciones por misión. En PRO se verificó una copia SQL gzip completa antes
del DDL y se comprobó que el esquema y los datos de las 19 tablas previas siguieran
intactos. No se copiaron inscripciones entre entornos ni se generaron correos.
Los scripts `scripts/migrate_hq_pre.php` y `scripts/migrate_hq_pro.php` detectan
esta migración; sin argumentos solo inspeccionan. Detalles en
[database/README.md](database/README.md).

Las tablas incluyen usuarios y auditoría administrativa, límites de solicitudes, partidas, inscripciones, asistentes, notificaciones de correo, galerías por evento y caché de Instagram.

Para una instalación nueva, importar `database/schema.sql`. Para una instalación existente, revisar las migraciones de `database/migrations/` y aplicar únicamente las necesarias según su estado actual.

Para importar SQL con Docker desde PowerShell, abrir primero el cliente MySQL; solicitará la contraseña del servicio:

```sh
docker compose exec db mysql -u root -p
```

Dentro del cliente, seleccionar la base configurada en Compose y utilizar la ruta montada del esquema:

```sql
USE `NOMBRE_DE_LA_BASE`;
SOURCE /docker-entrypoint-initdb.d/01-schema.sql;
```

Sustituir `NOMBRE_DE_LA_BASE` por el nombre real antes de ejecutar. Para importar una migración concreta con este método, copiarla primero al contenedor y cargarla desde el cliente:

```sh
docker compose cp database/migrations/ARCHIVO.sql db:/tmp/burnout-migration.sql
```

```sql
SOURCE /tmp/burnout-migration.sql;
```

Consultar [database/README.md](database/README.md) para más detalles. Hacer copia de seguridad antes de modificar bases con datos existentes.

## Formato obligatorio de tablas de gestión

Aplicar este formato por defecto a cada tabla nueva y a las que se pidan adaptar.
Usar como referencia Gestionar jugadores de HQ (`config/hq_stats_table.php`, `initStatsTable`
en `assets/js/hq.js`) y los estilos compartidos de Registros y Misiones.
Como excepción, en Gestionar jugadores la estrella sustituye al lápiz y al popup
de edición. Permite cambiar la habilidad directamente y no es una columna ordenable.

- En la cabecera, título a la izquierda y **Filtrar** arriba a la derecha. Abrir un popup
  con filtros combinables para los campos de la tabla y acciones Limpiar filtros y Aplicar filtros.
- Justo debajo, alinear a la derecha **X de Y registros** (filtrados de totales, con el nombre
  de la entidad) e inmediatamente a su derecha el desplegable **5 / 10 / 15** filas, con 5 iniciales.
- Permitir ordenar **todas las columnas de datos** en ambos sentidos con botones en las cabeceras,
  indicador de dirección y `aria-sort`. Ordenar números por valor y texto en español.
- Terminar cada fila con botones compactos de lápiz y papelera con etiquetas accesibles.
  Editar abre un popup con los datos actuales. Borrar requiere un popup de confirmación
  que identifique la fila, con Cancelar a la izquierda y Aceptar a la derecha, también en móvil.
- Usar `.burnout-popup`, gestionar foco, Tab, Escape y retorno del foco. Validar permisos,
  CSRF y datos en servidor. Persistir los cambios y refrescar la tabla sin perder filtros ni orden.
- Filtrar y ordenar todo el conjunto antes de paginar. Mostrar páginas numeradas debajo
  de la tabla cuando haya varias, destacar la actual y ajustar la página tras un borrado.
  Volver a la primera página al cambiar filtros, orden o tamaño.
- Reutilizar `.admin-table`, `.admin-table-scroll`, `.admin-table-controls` y la paginación
  de Registros. Comprobar móvil, carga directa y navegación parcial. Mantener las excepciones
  explícitas como Importar misión (selector de cinco filas fijas).

## Convenciones de desarrollo

Leer [AGENTS.md](AGENTS.md) y [context.md](context.md) antes de realizar cambios. Contrastar la documentación con los archivos actuales.

- **Estilos:** CSS propio, global en `assets/css/style.css` y específico por página. Utilizar prefijos de clases por funcionalidad, Grid/Flexbox y media queries acordes al archivo afectado.
- **Identidad:** Yantramanav; rojo `#df1f29`, negro `#151515`, blanco y fondo claro `#f4f4f4`.
- **HTML:** mantener header y footer existentes, un único `main.ms-container` y bloques `.ms-section__block`.
- **Navegación:** los enlaces con `data-type="page-transition"` pueden reemplazar el contenido principal sin recargar toda la página.
- **JavaScript:** exponer `window.initNombrePage`, integrarlo en `InitPage()` de `main.js` y evitar inicializaciones duplicadas. Comprobar carga directa y navegación parcial.
- **PHP:** tipado estricto en archivos nuevos, funciones compartidas con prefijo `burnout_`, acceso mediante PDO, consultas preparadas y escape de valores al generar HTML.
- **Formularios:** validar en servidor y cliente; mantener autenticación y CSRF en acciones administrativas.
- **Normativa:** conservar los comentarios que delimitan los bloques editables de `normativa.html`.
- **Texto:** guardar en UTF-8 y evitar copiar texto con codificación corrupta.

La galería pública actual es por eventos. Instagram se integra en `burnout.html`; algunas referencias históricas de `context.md` describen una organización anterior.

## Comprobaciones

### HQ de administración

El HQ incluye mapa temporal en memoria por partida, guiones secuenciales Alpha/Bravo, chat por equipo y
catálogo global de misiones clasificado por categoría. El enlace accede en `hq_equipo.php`
solo con su código. La referencia actual de interfaz, API y tecnologías está en
[docs/hq.md](docs/hq.md); el orden de migraciones está en [database/README.md](database/README.md).

Las anotaciones del mapa se conservan por partida solo mientras el HQ permanece abierto.
Cambiar de partida recupera los dibujos de esa sesión de página; recargar o abandonar el HQ
los descarta. El editor no carga ni guarda anotaciones en servidor. La tabla `hq_maps` y
sus endpoints siguen disponibles por compatibilidad, pero el editor actual no los utiliza.

Con Apache/MySQL de XAMPP encendidos, desde la raíz:

```powershell
& 'D:\xampp\php\php.exe' scripts/check_hq.php
& 'D:\xampp\php\php.exe' scripts/check_http_security.php
node scripts/check_hq_catalog_tables.js
node scripts/check_hq_map_state.js
node scripts/check_rate_limit_concurrency.js
```

La integración HQ crea datos ficticios y los elimina al terminar; requiere acceso al directorio
de sesiones de XAMPP. HTTP comprueba cabeceras, rutas privadas, autenticación y métodos sin
modificar partidas. Las pruebas Node de tablas y mapa no necesitan navegador, MySQL ni paquetes instalados.
La prueba concurrente del contador usa PHP/MySQL locales y elimina su fila ficticia.
`check_hq.php --install-local` instala cambios pendientes solo en local; revisar las migraciones
y realizar copia previa antes de usar esa opción. Las siete migraciones HQ se aplicaron también
en PRE y PRO el 03/11/2026, con autorización, copias previas y comprobaciones de integridad.
Las herramientas específicas son `scripts/migrate_hq_pre.php` y `scripts/migrate_hq_pro.php`:
sin argumentos inspeccionan; `--apply` modifica el entorno correspondiente y no es una prueba
rutinaria. El procedimiento está en [database/README.md](database/README.md).

El repositorio incluye una comprobación específica de mensajes de error, pero no una suite general de pruebas automatizadas. Realizar las verificaciones apropiadas al cambio y registrar cuáles se han ejecutado.

Comprobar mensajes seguros y respuestas de excepciones sin conectar con MySQL:

```powershell
& 'D:\xampp\php\php.exe' scripts/check_error_messages.php
```

Los fallos técnicos se registran en el servidor y se muestran mediante mensajes breves. Los errores de validación usan `BurnoutUserException`; no utilizar esa clase para detalles SQL, SMTP u otros diagnósticos internos.

Comunicados de eventos (sin MySQL ni correo real): `php scripts/check_event_announcements.php`
y `node scripts/check_event_pagination.js`. El envío utiliza la configuración de correo existente,
procesa un contacto por petición y muestra enviados y fallidos. Si la conexión se interrumpe,
volver a Enviar comunicado permite continuar el envío pendiente de esa sesión de administración.
No cerrar la página durante el envío. Repetir un paso ya registrado no vuelve a enviar ese correo;
un corte del proceso PHP justo después de que SMTP acepte el mensaje puede dejar un resultado
incierto. El resultado indica aceptación por el transporte, no entrega final en la bandeja del destinatario.
No se mezcla el comunicado con el historial de confirmaciones de inscripción.

Con Node.js disponible, comprobar paginación, filtros, totales y exportación CSV con datos ficticios:

```sh
node scripts/check_registration_pagination.js
```

El inicio de administración muestra los últimos 10 registros sin paginación. El listado completo permite 10, 20 o 30 registros por página (10 por defecto); los contadores y las exportaciones CSV/PDF incluyen todos los resultados del filtro, independientemente de la página visible.

Diagnóstico del intérprete y extensiones:

```powershell
& 'D:\xampp\php\php.exe' scripts/check_php_extensions.php
```

Comprobación de sintaxis de un archivo PHP modificado:

```powershell
& 'D:\xampp\php\php.exe' -l registro.php
```

Con PHP local, los equivalentes son `php scripts/check_php_extensions.php` y `php -l registro.php`. Antes de usarlos, comprobar si PHP está disponible con `Get-Command php` en PowerShell.

Para cambios de interfaz, verificar navegación directa y parcial, consola del navegador, versión móvil, modales y formularios afectados. Para cambios de backend, comprobar respuestas HTTP, validación, permisos y persistencia de los datos implicados.

## Seguridad y despliegue

`.htaccess` desactiva el listado de directorios, restringe archivos y directorios privados y configura cabeceras de seguridad, incluida una política CSP. Revisar esa política si se añaden recursos externos.

Para desplegar, configurar el entorno y la base de datos del servidor, aplicar los cambios de esquema necesarios y comprobar autenticación, correo y tareas programadas. Las imágenes de galerías e Instagram se almacenan en base de datos, por lo que deben incluirse en las copias de seguridad de MySQL.

La [revisión de seguridad y regresiones del 03/11/2026](docs/security-review-2026-11-03.md)
detalla las correcciones, comprobaciones y límites de verificación. Las anotaciones del mapa
son temporales y no se comparten entre administradores. No se ha auditado el servidor remoto.
