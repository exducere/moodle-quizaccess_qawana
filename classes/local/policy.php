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
 * Proctoring configuration of each quiz.
 *
 * Three levels:
 *  1. Institution (site settings): default profile for new quizzes and, for each
 *     control, a value that can be "locked" so teachers cannot change it.
 *  2. Quiz (teacher): profile and, optionally, individual controls.
 *  3. Whatever the institution locked always wins.
 *
 * The app receives the resolved configuration ({@see effective()}) from quizaccess_qawana_get_exams
 * and validates it again (same keys and values). Anything not listed here is not configurable:
 * the fixed checks (updates, full screen, single display, identity and liveness at start,
 * virtual cameras, forbidden processes, server time, evidence) do not depend on the quiz.
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class policy {
    /** Format version understood by the app. */
    const VERSION = 1;

    /** Default profile (what the app did before). */
    const DEFAULT_PROFILE = 'standard';

    /** Profiles, in the order they are offered. */
    const PROFILES = ['strict', 'standard', 'flexible', 'open_book'];

    /** Objects that can be allowed (detector classes). Never the phone. */
    const OBJECTS = ['book', 'laptop', 'tv', 'remote', 'bottle', 'cup'];

    /**
     * Configurable controls and their possible values (in form order).
     * Numbers are integers and yes/no values are bool, as in the app.
     *
     * @return array key => values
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
            'space_photos' => [true, false],
            'second_camera' => ['off', 'recommended', 'required'],
        ];
    }

    /**
     * Form sections (quiz and site). `allowed_objects` is rendered separately, at the end of
     * its section.
     *
     * @return array<string, string[]> section => controls
     */
    public static function groups(): array {
        return [
            'people' => ['multiple_faces', 'voice', 'voice_sensitivity', 'gaze', 'gaze_after_s', 'allowed_objects'],
            'environment' => ['space_photos', 'second_camera', 'scene_change', 'framing', 'low_light'],
            'identity' => ['liveness_during', 'identity_every_s'],
            'equipment' => ['network', 'offline_tolerance_s', 'battery_min', 'saver_mode'],
            'exam' => ['keys', 'voice_alerts', 'recording'],
        ];
    }

    /**
     * Values of a profile (the same profiles as the app).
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
            'space_photos' => true,
            // Second camera (phone at the side): off in every profile; it is enabled by hand.
            'second_camera' => 'off',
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
     * Converts a value from a form or from the configuration ("10", "1", "warn") to the type of
     * the control. Returns null if the value is not valid.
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
     * What a quiz stores: profile plus only the controls the teacher changed.
     *
     * @param string|null $json text from quizaccess_qawana.policy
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
     * Text to store in quizaccess_qawana.policy.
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
     * Institution's default profile for new quizzes.
     *
     * @return string
     */
    public static function site_default_profile(): string {
        $p = (string) get_config('quizaccess_qawana', 'policy_profile');
        return in_array($p, self::PROFILES, true) ? $p : self::DEFAULT_PROFILE;
    }

    /**
     * Controls locked by the institution and their value.
     *
     * @return array key => value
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
     * Configuration in force: profile, then the teacher's changes and finally what the
     * institution locked.
     *
     * @param string|null $json stored text of the quiz (null: default profile)
     * @param array|null $locked for tests; defaults to {@see site_locked()}
     * @return array with version, profile, customized and each control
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
     * Display name of a value ("Warn", "10 s", "Yes").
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
     * Options of a control for a select: stored value => display name.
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
     * Rows to display a resolved configuration (teacher report).
     *
     * @param array $effective
     * @return array [[name, value]]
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
