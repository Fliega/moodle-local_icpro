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
 * Web services of Interactive Content Pro.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_icpro_submit_attempt' => [
        'classname' => \local_icpro\external\submit_attempt::class,
        'description' => 'Hand in the answers of an attempt',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/h5pactivity:view',
    ],
    'local_icpro_save_state' => [
        'classname' => \local_icpro\external\save_state::class,
        'description' => 'Keep the state of the player',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/h5pactivity:view',
    ],
    'local_icpro_record_events' => [
        'classname' => \local_icpro\external\record_events::class,
        'description' => 'Store events of the player',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/h5pactivity:view',
    ],
    'local_icpro_verify_seb' => [
        'classname' => \local_icpro\external\verify_seb::class,
        'description' => 'Check the configuration key of Safe Exam Browser',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'mod/h5pactivity:view',
    ],
    'local_icpro_sync_embedded' => [
        'classname' => \local_icpro\external\sync_embedded::class,
        'description' => 'Store the result of an embedded H5P',
        'type' => 'write',
        'ajax' => true,
    ],
    'local_icpro_rate_card' => [
        'classname' => \local_icpro\external\rate_card::class,
        'description' => 'Note how well a card was remembered',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/icpro:recall',
    ],
    'local_icpro_live_state' => [
        'classname' => \local_icpro\external\live_state::class,
        'description' => 'Current state of a live round',
        'type' => 'read',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/icpro:joinlive',
    ],
    'local_icpro_live_answer' => [
        'classname' => \local_icpro\external\live_answer::class,
        'description' => 'Answer a question of a live round',
        'type' => 'write',
        'ajax' => true,
        'readonlysession' => true,
        'capabilities' => 'local/icpro:joinlive',
    ],
    'local_icpro_live_control' => [
        'classname' => \local_icpro\external\live_control::class,
        'description' => 'Move a live round on',
        'type' => 'write',
        'ajax' => true,
        'capabilities' => 'local/icpro:hostlive',
    ],
];
