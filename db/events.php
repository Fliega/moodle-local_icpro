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
 * Events that Interactive Content Pro listens to.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    ['eventname' => '\mod_h5pactivity\event\statement_received', 'callback' => '\local_icpro\observer::statement_received'],
    ['eventname' => '\core\event\course_module_deleted', 'callback' => '\local_icpro\observer::module_deleted'],
    ['eventname' => '\core\event\course_module_updated', 'callback' => '\local_icpro\observer::module_updated'],
    ['eventname' => '\mod_book\event\chapter_created', 'callback' => '\local_icpro\observer::module_updated'],
    ['eventname' => '\mod_book\event\chapter_updated', 'callback' => '\local_icpro\observer::module_updated'],
    ['eventname' => '\mod_book\event\chapter_deleted', 'callback' => '\local_icpro\observer::module_updated'],
    ['eventname' => '\mod_lesson\event\page_created', 'callback' => '\local_icpro\observer::module_updated'],
    ['eventname' => '\mod_lesson\event\page_updated', 'callback' => '\local_icpro\observer::module_updated'],
    ['eventname' => '\mod_lesson\event\page_deleted', 'callback' => '\local_icpro\observer::module_updated'],
    ['eventname' => '\core\event\contentbank_content_updated', 'callback' => '\local_icpro\observer::content_updated'],
    ['eventname' => '\core\event\contentbank_content_deleted', 'callback' => '\local_icpro\observer::content_deleted'],
    ['eventname' => '\core\event\course_reset_ended', 'callback' => '\local_icpro\observer::course_reset'],
];
