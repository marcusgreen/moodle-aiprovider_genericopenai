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

namespace aiprovider_genericopenai\privacy;

use aiprovider_genericopenai\screening_log;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider implementation for Generic OpenAI provider
 *
 * The plugin stores the content screening log, which holds the guard verdict on responses made for a user.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2024 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    #[\Override]
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link('aiprovider_genericopenai', [
            'prompttext' => 'privacy:metadata:aiprovider_genericopenai:prompttext',
            'model' => 'privacy:metadata:aiprovider_genericopenai:model',
            'numberimages' => 'privacy:metadata:aiprovider_genericopenai:numberimages',
            'responseformat' => 'privacy:metadata:aiprovider_genericopenai:responseformat',
        ], 'privacy:metadata:aiprovider_genericopenai:externalpurpose');

        $collection->add_external_location_link('aiprovider_genericopenai_guard', [
            'generatedcontent' => 'privacy:metadata:aiprovider_genericopenai_guard:generatedcontent',
        ], 'privacy:metadata:aiprovider_genericopenai_guard');

        $collection->add_database_table(screening_log::TABLE, [
            'userid' => 'privacy:metadata:screen:userid',
            'contextid' => 'privacy:metadata:screen:contextid',
            'actionname' => 'privacy:metadata:screen:actionname',
            'model' => 'privacy:metadata:screen:model',
            'guardmodel' => 'privacy:metadata:screen:guardmodel',
            'categories' => 'privacy:metadata:screen:categories',
            'verdict' => 'privacy:metadata:screen:verdict',
            'excerpt' => 'privacy:metadata:screen:excerpt',
            'timerequested' => 'privacy:metadata:screen:timerequested',
            'timecreated' => 'privacy:metadata:screen:timecreated',
        ], 'privacy:metadata:screen');

        return $collection;
    }

    #[\Override]
    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $contextlist->add_from_sql(
            'SELECT contextid FROM {' . screening_log::TABLE . '} WHERE userid = :userid',
            ['userid' => $userid],
        );
        return $contextlist;
    }

    #[\Override]
    public static function get_users_in_context(userlist $userlist) {
        $userlist->add_from_sql(
            'userid',
            'SELECT userid FROM {' . screening_log::TABLE . '} WHERE contextid = :contextid',
            ['contextid' => $userlist->get_context()->id],
        );
    }

    #[\Override]
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            $records = $DB->get_records(
                screening_log::TABLE,
                ['userid' => $userid, 'contextid' => $context->id],
                'timecreated, id',
            );
            if (!$records) {
                continue;
            }
            $data = [];
            foreach ($records as $record) {
                $data[] = (object) [
                    'actionname' => $record->actionname,
                    'model' => $record->model,
                    'guardmodel' => $record->guardmodel,
                    'categories' => $record->categories,
                    'verdict' => $record->verdict,
                    'excerpt' => $record->excerpt,
                    'timerequested' => transform::datetime($record->timerequested),
                    'timecreated' => transform::datetime($record->timecreated),
                ];
            }
            writer::with_context($context)->export_data(
                [get_string('privacy:screeninglog', 'aiprovider_genericopenai')],
                (object) ['flaggedresponses' => $data],
            );
        }
    }

    #[\Override]
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;

        $DB->delete_records(screening_log::TABLE, ['contextid' => $context->id]);
    }

    /**
     * Delete multiple users within a single context.
     *
     * @param approved_userlist $userlist The approved context and user information to delete information for.
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;

        $userids = $userlist->get_userids();
        if (!$userids) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['contextid'] = $userlist->get_context()->id;
        $DB->delete_records_select(screening_log::TABLE, "contextid = :contextid AND userid {$insql}", $params);
    }

    #[\Override]
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;

        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contextids() as $contextid) {
            $DB->delete_records(screening_log::TABLE, ['userid' => $userid, 'contextid' => $contextid]);
        }
    }
}
