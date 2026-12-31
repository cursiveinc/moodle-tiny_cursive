<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Tiny cursive plugin event.
 *
 * @package tiny_cursive
 * @copyright  CTI <info@cursivetechnology.com>
 * @author kuldeep singh <mca.kuldeep.sekhon@gmail.com>
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$observers = [
    [
        'eventname' => '\mod_forum\event\post_created',
        'callback' => '\tiny_cursive\observers::observer_login',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        'eventname' => '\mod_forum\event\post_updated',
        'callback' => '\tiny_cursive\observers::post_updated',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        'eventname' => '\mod_forum\event\discussion_created',
        'callback' => '\tiny_cursive\observers::discussion_created',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        // Registered by event name only. If mod_diary is not installed the event is never
        // raised, so this observer simply never fires - tiny_cursive has no hard dependency
        // on mod_diary and never looks it up.
        'eventname' => '\mod_diary\event\entry_created',
        'callback' => '\tiny_cursive\observers::entry_created',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        'eventname' => '\mod_diary\event\entry_updated',
        'callback' => '\tiny_cursive\observers::entry_updated',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        // A file submission was saved in an assignment: read any Cursive attestation its PDFs carry.
        'eventname' => '\assignsubmission_file\event\assessable_uploaded',
        'callback' => '\tiny_cursive\observers::file_submission_uploaded',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        // A submission was removed: its attestation rows go with it.
        'eventname' => '\mod_assign\event\submission_removed',
        'callback' => '\tiny_cursive\observers::submission_removed',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        // An activity was deleted: its attestation rows go with it.
        'eventname' => '\core\event\course_module_deleted',
        'callback' => '\tiny_cursive\observers::course_module_deleted',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\course_reset_ended',
        'callback' => '\tiny_cursive\observers::reset_tracking_data',
        'internal' => true,
        'priority' => 9999,
    ],
    [
        'eventname' => '\core\event\course_restored',
        'callback' => '\tiny_cursive\observers::course_restored',
        'internal' => true,
        'priority' => 9999,
    ],
];
