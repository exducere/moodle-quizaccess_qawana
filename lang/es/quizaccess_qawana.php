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

$string['apierror'] = 'El servicio de Qawana respondió con un error: {$a}';
$string['apiurl'] = 'URL de la API de Qawana';
$string['apiurl_desc'] = 'Dirección base del servicio de Qawana.';
$string['apiurlmissing'] = 'No se configuró la URL de la API de Qawana.';
$string['appearance'] = 'Página del estudiante';
$string['appearance_desc'] = 'Ajustes de la página donde el estudiante empieza el examen en Qawana.';
$string['codecopied'] = 'Código copiado';
$string['connection'] = 'Conexión con Qawana';
$string['connection_desc'] = 'Registra tu institución en el panel de Qawana y pega aquí el código de registro para vincular este sitio.';
$string['copycode'] = 'Copiar código';
$string['download'] = 'Descargar Qawana';
$string['downloadurl'] = 'URL de descarga';
$string['downloadurl_desc'] = 'Dirección del instalador de Qawana que ve el estudiante en el paso 2. Cámbiala si tu institución distribuye Qawana desde su propio repositorio. Por omisión: https://kawana.app/. Déjala vacía para ocultar el botón de descarga.';
$string['generatecode'] = 'Generar código';
$string['invalidentry'] = 'Este enlace de Qawana no es válido o ya se usó. Vuelve al cuestionario en tu navegador y genera un código nuevo.';
$string['launchagain'] = '¿El código venció o no funcionó? Genera uno nuevo';
$string['launchcode'] = 'Código de Qawana';
$string['launchcodeexpires'] = 'Válido hasta las {$a} y para un solo uso.';
$string['launchintro'] = 'Sigue estos tres pasos. El examen se abre dentro de la app Qawana, que lo supervisa.';
$string['launchtitle'] = 'Empieza tu examen en Qawana';
$string['licenseinactive'] = 'La licencia de Qawana de tu institución no está activa. Contacta a tu administrador.';
$string['licenseinvalid'] = 'No se pudo verificar la licencia de Qawana.';
$string['nodownloadurl'] = 'Pide a tu institución el instalador de Qawana.';
$string['notregistered'] = 'Este sitio aún no está vinculado con Qawana.';
$string['openapp'] = 'Abrir Qawana';
$string['openinapp'] = 'Abrir en Qawana';
$string['pluginname'] = 'Supervisión Qawana';
$string['privacy:metadata:launch'] = 'Registra cuándo un usuario empieza un cuestionario en la app Qawana, para que la app entre a este sitio sin contraseña.';
$string['privacy:metadata:launch:cmid'] = 'El cuestionario que se empezó.';
$string['privacy:metadata:launch:sessionid'] = 'El ID de la sesión de examen en el servicio de Qawana.';
$string['privacy:metadata:launch:timecreated'] = 'Cuándo se empezó el cuestionario en Qawana.';
$string['privacy:metadata:launch:userid'] = 'El ID del usuario que empezó el cuestionario en Qawana.';
$string['privacy:metadata:launch:wstokenid'] = 'El token de servicio web entregado a la app Qawana para este examen.';
$string['privacy:metadata:qawana'] = 'Para supervisar un examen, el intento se vincula con una sesión en el servicio externo de Qawana.';
$string['privacy:metadata:qawana:quizid'] = 'El ID del cuestionario que se rinde.';
$string['privacy:metadata:qawana:userid'] = 'El ID del usuario que rinde el cuestionario. No se envía nombre ni correo.';
$string['qawanarequired'] = 'Exigir la app de escritorio Qawana';
$string['qawanarequired_help'] = 'Si se activa, el estudiante sólo puede rendir este cuestionario dentro de la app Qawana, que bloquea el equipo y registra incidencias.';
$string['registeredas'] = 'Vinculado con Qawana como sitio {$a}.';
$string['registrationcode'] = 'Código de registro';
$string['registrationcode_desc'] = 'Código de un solo uso del panel de Qawana. Se borra después de usarlo.';
$string['registrationstatus'] = 'Estado';
$string['requiresapp'] = 'Este cuestionario se rinde en la app de escritorio Qawana.';
$string['ruledescription'] = 'Este cuestionario está supervisado por Qawana y se rinde en la app de escritorio Qawana.';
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
$string['taskcleanuplaunches'] = 'Limpiar lanzamientos vencidos de Qawana';
$string['taskrefreshlicense'] = 'Actualizar la licencia de Qawana';
$string['webservicesdisabled'] = 'Qawana necesita los servicios web y el protocolo REST activos en este sitio, y que el estudiante tenga la capacidad webservice/rest:use (la misma configuración que la app móvil de Moodle). Pide a tu administrador que los active.';
