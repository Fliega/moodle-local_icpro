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
 * Fills a test site with a large course: an exam, an essay and a film with the attempts of many learners.
 *
 * All attempts run through the same functions as attempts in the browser. Never use this on a production site.
 *
 * @package    local_icpro
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

use local_icpro\analytics\telemetry;
use local_icpro\gradebook\rubric;
use local_icpro\local\config;
use local_icpro\local\package;
use local_icpro\local\session;
use local_icpro\local\submission_service;
use local_icpro\shield\content_tree;
use local_icpro\studio\h5p_factory;

[$options] = cli_get_params(['learners' => 300, 'password' => '', 'film' => '', 'help' => false], ['h' => 'help']);
if ($options['help'] || $options['password'] === '') {
    cli_writeln('Creates the course ICPROn with an exam, an essay and a film, and lets many learners work through them.

--learners=N     Number of learners, 300 without this option
--password=TEXT  Password of all new accounts
--film=PATH      Full path of an MP4 file of two minutes. Without it the film has numbers, but no picture');
    exit($options['help'] ? 0 : 1);
}

mt_srand(7);
\core\session\manager::set_user(get_admin());
set_config('noemailever', 1);
$generator = new testing_data_generator();
$number = 1;
while ($DB->record_exists('course', ['shortname' => "ICPRO$number"])) {
    $number++;
}
$name = "icpro$number";
$course = $generator->create_course(['fullname' => 'Cell Biology: Structure & Function', 'shortname' => "ICPRO$number",
    'numsections' => 1, 'enablecompletion' => 1]);
// No welcome messages to the new accounts.
$DB->set_field('enrol', 'customint1', 0, ['courseid' => $course->id, 'enrol' => 'manual']);

// People. Every tenth learner is in no group.
$first = ['Ada', 'Ben', 'Chiara', 'David', 'Elif', 'Farid', 'Grace', 'Hugo', 'Ines', 'Jonas'];
$last = ['Keller', "O'Neill", 'Yılmaz', 'Martín', 'Nguyễn', 'Müller-Lüdenscheidt', 'Zhang'];
$groups = [];
foreach (['Monday & Tuesday', 'Wednesday', 'Thursday', 'Friday'] as $groupname) {
    $groups[] = $generator->create_group(['courseid' => $course->id, 'name' => $groupname]);
}
$person = function (string $username, string $firstname, string $lastname, string $role) use ($generator, $course, $options) {
    $user = $generator->create_user(['username' => $username, 'password' => $options['password'], 'firstname' => $firstname,
        'lastname' => $lastname, 'email' => "$username@example.com"]);
    $generator->enrol_user($user->id, $course->id, $role);
    return $user;
};
$person("{$name}teacher", 'Miriam', 'Vogt', 'editingteacher');
$tutor = $person("{$name}tutor", 'Tom', 'Tutor', 'teacher');
$generator->create_group_member(['groupid' => $groups[1]->id, 'userid' => $tutor->id]);
$person("{$name}nogroup", 'Nora', 'Santos', 'teacher');
$learners = [];
for ($i = 1; $i <= $options['learners']; $i++) {
    $learners[] = $person($name . $i, $first[$i % 10], $last[$i % 7], 'student');
    if ($i % 10) {
        $generator->create_group_member(['groupid' => $groups[$i % 4]->id, 'userid' => end($learners)->id]);
    }
}
cli_writeln("Course ICPRO$number: {$options['learners']} learners");

// Activities.
$add = function (string $title, string $library, \stdClass $params, array $settings, array $files = []) use ($generator, $course) {
    global $USER;
    $draft = file_get_unused_draft_itemid();
    get_file_storage()->create_file_from_pathname(['contextid' => \core\context\user::instance($USER->id)->id,
        'component' => 'user', 'filearea' => 'draft', 'itemid' => $draft, 'filepath' => '/', 'filename' => 'content.h5p',
        'userid' => $USER->id], package::build($library, $params, $title, $files));
    $activity = $generator->create_module('h5pactivity', ['course' => $course->id, 'name' => $title, 'packagefile' => $draft,
        'section' => 1, 'groupmode' => SEPARATEGROUPS]);
    config::save($activity->cmid, $settings);
    cli_writeln("$title: /mod/h5pactivity/view.php?id=$activity->cmid");
    return (int) $activity->cmid;
};
$questions = [];
for ($i = 1; $i <= 40; $i++) {
    if ($i % 4 === 0) {
        $text = '<p>{{a = rand(3, 9)}} cells divide {{b = rand(10, 40)}} times: *{{a * b}}*</p>';
        $questions[] = h5p_factory::blanks('Calculate.', [$text], "Question $i");
        continue;
    }
    $answers = [];
    foreach (['Nucleus', 'Ribosome', 'Golgi apparatus', 'Vacuole'] as $answer) {
        $answers[] = ['text' => "<div>$answer</div>", 'correct' => $answer === 'Nucleus', 'feedback' => ''];
    }
    $text = h5p_factory::html("Question $i: which part of the cell holds the DNA?");
    $questions[] = h5p_factory::multichoice($text, $answers, true, "Question $i");
}
$settings = ['shield' => 1, 'formulas' => 1, 'lockdown' => 1, 'offline' => 1, 'telemetry' => 1];
$exam = $add('Final exam: The cell', 'H5P.QuestionSet', h5p_factory::question_set($questions), $settings);
$rubric = rubric::from_text("Content | thin = 0 | main idea = 3 | complete = 5\nLanguage | hard to follow = 0 | clear = 3");
$task = h5p_factory::essay(h5p_factory::html('Why is the membrane selective?'), 'Membrane');
$settings = ['shield' => 1, 'manual' => 1, 'rubric' => $rubric->to_json()];
$essay = $add('Essay: The membrane', 'H5P.QuestionSet', h5p_factory::question_set([$task]), $settings);
$files = $options['film'] === '' ? [] : ['videos/leaf.mp4' => $options['film']];
$film = $add('Film: Inside a leaf', 'H5P.Video', (object) [
    'sources' => [(object) ['path' => 'videos/leaf.mp4', 'mime' => 'video/mp4', 'copyright' => (object) ['license' => 'U']]],
    'visuals' => (object) ['fit' => true, 'controls' => true],
    'playback' => (object) ['autoplay' => false, 'loop' => false],
    'l10n' => (object) ['name' => 'Video', 'loading' => 'Loading', 'noPlayers' => 'No player', 'noSources' => 'No source'],
    'a11y' => [],
], ['telemetry' => 1], $files);

// Attempts.
$say = fn(string $id, string $response): \stdClass => (object) [
    'verb' => (object) ['id' => 'http://adlnet.gov/expapi/verbs/answered'],
    'object' => (object) ['id' => "http://example.com/?subContentId=$id"],
    'result' => (object) ['response' => $response],
];
$handin = function (int $cmid, \stdClass $user, \stdClass $session, array $statements, int $seconds) use ($course): float {
    $service = new submission_service(get_fast_modinfo($course, $user->id)->get_cm($cmid), config::get($cmid));
    $begin = microtime(true);
    $service->submit($session->token, "real-$cmid-$user->id", (object) ['0' => $statements], $seconds);
    return microtime(true) - $begin;
};
$answer = function (\stdClass $node, bool $right): ?string {
    if ($node->library === 'H5P.MultiChoice') {
        $key = array_key_first(array_filter((array) $node->params->answers, fn($option) => $option->correct));
        return (string) ($right ? $key : ($key + 1) % 4);
    }
    if ($node->library === 'H5P.Blanks') {
        preg_match('/\*([^*]+)\*/', $node->params->questions[0], $matches);
        return $right ? $matches[1] : '17';
    }
    return null;
};
$times = [];
foreach ($learners as $k => $user) {
    \core\session\manager::set_user($user);
    // One of twenty never comes to the exam.
    if ($k % 20 !== 19) {
        $settings = config::get($exam);
        $session = session::open($settings, $user->id);
        $DB->set_field('local_icpro_session', 'timecreated', time() - 2400 - $k, ['id' => $session->id]);
        $session = session::by_token($exam, $session->token);
        $content = session::content($settings, $session, 0);
        $skill = 35 + ($k * 37) % 60;
        $age = 2380;
        $statements = [];
        $events = [(object) ['type' => 'opened', 'age' => 2400]];
        foreach (content_tree::nodes($content->params, $content->library) as $node) {
            $response = $answer($node, mt_rand(0, 99) < $skill);
            if ($response !== null) {
                $statements[] = $say($node->id, $response);
                $age = max(0, $age - mt_rand(20, 70));
                $events[] = (object) ['type' => 'answered', 'age' => $age, 'subcontent' => $node->id, 'response' => $response];
            }
        }
        if ($k % 6 === 0) {
            $events[] = (object) ['type' => 'tabhidden', 'age' => 900, 'duration' => mt_rand(3, 60)];
            $events[] = (object) ['type' => 'copy', 'age' => 700];
        }
        telemetry::record($settings, $session, $events);
        $times[] = $handin($exam, $user, $session, $statements, 2300);

        $settings = config::get($essay);
        $session = session::open($settings, $user->id);
        $content = session::content($settings, $session, 0);
        $text = 'The membrane lets small molecules pass. ' . str_repeat('Proteins carry "others" & ions (p<0.05). ', 1 + $k % 30);
        $handin($essay, $user, $session, [$say(content_tree::nodes($content->params, $content->library)[1]->id, $text)], 60);
    }
    // Two of three watch the film. Many leave near the end of the difficult part, some watch that part twice.
    if ($k % 3) {
        $settings = config::get($film);
        $stop = $k % 5 < 2 ? mt_rand(52, 66) : 120;
        $events = [['played', 0, null]];
        if ($stop > 60 && $k % 4 === 1) {
            array_push($events, ['seeked', 36, 58], ['played', 36, null]);
        }
        $events[] = [$stop === 120 ? 'ended' : 'paused', $stop, null];
        telemetry::record($settings, session::open($settings, $user->id), array_map(
            fn($event) => (object) ['type' => $event[0], 'time' => $event[1], 'response' => $event[2]],
            $events
        ));
    }
}
cli_writeln(sprintf(
    '%d exams handed in, %.0f ms on average, %.0f ms at most',
    count($times),
    1000 * array_sum($times) / count($times),
    1000 * max($times)
));
cli_writeln("Accounts: {$name}teacher, {$name}tutor (one group), {$name}nogroup, {$name}1 to $name{$options['learners']}");
