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

namespace quizaccess_qawana\task;

/**
 * Scheduled task: delivers Qawana support replies to the students who reported from the app.
 *
 * Qawana does not keep student names or email addresses, so the reply is sent from Moodle with
 * its own messaging (email and notifications, as each user has them configured).
 *
 * @package    quizaccess_qawana
 * @copyright  2026 Exducere Online
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class deliver_support_replies extends \core\task\scheduled_task {
    /**
     * Task name.
     *
     * @return string
     */
    public function get_name() {
        return get_string('tasksupportreplies', 'quizaccess_qawana');
    }

    /**
     * Runs the task (does nothing until the site is linked with Qawana).
     */
    public function execute() {
        if (!get_config('quizaccess_qawana', 'siteid')) {
            return;
        }
        $api = new \quizaccess_qawana\local\api_client();
        $notices = $api->get_support_notices();
        $done = [];
        foreach ($notices as $n) {
            if (self::deliver($n)) {
                $done[] = (int) $n->id;
            }
        }
        if ($done) {
            $api->ack_support_notices($done);
        }
        mtrace('Qawana: ' . count($done) . ' support replies delivered.');
    }

    /**
     * Sends one reply as a Moodle message.
     *
     * @param \stdClass $n id, moodle_user_id, numero, respuesta, estado, lang
     * @return bool true when it was sent or can never be sent (deleted user, or someone who does not use Qawana).
     */
    public static function deliver(\stdClass $n): bool {
        global $DB;
        $user = $DB->get_record('user', ['id' => (int) $n->moodle_user_id, 'deleted' => 0]);
        if (!$user) {
            return true;
        }
        // The id comes from outside: only people who use Qawana on this site can get a message.
        if (!\quizaccess_qawana\local\directory::can_receive_support((int) $user->id)) {
            return true;
        }
        $reply = trim((string) ($n->respuesta ?? ''));
        $state = (string) ($n->estado ?? '');
        // A change of status alone is only worth a message when the report is solved or closed.
        if ($reply === '' && !in_array($state, ['resolved', 'closed'], true)) {
            return true;
        }
        $lang = !empty($user->lang) ? $user->lang : null;
        $sm = get_string_manager();
        $a = (object) ['number' => (string) $n->numero, 'reply' => $reply];
        $subject = $sm->get_string('supportreplysubject', 'quizaccess_qawana', $a, $lang);
        if ($reply !== '') {
            $text = $sm->get_string('supportreplybody', 'quizaccess_qawana', $a, $lang);
        } else {
            $text = $sm->get_string('supportreply' . ($state === 'closed' ? 'closed' : 'resolved'), 'quizaccess_qawana', $a, $lang);
        }

        $message = new \core\message\message();
        $message->component = 'quizaccess_qawana';
        $message->name = 'supportreply';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $user;
        $message->subject = $subject;
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = nl2br(s($text));
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->courseid = SITEID;
        return (bool) message_send($message);
    }
}
