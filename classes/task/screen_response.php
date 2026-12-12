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

namespace aiprovider_genericopenai\task;

use aiprovider_genericopenai\content_screener;
use aiprovider_genericopenai\helper;
use aiprovider_genericopenai\screening_log;
use aiprovider_genericopenai\screening_result;

/**
 * Screen one AI response with the guard model of its provider instance, and log it if flagged.
 *
 * The response text is held encrypted in the task custom data until the task runs.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class screen_response extends \core\task\adhoc_task {
    /** @var int The number of times the task is run before a guard that cannot be reached is given up on. */
    public const ATTEMPTS = 3;

    /**
     * Queue a response for screening.
     *
     * @param \aiprovider_genericopenai\provider $provider The provider instance that produced the response.
     * @param \core_ai\aiactions\base $action The action that was processed.
     * @param array $result The successful result of the action, with generatedcontent, id and model.
     */
    public static function queue(
        \aiprovider_genericopenai\provider $provider,
        \core_ai\aiactions\base $action,
        array $result,
    ): void {
        $task = new self();
        $task->set_custom_data([
            'providerid' => $provider->id,
            'actionname' => $action::get_basename(),
            'userid' => $action->get_configuration('userid'),
            'contextid' => $action->get_configuration('contextid'),
            'model' => $result['model'] ?? '',
            'responseid' => $result['id'] ?? '',
            'timerequested' => $action->get_configuration('timecreated'),
            'text' => \core\encryption::encrypt($result['generatedcontent']),
        ]);
        $task->set_attempts_available(self::ATTEMPTS);
        \core\task\manager::queue_adhoc_task($task);
    }

    #[\Override]
    public function get_name(): string {
        return get_string('task:screenresponse', 'aiprovider_genericopenai');
    }

    #[\Override]
    public function execute(): void {
        $data = $this->get_custom_data();

        $provider = helper::get_provider((int) $data->providerid);
        if ($provider === null || !content_screener::is_enabled($provider)) {
            mtrace('Screening is no longer enabled for this provider instance. The response was not screened.');
            return;
        }

        $text = \core\encryption::decrypt($data->text);
        $result = content_screener::screen($text, $provider);

        if ($result->error !== null) {
            mtrace("Guard model request failed ({$result->error}): {$result->rawverdict}");
            // Try again for a temporary failure, unless this is the last attempt. A task that fails on its last
            // attempt is kept in the queue for a time, with the response text, so it ends here instead.
            if ($result->retry && $this->get_attempts_available() > 1) {
                throw new \moodle_exception('error:screening', 'aiprovider_genericopenai');
            }
            return;
        }

        if (!$result->flagged) {
            return;
        }

        $excerpt = !empty($provider->config['screeningstoreexcerpt']) ? content_screener::mask_excerpt($text) : null;
        screening_log::record($data, $result, content_screener::get_model($provider), $excerpt);
        mtrace('Response flagged: ' . (implode(', ', $result->categories) ?: '-'));
    }
}
