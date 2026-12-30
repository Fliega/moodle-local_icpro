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

namespace local_icpro\task;

use local_icpro\studio\ai_builder;

/**
 * Creates drafts with the language model, because an answer can take minutes.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class build_content extends \core\task\adhoc_task {
    #[\Override]
    public function execute() {
        $data = $this->get_custom_data();
        $context = \context::instance_by_id($data->contextid, IGNORE_MISSING);
        $userid = $this->get_userid();
        // The rights may have changed since the job was queued.
        if (
            !$context || !has_capability('local/icpro:useai', $context, $userid)
                || !has_capability('moodle/contentbank:upload', $context, $userid)
        ) {
            mtrace('The person has no right to create content here any more.');
            return;
        }
        try {
            $made = ai_builder::build(
                $context,
                $userid,
                $data->title,
                $data->material,
                (int) $data->questions,
                (int) $data->cards,
                (string) $data->language
            );
            $text = get_string('message_ready', 'local_icpro', ['title' => $data->title, 'count' => count($made)]);
        } catch (\moodle_exception $e) {
            // Asking again costs money, so the person decides about it.
            mtrace('No content: ' . $e->getMessage());
            $text = get_string('message_failed', 'local_icpro', ['title' => $data->title, 'reason' => $e->getMessage()]);
        }
        $this->tell($userid, $context, $text);
    }

    #[\Override]
    public function retry_until_success(): bool {
        return false;
    }

    /**
     * Send the result.
     *
     * @param int $userid
     * @param \context $context
     * @param string $text Plain text.
     */
    private function tell(int $userid, \context $context, string $text): void {
        $message = new \core\message\message();
        $message->component = 'local_icpro';
        $message->name = 'studio';
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $userid;
        $message->subject = get_string('tab_studio', 'local_icpro');
        $message->fullmessage = $text;
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = '<p>' . s($text) . '</p>';
        $message->smallmessage = $text;
        $message->notification = 1;
        $message->contexturl = (new \moodle_url('/contentbank/index.php', ['contextid' => $context->id]))->out(false);
        $message->contexturlname = get_string('contentbank', 'core');
        message_send($message);
    }
}
