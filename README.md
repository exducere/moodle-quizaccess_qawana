# Qawana proctoring · `quizaccess_qawana`

Regla de acceso para cuestionarios de Moodle: el examen sólo se puede rendir
dentro de la **app de escritorio Qawana**, y sólo si la institución tiene una
licencia vigente en el SaaS de Qawana.

Se instala en `mod/quiz/accessrule/qawana`. Requiere **Moodle 4.5 LTS** o
posterior (probado en 4.5 y 5.3.2) y la extensión `sodium` de PHP (incluida desde PHP 7.2).

## Cómo funciona

1. La institución se registra en el panel de Qawana y recibe un **código de
   registro** de un solo uso.
2. El administrador de Moodle lo pega en *Administración del sitio → Plugins →
   Reglas de acceso a cuestionarios → Qawana proctoring*. El plugin registra el
   sitio, guarda su secreto y la clave pública de firma, y descarga la licencia.
3. La licencia es un token firmado con Ed25519 que el plugin **verifica sin
   conexión** (`classes/local/license.php`). Una tarea programada la renueva
   cada 6 horas.
4. En cada cuestionario se activa *Require Qawana desktop app*. Si el estudiante
   entra desde un navegador, ve el botón **Open in Qawana** (POST con
   `sesskey`). `launch.php` crea un lanzamiento de un solo uso en el SaaS y
   abre la app con `qawana://launch?token=…`; si la app no se abre, muestra el
   código de respaldo **QW-XXXX-XXXX**.
5. La app canjea el lanzamiento y hace POST a `enter.php` con un token de
   entrada de 60 s firmado por el SaaS. El plugin lo verifica sin conexión,
   comprueba que ese estudiante pulsó el botón en este Moodle
   (`quizaccess_qawana_launch`) y que el token no se usó antes
   (`quizaccess_qawana_jti`), y entrega un **token de servicio web** del
   servicio *Qawana desktop app*, restringido al curso y con vencimiento. La
   app redibuja las preguntas con la API de Moodle; el cuestionario sólo se
   puede intentar por servicios web con ese token, nunca desde el navegador.
   Requisitos: *Habilitar servicios web*, protocolo REST y la capacidad
   `webservice/rest:use` para estudiantes (igual que la app móvil de Moodle).
   La función `quizaccess_qawana_get_exams` da a la app la lista "Mis
   exámenes" del curso.
6. Si el estudiante abrió la app primero, la app busca su institución y abre
   `start.php` en el navegador: Moodle pide su inicio de sesión normal y lista
   los cuestionarios con Qawana.
7. A Qawana sólo se envía el id numérico del usuario y del cuestionario.

Diseño completo: `docs/diseno-inicio-examen.md` en el monorepo.

## Reporte de Qawana para docentes (0.5.0)

En la página del cuestionario con Qawana activo, quien tenga la capacidad
`quizaccess/qawana:viewreports` (profesor, profesor sin edición y gestor) ve el
botón **Reporte de Qawana**:

- `report.php`: totales (intentos supervisados, incidencias, intentos con
  incidencias, anulados), filtros (estudiante, tipo, mínimo de incidencias,
  fechas, n.º de intento, estado, sólo con incidencias) y una fila por intento.
- `attempt.php`: datos del intento, tarjetas de incidencias con la foto de la
  cámara y la captura de pantalla, y la sección de anulación con su historial.
- `evidence.php`: las imágenes se piden al SaaS con las credenciales del sitio
  (`GET /v1/evidence/{id}`); el navegador nunca recibe el secreto.

Los datos vienen del SaaS (`GET /v1/sites/me/quizzes/{quiz}/sessions` y
`GET /v1/exam-sessions/{id}/report`); el SaaS sólo guarda ids y aquí se cruzan
con usuarios e intentos (por `attempt_id`, o por usuario y hora si la app es
anterior a la que lo envía).

