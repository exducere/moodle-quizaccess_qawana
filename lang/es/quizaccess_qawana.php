<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.


/**
 * Cadenas en español de quizaccess_qawana.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['accept'] = 'Aceptar';
$string['actorsystem'] = 'Qawana (automático)';
$string['alreadyannulled'] = 'Este intento ya está anulado. Reversa la anulación antes de anularlo otra vez.';
$string['annulbutton'] = 'Anular examen';
$string['annulgrade'] = 'Nota que tendrá el intento (de 0 a {$a})';
$string['annulhelp'] = 'Anular pone al intento la nota que indiques (0 por omisión) y la pasa al libro de calificaciones. Queda registrado quién, cuándo y por qué, y se puede reversar.';
$string['annulintro'] = 'El intento de {$a} quedará anulado con la nota que pongas abajo.';
$string['annulled'] = 'Intento anulado. La nueva nota ya está en el libro de calificaciones.';
$string['annulledbadge'] = 'Anulado';
$string['annulledstate'] = 'Intento anulado el {$a->date} con nota {$a->grade}.';
$string['annulnotfinished'] = 'Sólo se puede anular un intento terminado (no una vista previa ni un intento en curso).';
$string['annulreason'] = 'Detalle de la anulación';
$string['annulreasonplaceholder'] = 'Describe por qué se anula el examen (mínimo 5 caracteres)';
$string['annulsection'] = 'Anulación';
$string['annultitle'] = 'Anular examen';
$string['apierror'] = 'El servicio de Qawana respondió con un error: {$a}';
$string['apiurl'] = 'URL de la API de Qawana';
$string['apiurl_desc'] = 'Dirección base del servicio de Qawana.';
$string['apiurlmissing'] = 'No se configuró la URL de la API de Qawana.';
$string['appearance'] = 'Página del estudiante';
$string['appearance_desc'] = 'Ajustes de la página donde el estudiante empieza el examen en Qawana.';
$string['applyfilters'] = 'Aplicar filtros';
$string['attemptdetail'] = 'Detalle del intento';
$string['attemptheading'] = 'Detalle del intento: {$a}';
$string['attemptnotfound'] = 'No se encontró ese intento en el reporte de Qawana.';
$string['attemptnumber'] = 'Intento #{$a}';
$string['autoannul_flagged'] = 'Anulado automáticamente: Qawana detectó {$a} incidencias durante el examen. El docente puede revisarlas y reversar la anulación.';
$string['autohold_checking'] = 'Calificación retenida mientras Qawana revisa las incidencias del examen.';
$string['autohold_flagged'] = 'Calificación retenida: Qawana detectó {$a} incidencias. Revísalas y publica la nota o anula el examen.';
$string['autohold_nosession'] = 'No se encontró la sesión de Qawana de este intento. Revísalo antes de publicar la nota.';
$string['autorelease_clean'] = 'Sin incidencias: calificación publicada automáticamente.';
$string['backtoquiz'] = 'Volver al cuestionario';
$string['backtoreport'] = 'Volver al reporte';
$string['cachedef_sessionreport'] = 'Reportes de sesiones de Qawana (incidencias y evidencia)';
$string['clearfilters'] = 'Limpiar';
$string['codecopied'] = 'Código copiado';
$string['colactions'] = 'Acciones';
$string['colattempt'] = 'Intento';
$string['coldate'] = 'Fecha';
$string['colgrade'] = 'Calificación';
$string['colincidents'] = 'Incidencias';
$string['colstudent'] = 'Estudiante';
$string['connection'] = 'Conexión con Qawana';
$string['connection_desc'] = 'Registra tu institución en el panel de Qawana y pega aquí el código de registro para vincular este sitio.';
$string['copycode'] = 'Copiar código';
$string['download'] = 'Descargar Qawana';
$string['downloadurl'] = 'URL de descarga';
$string['downloadurl_desc'] = 'Dirección del instalador de Qawana que ve el estudiante en el paso 2. Cámbiala si tu institución distribuye Qawana desde su propio repositorio. Por omisión: https://download.qawana.app/. Déjala vacía para ocultar el botón de descarga.';
$string['environmentnotfound'] = 'La foto del espacio del examen no está disponible (no se tomó o venció su plazo de conservación).';
$string['eventannulmentreverted'] = 'Anulación de intento reversada (Qawana)';
$string['eventattemptannulled'] = 'Intento anulado (Qawana)';
$string['eventgradeheld'] = 'Nota retenida por incidencias de Qawana';
$string['eventgradereleased'] = 'Nota publicada tras revisar incidencias de Qawana';
$string['evidencecamera'] = 'Foto de la cámara de la incidencia {$a}';
$string['evidencemissing'] = 'No se pudo tomar la captura en el equipo del estudiante.';
$string['evidencenone'] = 'Sin captura.';
$string['evidencenotfound'] = 'No se encontró la captura de evidencia.';
$string['evidencepending'] = 'La captura aún no llega desde el equipo del estudiante (se sube al recuperar internet).';
$string['evidencesaved'] = 'Se guardó una foto como evidencia.';
$string['evidencescreen'] = 'Captura de pantalla de la incidencia {$a}';
$string['evidencestored'] = 'Fotos guardadas en Moodle';
$string['evidencestoredcount'] = '{$a->stored} de {$a->total}';
$string['filteralltypes'] = '— Todos los tipos —';
$string['filterattempt'] = 'N.º de intento';
$string['filterfrom'] = 'Fecha desde';
$string['filtermin'] = 'Mín. incidencias';
$string['filteronly'] = 'Sólo intentos con incidencias';
$string['filters'] = 'Filtros';
$string['filtersearch'] = 'Buscar estudiante';
$string['filtersearchplaceholder'] = 'Nombre, apellido, usuario o correo…';
$string['filterstatus'] = 'Estado';
$string['filterstatusall'] = 'Todos';
$string['filterstatusannulled'] = 'Anulados';
$string['filterstatusheld'] = 'Por revisar (nota retenida)';
$string['filterstatusvalid'] = 'No anulados';
$string['filterto'] = 'Fecha hasta';
$string['filtertype'] = 'Tipo de incidencia';
$string['finished'] = 'Terminado';
$string['generatecode'] = 'Generar código';
$string['gradeoutofrange'] = 'La nota debe estar entre 0 y {$a}.';
$string['hardwarehelp'] = 'Datos técnicos del computador con que se rindió este intento. Qawana no guarda número de serie, MAC ni nombre del equipo.';
$string['hardwaresection'] = 'Equipo del estudiante';
$string['heldbadge'] = 'Por revisar';
$string['heldgrade'] = 'Retenida (obtuvo {$a})';
$string['heldstate'] = 'Calificación retenida desde el {$a}. El estudiante no ve su nota hasta que la publiques o anules el examen.';
$string['history'] = 'Historial';
$string['history_annul'] = 'Anulación';
$string['history_hold'] = 'Retención';
$string['history_release'] = 'Publicación';
$string['history_revert'] = 'Reversión';
$string['hw_battery'] = 'Batería al empezar';
$string['hw_batteryac'] = 'con cargador';
$string['hw_batteryonly'] = 'solo batería';
$string['hw_cores'] = '{$a} núcleos';
$string['hw_cpu'] = 'Procesador';
$string['hw_desktop'] = 'Escritorio';
$string['hw_display'] = 'Pantalla';
$string['hw_displays'] = 'Pantallas';
$string['hw_displayscount'] = '{$a} conectadas';
$string['hw_laptop'] = 'Portátil';
$string['hw_network'] = 'Internet';
$string['hw_os'] = 'Sistema';
$string['hw_ram'] = 'Memoria RAM';
$string['hw_type'] = 'Tipo de equipo';
$string['hw_unknown'] = 'Sin dato';
$string['incident_camera_blocked'] = 'Cámara tapada';
$string['incident_clock_skew'] = 'Fecha del computador incorrecta';
$string['incident_connection_lost'] = 'Sin internet más de 60 s';
$string['incident_face_covered'] = 'Rostro tapado';
$string['incident_face_missing'] = 'Rostro no visible';
$string['incident_face_not_centered'] = 'Rostro fuera del encuadre';
$string['incident_forbidden_object'] = 'Objeto no permitido';
$string['incident_gaze_away'] = 'Mirada fuera de la pantalla';
$string['incident_identity_mismatch'] = 'Identidad no coincide';
$string['incident_liveness_challenge'] = 'Prueba de vida no cumplida';
$string['incident_loud_audio'] = 'Voz o ruido alto';
$string['incident_multiple_faces'] = 'Más de una persona';
$string['incident_scene_change'] = 'Cambio en el encuadre';
$string['incident_talking'] = 'Habla durante el examen';
$string['incidentdesc_camera_blocked'] = 'La cámara estuvo tapada o la imagen quedó negra.';
$string['incidentdesc_clock_skew'] = 'La fecha y hora del computador no coincidían con la de internet: el computador marcaba {$a->computer} y la hora real era {$a->reference} ({$a->offset}). Qawana usó la fecha y hora del LMS para todo el examen y se avisó al estudiante antes de empezar.';
$string['incidentdesc_clock_skew_changed'] = 'Se cambió la fecha y hora del computador durante el examen ({$a->offset}). Qawana siguió usando la fecha y hora del LMS.';
$string['incidentdesc_clock_skew_lms'] = 'La hora del servidor de Moodle difiere de la de internet ({$a->offset}). No es una falta del estudiante: revise el reloj del servidor.';
$string['incidentdesc_connection_lost'] = 'El equipo pasó más de 60 segundos sin internet y la app se cerró; el intento quedó abierto para continuar.';
$string['incidentdesc_face_covered'] = 'El estudiante se tapó la cara (mano, cabello, ropa u objeto): no se veían los ojos o la boca.';
$string['incidentdesc_face_missing'] = 'No se veía el rostro del estudiante frente a la cámara.';
$string['incidentdesc_face_not_centered'] = 'El rostro del estudiante quedó cortado por el borde de la cámara o salió del centro.';
$string['incidentdesc_forbidden_object'] = 'Se detectó un objeto no permitido frente a la cámara.';
$string['incidentdesc_forbidden_object_named'] = 'Se detectó frente a la cámara: {$a}.';
$string['incidentdesc_gaze_away'] = 'La mirada del estudiante estuvo fuera de la pantalla durante varios segundos.';
$string['incidentdesc_generic'] = 'Incidencia registrada por Qawana: {$a}.';
$string['incidentdesc_identity_mismatch'] = 'La persona frente a la cámara no coincide con la del registro biométrico.';
$string['incidentdesc_liveness_challenge'] = 'Qawana pidió un gesto de prueba de vida y no se cumplió a tiempo.';
$string['incidentdesc_loud_audio'] = 'Se detectó voz o ruido alto cerca del equipo.';
$string['incidentdesc_multiple_faces'] = 'Se detectó más de una persona frente a la cámara.';
$string['incidentdesc_scene_change'] = 'Apareció algo nuevo frente a la cámara o cambió lo que se veía detrás del estudiante.';
$string['incidentdesc_talking'] = 'Se detectó que el estudiante hablaba o murmuraba durante el examen.';
$string['incidentduration'] = 'Duró unos {$a} s.';
$string['incidentpolicy'] = 'Si el intento tiene incidencias';
$string['incidentpolicy_annul'] = 'Anular el examen (nota 0) automáticamente';
$string['incidentpolicy_help'] = 'Qué pasa con la nota cuando Qawana detecta incidencias en el intento. Al terminar, la nota queda retenida unos minutos mientras Qawana confirma las incidencias; si no hay, se publica sola.

* **Retener la calificación hasta revisar** (recomendado): el intento queda sin calificación hasta que el docente revise las incidencias en el reporte de Qawana y publique la nota o anule el examen.
* **Anular el examen**: el intento queda con nota 0; el docente puede reversar la anulación después de revisar.
* **Ninguna acción automática**: la nota se publica como siempre y el docente decide desde el reporte.';
$string['incidentpolicy_hold'] = 'Retener la calificación hasta revisar las incidencias';
$string['incidentpolicy_none'] = 'Ninguna acción automática (el docente decide)';
$string['incidentscount'] = 'Incidencias ({$a})';
$string['inprogress'] = 'En curso';
$string['invalidentry'] = 'Este enlace de Qawana no es válido o ya se usó. Vuelve al cuestionario en tu navegador y genera un código nuevo.';
$string['launchagain'] = '¿El código venció o no funcionó? Genera uno nuevo';
$string['launchcode'] = 'Código de Qawana';
$string['launchcodeexpires'] = 'Válido hasta las {$a} y para un solo uso.';
$string['launchintro'] = 'Sigue estos tres pasos. El examen se abre dentro de la app Qawana, que lo supervisa.';
$string['launchtitle'] = 'Empieza tu examen en Qawana';
$string['licenseinactive'] = 'La licencia de Qawana de tu institución no está activa. Contacta a tu administrador.';
$string['licenseinvalid'] = 'No se pudo verificar la licencia de Qawana.';
$string['noattempt'] = 'Sin intento en Moodle';
$string['nodownloadurl'] = 'Pide a tu institución el instalador de Qawana.';
$string['noincidents'] = 'Qawana no registró incidencias en este intento.';
$string['norows'] = 'No hay intentos supervisados por Qawana con estos filtros.';
$string['notannulled'] = 'Este intento no está anulado.';
$string['notheld'] = 'La calificación de este intento no está retenida.';
$string['notregistered'] = 'Este sitio aún no está vinculado con Qawana.';
$string['openapp'] = 'Abrir Qawana';
$string['openinapp'] = 'Abrir en Qawana';
$string['pluginname'] = 'Supervisión Qawana';
$string['previewbadge'] = 'Vista previa';
$string['previewbutton'] = 'Previsualizar con Qawana';
$string['previewbutton_help'] = 'Vista previa para docentes y administradores: rinde el examen en la app Qawana tal como lo verá un estudiante. No cuenta en calificaciones, reportes ni analítica.';
$string['previewgenerate'] = 'Obtener código de vista previa';
$string['previewnotice'] = 'Modo vista previa del docente: la app funciona igual que para un estudiante, pero no pide el registro biométrico ni las fotos del espacio, y el intento es una vista previa de Moodle. Las incidencias se ven en el reporte marcadas como «Vista previa» y no cuentan en totales ni analítica.';
$string['privacy:metadata:annul'] = 'Historial de anulaciones de intentos hechas desde el reporte de Qawana.';
$string['privacy:metadata:annul:actorid'] = 'El docente que anuló el intento o reversó la anulación.';
$string['privacy:metadata:annul:attemptid'] = 'El intento anulado.';
$string['privacy:metadata:annul:grade'] = 'La nota que se puso al intento.';
$string['privacy:metadata:annul:reason'] = 'El detalle escrito por el docente.';
$string['privacy:metadata:annul:timecreated'] = 'Cuándo se hizo el cambio.';
$string['privacy:metadata:annul:userid'] = 'El estudiante dueño del intento.';
$string['privacy:metadata:check'] = 'Revisión automática de cada intento con Qawana (incidencias y fotos copiadas).';
$string['privacy:metadata:check:attemptid'] = 'El intento revisado.';
$string['privacy:metadata:check:incidents'] = 'Cuántas incidencias tuvo el intento.';
$string['privacy:metadata:check:userid'] = 'El estudiante dueño del intento.';
$string['privacy:metadata:evidencefiles'] = 'Fotos de cámara y pantalla tomadas por la app Qawana en cada incidencia, copiadas a Moodle junto al intento.';
$string['privacy:metadata:launch'] = 'Registra cuándo un usuario empieza un cuestionario en la app Qawana, para que la app entre a este sitio sin contraseña.';
$string['privacy:metadata:launch:cmid'] = 'El cuestionario que se empezó.';
$string['privacy:metadata:launch:sessionid'] = 'El ID de la sesión de examen en el servicio de Qawana.';
$string['privacy:metadata:launch:timecreated'] = 'Cuándo se empezó el cuestionario en Qawana.';
$string['privacy:metadata:launch:userid'] = 'El ID del usuario que empezó el cuestionario en Qawana.';
$string['privacy:metadata:launch:wstokenid'] = 'El token de servicio web entregado a la app Qawana para este examen.';
$string['privacy:metadata:qawana'] = 'Para supervisar un examen, el intento se vincula con una sesión en el servicio externo de Qawana.';
$string['privacy:metadata:qawana:hardware'] = 'Datos técnicos del computador con que se rinde el examen (procesador, memoria, pantallas, tipo de equipo, velocidad de internet y batería al empezar), para analítica. No se envía número de serie, MAC ni nombre del equipo.';
$string['privacy:metadata:qawana:quizid'] = 'El ID del cuestionario que se rinde.';
$string['privacy:metadata:qawana:userid'] = 'El ID del usuario que rinde el cuestionario. No se envía nombre ni correo.';
$string['qawana:annulattempts'] = 'Anular intentos y reversar anulaciones desde el reporte de Qawana';
$string['qawana:viewreports'] = 'Ver el reporte de Qawana (incidencias y capturas)';
$string['qawanaheader'] = 'Qawana Proctoring';
$string['qawanaheader_intro'] = 'Supervisión del examen con la app de escritorio Qawana: modo kiosko, inteligencia artificial local y fotos de evidencia de cada incidencia.';
$string['qawananotenabled'] = 'Este cuestionario no tiene activada la supervisión de Qawana.';
$string['qawanarequired'] = 'Exigir la app de escritorio Qawana';
$string['qawanarequired_help'] = 'Si se activa, el estudiante sólo puede rendir este cuestionario dentro de la app Qawana, que bloquea el equipo y registra incidencias.';
$string['qawanasitesettings'] = 'Ajustes generales de Qawana del sitio';
$string['reasonrequired'] = 'El detalle es obligatorio (mínimo 5 caracteres).';
$string['registeredas'] = 'Vinculado con Qawana como sitio {$a}.';
$string['registrationcode'] = 'Código de registro';
$string['registrationcode_desc'] = 'Código de un solo uso del panel de Qawana. Se borra después de usarlo.';
$string['registrationstatus'] = 'Estado';
$string['releasebutton'] = 'Publicar calificación';
$string['released'] = 'Calificación publicada. Ya está en el libro de calificaciones.';
$string['releaseintro'] = 'El intento recibirá la nota que obtuvo: {$a}.';
$string['releasereason'] = 'Resultado de la revisión';
$string['releasereasonplaceholder'] = 'Describe lo que revisaste y por qué publicas la nota (mínimo 5 caracteres)';
$string['releasetitle'] = 'Publicar calificación';
$string['reportbutton'] = 'Reporte de Qawana';
$string['reportheading'] = 'Reporte de Qawana: {$a}';
$string['reporttitle'] = 'Reporte de Qawana';
$string['reportunavailable'] = 'No se pudo obtener el reporte del servicio de Qawana.';
$string['requiresapp'] = 'Este cuestionario se rinde en la app de escritorio Qawana.';
$string['revertbutton'] = 'Reversar anulación';
$string['reverted'] = 'Anulación reversada. El intento volvió a su nota original.';
$string['revertintro'] = 'El intento volverá a la nota que obtuvo: {$a}.';
$string['revertreason'] = 'Motivo de la reversión';
$string['revertreasonplaceholder'] = 'Describe por qué se reversa la anulación (mínimo 5 caracteres)';
$string['reverttitle'] = 'Reversar anulación';
$string['risk'] = 'Riesgo';
$string['ruledescription'] = 'Este cuestionario está supervisado por Qawana y se rinde en la app de escritorio Qawana.';
$string['severity_critical'] = 'Crítica';
$string['severity_high'] = 'Grave';
$string['severity_medium'] = 'Leve';
$string['shownattempts'] = 'Intentos mostrados: {$a}';
$string['space_back'] = 'Atrás';
$string['space_front'] = 'Frente';
$string['space_left'] = 'Izquierda';
$string['space_right'] = 'Derecha';
$string['spacehelp'] = 'Fotos que el estudiante tomó con su teléfono antes de este intento ({$a}). Cada examen tiene las suyas.';
$string['spacenone'] = 'Este intento no tiene fotos del espacio del examen.';
$string['spacesection'] = 'Espacio del examen';
$string['started'] = 'Comenzado';
$string['startinstructions'] = 'Estos cuestionarios se rinden en la app Qawana. Pulsa Abrir en Qawana en el que quieras empezar.';
$string['startnoquizzes'] = 'Ahora no tienes cuestionarios que exijan la app Qawana.';
$string['startpage'] = 'Empezar un examen en Qawana';
$string['step1generate'] = 'Pulsa el botón para obtener tu código de acceso a este examen.';
$string['step1text'] = 'Pulsa Copiar código. Con este código Qawana abre este examen para ti.';
$string['step1title'] = 'Copia el código de acceso';
$string['step2mac'] = 'En Mac, la primera vez que abras Qawana permite la cámara, el micrófono y la grabación de pantalla en Ajustes del Sistema › Privacidad y seguridad.';
$string['step2text'] = 'Si aún no tienes Qawana, pulsa Descargar e instálala.';
$string['step2title'] = 'Descarga Qawana';
$string['step3manual'] = '¿No se abrió? Abre Qawana desde tu carpeta Aplicaciones y pega el código.';
$string['step3pending'] = 'Cuando tengas el código, podrás abrir Qawana desde aquí.';
$string['step3text'] = 'Pulsa Abrir Qawana. Si el navegador pregunta, permite que abra la app.';
$string['step3title'] = 'Ejecuta Qawana';
$string['studentinfo'] = 'Información del estudiante';
$string['taskcleanuplaunches'] = 'Limpiar lanzamientos vencidos de Qawana';
$string['taskprocessattempts'] = 'Revisar intentos con Qawana (publicar o retener notas y copiar fotos de evidencia)';
$string['taskrefreshlicense'] = 'Actualizar la licencia de Qawana';
$string['totalannulled'] = 'Intentos anulados';
$string['totalheld'] = 'Por revisar';
$string['totalincidents'] = 'Total de incidencias detectadas';
$string['totalmonitored'] = 'Total de intentos supervisados';
$string['totalwithincidents'] = 'Intentos con incidencias';
$string['unknownuser'] = 'Usuario {$a}';
$string['viewattempt'] = 'Ver intento';
$string['viewincidents'] = 'Incidencias';
$string['viewscreenshot'] = 'Ver captura de pantalla';
$string['webservicesdisabled'] = 'Qawana necesita los servicios web y el protocolo REST activos en este sitio, y que el estudiante tenga la capacidad webservice/rest:use (la misma configuración que la app móvil de Moodle). Pide a tu administrador que los active.';
