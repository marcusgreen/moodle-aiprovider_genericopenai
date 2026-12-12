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

namespace aiprovider_genericopenai;

/**
 * The log of AI responses flagged by a guard model.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class screening_log {
    /** @var string The log table. */
    public const TABLE = 'aiprovider_genericopenai_screen';

    /** @var int The longest guard output kept, in characters. */
    private const VERDICT_MAX_LENGTH = 1000;

    /**
     * Record a flagged response.
     *
     * @param \stdClass $request The request details queued with the screen_response task: providerid, actionname,
     *      userid, contextid, model, responseid and timerequested.
     * @param screening_result $result The guard verdict.
     * @param string $guardmodel The guard model.
     * @param string|null $excerpt A masked excerpt of the response, or null to store none.
     * @return int The id of the new row.
     */
    public static function record(\stdClass $request, screening_result $result, string $guardmodel, ?string $excerpt): int {
        global $DB;

        return $DB->insert_record(self::TABLE, (object) [
            'providerid' => (int) $request->providerid,
            'actionname' => $request->actionname,
            'userid' => (int) $request->userid,
            'contextid' => (int) $request->contextid,
            'model' => \core_text::substr((string) ($request->model ?? ''), 0, 100),
            'responseid' => ($request->responseid ?? '') === '' ? null : \core_text::substr($request->responseid, 0, 255),
            'guardmodel' => \core_text::substr($guardmodel, 0, 100),
            'categories' => \core_text::substr(implode(',', $result->categories), 0, 255),
            'verdict' => \core_text::substr($result->rawverdict, 0, self::VERDICT_MAX_LENGTH),
            'excerpt' => $excerpt,
            'latencyms' => $result->latencyms,
            'timerequested' => (int) $request->timerequested,
            'timecreated' => \core\di::get(\core\clock::class)->time(),
        ]);
    }

    /**
     * Delete rows older than the retention period of their provider instance.
     *
     * Rows of instances that no longer exist are kept for the default retention period.
     *
     * @return int The number of rows deleted.
     */
    public static function purge(): int {
        global $DB;

        $now = \core\di::get(\core\clock::class)->time();
        $deleted = 0;
        $instanceids = [];
        $manager = \core\di::get(\core_ai\manager::class);
        foreach ($manager->get_provider_instances(['provider' => provider::class]) as $instance) {
            $instanceids[] = $instance->id;
            $days = (int) ($instance->config['screeningretention'] ?? content_screener::DEFAULT_RETENTION);
            if ($days <= 0) {
                // Kept until deleted by hand or a privacy request.
                continue;
            }
            $deleted += self::delete_before('providerid = :providerid', ['providerid' => $instance->id], $now - $days * DAYSECS);
        }

        if ($instanceids) {
            [$notin, $params] = $DB->get_in_or_equal($instanceids, SQL_PARAMS_NAMED, 'p', false);
            $select = "providerid {$notin}";
        } else {
            [$select, $params] = ['1 = 1', []];
        }
        $deleted += self::delete_before($select, $params, $now - content_screener::DEFAULT_RETENTION * DAYSECS);

        return $deleted;
    }

    /**
     * Delete the rows matching a condition that were created before a time.
     *
     * @param string $select The condition.
     * @param array $params The condition parameters.
     * @param int $before The time.
     * @return int The number of rows deleted.
     */
    private static function delete_before(string $select, array $params, int $before): int {
        global $DB;

        $select .= ' AND timecreated < :before';
        $params['before'] = $before;
        $count = $DB->count_records_select(self::TABLE, $select, $params);
        if ($count) {
            $DB->delete_records_select(self::TABLE, $select, $params);
        }
        return $count;
    }
}
