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
 * virtual cameras, forbidden processes before starting, server time, evidence) do not depend on the quiz.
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
    const PROFILES = ['strict', 'standard', 'flexible', 'open_book', 'lab', 'monitor'];

    /** Objects that can be allowed (detector classes). Never the phone. */
    const OBJECTS = ['book', 'laptop', 'tv', 'remote', 'bottle', 'cup'];

    /** Instructions the student accepts before starting, in the order the app shows them. */
    const INSTRUCTIONS = ['lighting', 'background', 'framing', 'glasses', 'desk', 'recording'];

    /**
     * Controls with several choices: options, prefix of the option strings and names of the
     * quiz form fields (mode select and one checkbox per option).
     */
    const LISTS = [
        'allowed_objects' => ['options' => self::OBJECTS, 'string' => 'policy_object_',
            'mode' => 'qawanap_objects_mode', 'field' => 'qawanap_obj_', 'custom' => 'policy_objects_custom',
            'none' => 'policy_objects_none'],
        'instructions' => ['options' => self::INSTRUCTIONS, 'string' => 'policy_instruction_',
            'mode' => 'qawanap_instructions_mode', 'field' => 'qawanap_ins_', 'custom' => 'policy_instructions_custom',
            'none' => 'policy_instructions_none'],
    ];

    /**
     * Monitor only (2026-12-22): the computer has no camera, microphone or speakers. These values
     * always apply with that profile, even over what the institution locked, and the exam screen
     * is recorded and uploaded ("screen", only available in this profile).
     */
    const MONITOR_FIXED = [
        'multiple_faces' => 'off', 'voice' => 'off', 'gaze' => 'off', 'scene_change' => 'off', 'low_light' => 'off',
        'liveness_during' => 'off', 'voice_alerts' => false, 'space_photos' => false, 'background' => 'off',
        'second_camera' => 'off', 'recording' => 'screen',
    ];

    /** Monitor only: controls that make no sense there (hidden in the form and in the report). */
    const MONITOR_HIDDEN = ['multiple_faces', 'voice', 'voice_sensitivity', 'gaze', 'gaze_after_s', 'allowed_objects',
        'background', 'space_photos', 'second_camera', 'scene_change', 'framing', 'low_light', 'liveness_during',
        'identity_every_s', 'saver_mode', 'voice_alerts'];

    /** Monitor only: the only instructions that do not talk about the camera. */
    const MONITOR_INSTRUCTIONS = ['desk', 'recording'];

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
            'apps_during' => ['block', 'log', 'off'],
            'vm_remote' => ['block', 'log', 'off'],
            'network' => ['standard', 'reduced'],
            'offline_tolerance_s' => [30, 60, 120, 300],
            'battery_min' => [30, 50, 80, 100],
            'saver_mode' => [true, false],
            'voice_alerts' => [true, false],
            'recording' => ['video', 'photos', 'cloud'],
            'space_photos' => [true, false],
            'background' => ['plain', 'architectural', 'off'],
            'second_camera' => ['off', 'recommended', 'required'],
            'incidents' => ['flag', 'none'],
        ];
    }

    /**
     * Form sections (quiz and site). The controls of {@see LISTS} are rendered separately.
     *
     * @return array<string, string[]> section => controls
     */
    public static function groups(): array {
        return [
            'before' => ['instructions'],
            'people' => ['multiple_faces', 'voice', 'voice_sensitivity', 'gaze', 'gaze_after_s', 'allowed_objects'],
            'environment' => ['background', 'space_photos', 'second_camera', 'scene_change', 'framing', 'low_light'],
            'identity' => ['liveness_during', 'identity_every_s'],
            'equipment' => ['network', 'offline_tolerance_s', 'battery_min', 'saver_mode'],
            'exam' => ['incidents', 'apps_during', 'vm_remote', 'keys', 'voice_alerts', 'recording'],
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
            // Forbidden app or window on top during the exam (2026-12-22): "block" covers the
            // questions until the student closes it; "log" only records it with evidence.
            'apps_during' => 'block',
            // Virtual machine or remote desktop (2026-12-22): "block" does not let the student start
            // and covers the questions while somebody is connected; "log" only records it.
            'vm_remote' => 'block',
            'network' => 'standard',
            'offline_tolerance_s' => 60,
            'battery_min' => 50,
            'saver_mode' => true,
            'voice_alerts' => true,
            'recording' => 'video',
            'space_photos' => true,
            // Background behind the student for the verification photo (2026-12-20): "plain" (plain
            // wall, few edges), "architectural" (panels, brick, wood or patterns are fine; only
            // forbidden objects, other people or a dark background are rejected) or "off".
            'background' => 'architectural',
            // Second camera (phone at the side): off in every profile; it is enabled by hand.
            'second_camera' => 'off',
            // With "none" (Lab): nothing is flagged as an incident; answer screenshots are still kept.
            'incidents' => 'flag',
            'instructions' => self::INSTRUCTIONS,
        ];
        switch ($profile) {
            case 'strict':
                return array_merge($standard, ['voice_sensitivity' => 'high', 'liveness_during' => 'high',
                    'battery_min' => 80, 'saver_mode' => false, 'background' => 'plain']);
            case 'flexible':
                return array_merge($standard, [
                    'multiple_faces' => 'log', 'voice' => 'log', 'voice_sensitivity' => 'low', 'gaze' => 'log',
                    'gaze_after_s' => 10, 'scene_change' => 'log', 'framing' => 'wide', 'low_light' => 'log',
                    'liveness_during' => 'low', 'identity_every_s' => 60,
                    'network' => 'reduced', 'offline_tolerance_s' => 120, 'battery_min' => 30,
                ]);
            case 'open_book':
                return array_merge($standard, ['allowed_objects' => ['book'], 'gaze_after_s' => 10]);
            case 'lab':
                // Computer lab (2026-12-18): other people and noise are normal, so nothing is
                // flagged to the student and nothing interrupts them; since 2026-12-20 what the AI
                // detects is still recorded ("log") and shown in orange as "lab" in the timeline. Answer
                // screenshots are kept and the whole exam is recorded and uploaded ("cloud": kept
                // 30 days, teachers can watch and download it from the report).
                return array_merge($standard, [
                    'multiple_faces' => 'log', 'voice' => 'log', 'gaze' => 'log', 'scene_change' => 'log',
                    'framing' => 'wide', 'low_light' => 'log', 'liveness_during' => 'off', 'identity_every_s' => 300,
                    'battery_min' => 30, 'voice_alerts' => false, 'recording' => 'cloud', 'space_photos' => false,
                    'incidents' => 'none',
                    // Computers and classmates are always behind the student in a lab.
                    'background' => 'off',
                ]);
            case 'monitor':
                return array_merge($standard, self::MONITOR_FIXED, ['instructions' => self::MONITOR_INSTRUCTIONS]);
            default:
                return $standard;
        }
    }

    /**
     * Does the exam use the camera, the microphone and the biometric check? Not with "Monitor only".
     *
     * @param array $effective resolved configuration
     * @return bool
     */
    public static function uses_camera(array $effective): bool {
        return ($effective['profile'] ?? '') !== 'monitor';
    }

    /**
     * Does the exam ask for the liveness check before it starts? Same rule as the application: not
     * with "Monitor only" nor when incidents are not flagged ("Computer lab").
     *
     * @param array $effective resolved configuration
     * @return bool
     */
    public static function asks_liveness(array $effective): bool {
        return self::uses_camera($effective) && ($effective['incidents'] ?? '') !== 'none';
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
        if (isset(self::LISTS[$key])) {
            if (is_string($value)) {
                $value = $value === '' ? [] : explode(',', $value);
            }
            if (!is_array($value)) {
                return null;
            }
            return array_values(array_intersect(self::LISTS[$key]['options'], array_map('strval', $value)));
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
        foreach (array_merge(array_keys(self::controls()), array_keys(self::LISTS)) as $key) {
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
     * institution locked. With "Monitor only", what needs a camera stays off whatever they say.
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
        if ($saved['profile'] === 'monitor') {
            $values = array_merge($values, self::MONITOR_FIXED);
            $values['instructions'] = array_values(array_intersect($values['instructions'], self::MONITOR_INSTRUCTIONS));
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
        if (isset(self::LISTS[$key])) {
            if (!$value) {
                return get_string(self::LISTS[$key]['none'], 'quizaccess_qawana');
            }
            $prefix = self::LISTS[$key]['string'];
            return implode(', ', array_map(fn($o) => get_string($prefix . $o, 'quizaccess_qawana'), $value));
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
        $hidden = self::uses_camera($effective) ? [] : self::MONITOR_HIDDEN;
        foreach (array_merge(array_keys(self::controls()), array_keys(self::LISTS)) as $key) {
            if (array_key_exists($key, $effective) && !in_array($key, $hidden, true)) {
                $rows[] = [get_string('policy_' . $key, 'quizaccess_qawana'), self::value_label($key, $effective[$key])];
            }
        }
        return $rows;
    }
}
