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

namespace quizaccess_qawana\local;

/**
 * Configuración de la supervisión de cada cuestionario (Casen, 2026-12-08).
 *
 * Tres niveles:
 *  1. Institución (ajustes del sitio): perfil por omisión para cuestionarios nuevos y, por
 *     cada control, un valor que se puede «fijar» para que los docentes no lo cambien.
 *  2. Cuestionario (docente): perfil y, si quiere, controles uno por uno.
 *  3. Lo fijado por la institución gana siempre.
 *
 * La app recibe la configuración ya resuelta ({@see effective()}) en quizaccess_qawana_get_exams
 * y la valida otra vez (apps/desktop/src/exam/politica.js, mismas claves y valores). Un control
 * que no está aquí no se configura: lo fijo (actualización, pantalla completa, una pantalla,
 * identidad y prueba de vida al inicio, cámaras virtuales, procesos prohibidos, hora del LMS,
 * evidencia) no depende del cuestionario.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy {

    /** Versión del formato que entiende la app. */
    const VERSION = 1;

    /** Perfil por omisión (lo que hacía la app antes). */
    const DEFAULT_PROFILE = 'standard';

    /** Perfiles, en el orden en que se ofrecen. */
    const PROFILES = ['strict', 'standard', 'flexible', 'open_book'];

    /** Objetos que se pueden permitir (clases del detector). El celular nunca. */
    const OBJECTS = ['book', 'laptop', 'tv', 'remote'];

    /**
     * Controles configurables y sus valores posibles (en el orden del formulario).
     * Los números van como enteros y los sí/no como bool, igual que en la app.
     *
     * @return array clave => valores
     */
    public static function controls(): array {
        $actions = ['warn', 'log', 'off'];
        return [
            'multiple_faces' => $actions,
            'voice' => $actions,
            'voice_sensitivity' => ['low', 'medium', 'high'],
            'gaze' => $actions,
            'gaze_after_s' => [3, 5, 10],
            'scene_change' => $actions,
            'framing' => ['strict', 'wide'],
            'low_light' => $actions,
            'liveness_during' => ['off', 'low', 'normal', 'high'],
            'identity_every_s' => [20, 60, 300],
            'keys' => ['write', 'write_nav'],
            'network' => ['standard', 'reduced'],
            'offline_tolerance_s' => [30, 60, 120, 300],
            'battery_min' => [30, 50, 80, 100],
            'saver_mode' => [true, false],
            'voice_alerts' => [true, false],
            'recording' => ['video', 'photos'],
        ];
    }

    /**
     * Valores de un perfil (los mismos que PROFILES en politica.js).
     *
     * @param string $profile
     * @return array
     */
    public static function profile_values(string $profile): array {
        $standard = [
            'multiple_faces' => 'warn',
            'voice' => 'warn',
            'voice_sensitivity' => 'medium',
            'gaze' => 'warn',
            'gaze_after_s' => 3,
            'allowed_objects' => [],
            'scene_change' => 'warn',
            'framing' => 'strict',
            'low_light' => 'warn',
            'liveness_during' => 'normal',
            'identity_every_s' => 20,
            'keys' => 'write',
            'network' => 'standard',
            'offline_tolerance_s' => 60,
            'battery_min' => 50,
            'saver_mode' => true,
            'voice_alerts' => true,
            'recording' => 'video',
        ];
        switch ($profile) {
            case 'strict':
                return array_merge($standard, ['voice_sensitivity' => 'high', 'liveness_during' => 'high',
                    'battery_min' => 80, 'saver_mode' => false]);
            case 'flexible':
                return array_merge($standard, [
                    'multiple_faces' => 'log', 'voice' => 'log', 'voice_sensitivity' => 'low', 'gaze' => 'log',
                    'gaze_after_s' => 10, 'scene_change' => 'log', 'framing' => 'wide', 'low_light' => 'log',
                    'liveness_during' => 'low', 'identity_every_s' => 60, 'network' => 'reduced',
                    'offline_tolerance_s' => 120, 'battery_min' => 30,
                ]);
            case 'open_book':
                return array_merge($standard, ['allowed_objects' => ['book'], 'gaze_after_s' => 10]);
            default:
                return $standard;
        }
    }

    /**
     * Convierte el valor de un formulario o de la configuración ("10", "1", "warn") al tipo del
     * control. Devuelve null si no es un valor válido.
     *
     * @param string $key
     * @param mixed $value
     * @return mixed|null
     */
    public static function clean_value(string $key, $value) {
        $controls = self::controls();
        if ($key === 'allowed_objects') {
            if (is_string($value)) {
                $value = $value === '' ? [] : explode(',', $value);
            }
            if (!is_array($value)) {
                return null;
            }
            return array_values(array_intersect(self::OBJECTS, array_map('strval', $value)));
        }
        if (!isset($controls[$key]) || $value === null || $value === '') {
            return null;
        }
        foreach ($controls[$key] as $option) {
            if (is_bool($option)) {
                if ((string) (int) $option === (string) $value || $value === $option) {
                    return $option;
                }
            } else if ((string) $option === (string) $value) {
                return $option;
            }
        }
        return null;
    }

    /**
     * Lo que guarda un cuestionario: perfil + sólo los controles que el docente cambió.
     *
     * @param string|null $json texto de quizaccess_qawana.policy
     * @return array ['profile' => string, 'overrides' => array]
     */
    public static function decode(?string $json): array {
        $data = $json ? json_decode($json, true) : null;
        $profile = is_array($data) && in_array($data['profile'] ?? null, self::PROFILES, true)
            ? $data['profile'] : self::site_default_profile();
        $overrides = [];
        foreach ((is_array($data) && is_array($data['overrides'] ?? null)) ? $data['overrides'] : [] as $key => $value) {
            $clean = self::clean_value((string) $key, $value);
            if ($clean !== null) {
                $overrides[$key] = $clean;
            }
        }
        return ['profile' => $profile, 'overrides' => $overrides];
    }

    /**
     * Texto para guardar en quizaccess_qawana.policy.
     *
     * @param string $profile
     * @param array $overrides
     * @return string
     */
    public static function encode(string $profile, array $overrides): string {
        $clean = [];
        foreach ($overrides as $key => $value) {
            $value = self::clean_value((string) $key, $value);
            if ($value !== null) {
                $clean[$key] = $value;
            }
        }
        if (!in_array($profile, self::PROFILES, true)) {
            $profile = self::DEFAULT_PROFILE;
        }
        return json_encode(['profile' => $profile, 'overrides' => (object) $clean]);
    }

    /**
     * Perfil por omisión de la institución para cuestionarios nuevos.
     *
     * @return string
     */
    public static function site_default_profile(): string {
        $p = (string) get_config('quizaccess_qawana', 'policy_profile');
        return in_array($p, self::PROFILES, true) ? $p : self::DEFAULT_PROFILE;
    }

    /**
     * Controles fijados por la institución y su valor.
     *
     * @return array clave => valor
     */
    public static function site_locked(): array {
        $locked = [];
        foreach (array_merge(array_keys(self::controls()), ['allowed_objects']) as $key) {
            if (!get_config('quizaccess_qawana', 'policy_' . $key . '_locked')) {
                continue;
            }
            $value = self::clean_value($key, get_config('quizaccess_qawana', 'policy_' . $key));
            if ($value !== null) {
                $locked[$key] = $value;
            }
        }
        return $locked;
    }

    /**
     * Configuración que se aplica: perfil, luego lo que cambió el docente y al final lo fijado
     * por la institución.
     *
     * @param string|null $json texto guardado del cuestionario (null: perfil por omisión)
     * @param array|null $locked para tests; por omisión {@see site_locked()}
     * @return array con version, profile, customized y cada control
     */
    public static function effective(?string $json, ?array $locked = null): array {
        $saved = self::decode($json);
        $values = self::profile_values($saved['profile']);
        foreach ($saved['overrides'] as $key => $value) {
            $values[$key] = $value;
        }
        foreach ($locked ?? self::site_locked() as $key => $value) {
            $values[$key] = $value;
        }
        $customized = $values != self::profile_values($saved['profile']);
        return ['version' => self::VERSION, 'profile' => $saved['profile'], 'customized' => $customized] + $values;
    }

    /**
     * Nombre visible de un valor ("Se advierte", "10 s", "Sí").
     *
     * @param string $key
     * @param mixed $value
     * @return string
     */
    public static function value_label(string $key, $value): string {
        if ($key === 'allowed_objects') {
            if (!$value) {
                return get_string('policy_objects_none', 'quizaccess_qawana');
            }
            return implode(', ', array_map(fn($o) => get_string('policy_object_' . $o, 'quizaccess_qawana'), $value));
        }
        if (is_bool($value)) {
            return get_string($value ? 'yes' : 'no');
        }
        return get_string('policy_' . $key . '_' . $value, 'quizaccess_qawana');
    }

    /**
     * Opciones de un control para un select: valor guardado => nombre visible.
     *
     * @param string $key
     * @return array
     */
    public static function choices(string $key): array {
        $out = [];
        foreach (self::controls()[$key] as $value) {
            $out[is_bool($value) ? (int) $value : $value] = self::value_label($key, $value);
        }
        return $out;
    }

    /**
     * Filas para mostrar una configuración resuelta (reporte del docente).
     *
     * @param array $effective
     * @return array [[nombre, valor]]
     */
    public static function summary(array $effective): array {
        $rows = [[get_string('policy_profile', 'quizaccess_qawana'),
            get_string('policy_profile_' . ($effective['profile'] ?? self::DEFAULT_PROFILE), 'quizaccess_qawana') .
            (!empty($effective['customized']) ? ' · ' . get_string('policy_customized', 'quizaccess_qawana') : '')]];
        foreach (array_merge(array_keys(self::controls()), ['allowed_objects']) as $key) {
            if (array_key_exists($key, $effective)) {
                $rows[] = [get_string('policy_' . $key, 'quizaccess_qawana'), self::value_label($key, $effective[$key])];
            }
        }
        return $rows;
    }
}