**Anular examen** (`quizaccess/qawana:annulattempts`, profesor y gestor):
formulario con detalle obligatorio y nota (0 por omisión, editable hasta la nota
máxima). Pone esa nota al intento (`quiz_attempts.sumgrades`) y la pasa al libro
de calificaciones. **Reversar anulación**: motivo obligatorio; devuelve la nota
que tenía el intento. Todo queda en `quizaccess_qawana_annul` (quién, cuándo,
motivo, nota antes y después) y en los registros (eventos `attempt_annulled` y
`annulment_reverted`). Si Moodle recalifica el intento, la anulación vigente se
vuelve a aplicar. Con método «calificación más alta», la nota final del
estudiante sigue siendo la de su mejor intento no anulado.

## Nota retenida por incidencias y fotos en Moodle (0.6.0)

- **Sección «Qawana Proctoring»** en los ajustes del cuestionario (0.6.2, plegable como la de
  Safe Exam Browser) con todas las opciones de Qawana: «Exigir la app Qawana» y «Si el intento
  tiene incidencias»: *Retener la calificación hasta revisar* (por omisión), *Anular el examen
  (nota 0)* o *Ninguna acción automática*.
- Al terminar el intento la nota queda **retenida** (el estudiante ve «Sin calificar»).
  La tarea programada `process_attempts` (cada 2 minutos) consulta Qawana: sin
  incidencias publica la nota sola; con incidencias la deja retenida (o anula con 0)
  hasta que el docente pulse **Publicar calificación** (detalle obligatorio) o
  **Anular examen** en el detalle del intento. El reporte muestra «Por revisar».
- Las acciones automáticas quedan en el historial como «Qawana (automático)».
  La revisión de cada intento está en `quizaccess_qawana_check`.
- **Fotos en Moodle**: la misma tarea copia cada foto subida a Qawana al
  almacenamiento de archivos de Moodle (`quizaccess_qawana` / `evidence`, contexto
  del cuestionario, itemid = intento). `evidence.php` sirve la copia de Moodle y,
  si aún no está, la descarga y la guarda.
- Requiere el cron de Moodle activo.

## Migrar desde quizaccess_kawana

Hasta la 0.3.x el plugin se llamaba `quizaccess_kawana`. Moodle lo trata como
un plugin distinto, así que:

1. Copia esta carpeta en `mod/quiz/accessrule/qawana` y actualiza Moodle. Al
   instalarse, `db/install.php` copia la URL del SaaS, el sitio vinculado, las
   claves públicas y qué cuestionarios exigen la app.
2. Borra `mod/quiz/accessrule/kawana` y desinstala el anterior en
   Administración > Plugins, o con
   `php admin/cli/uninstall_plugins.php --plugins=quizaccess_kawana --run`.

Los lanzamientos en curso se pierden (duran minutos): el estudiante pulsa de
nuevo «Open in Qawana».

## Tests

```bash
vendor/bin/phpunit --testsuite quizaccess_qawana_testsuite
# o, filtrando:
vendor/bin/phpunit --filter quizaccess_qawana
```

`tests/local/token_test.php` verifica un token firmado en Rust
(`crates/qawana-license`, módulo `fixture_php`): si cambia el formato, cambian
los dos a la vez.

## Pendiente

- Mostrar en la página del botón si el lanzamiento ya se canjeó.
- Mostrar a docentes el reporte de incidencias y la evidencia de cada intento.
- `moodle-plugin-ci` (phpcs, phpunit, behat) en CI.
- Traducciones vía AMOS; el plugin sólo trae `lang/en`, como exige el
  directorio de Moodle.

## Instalación

Este repositorio es el plugin tal cual (los archivos están en la raíz). Se instala en
`mod/quiz/accessrule/qawana` (en Moodle 5.1+ `public/mod/quiz/accessrule/qawana`):

```bash
git clone git@github.com:exducere/Qawana-Moodle-QuizAccessRule.git mod/quiz/accessrule/qawana
```

Luego se completa la instalación desde Administración del sitio > Notificaciones.

Licencia: GNU GPL v3 o posterior (obligatoria para plugins de Moodle); ver `LICENSE`.
