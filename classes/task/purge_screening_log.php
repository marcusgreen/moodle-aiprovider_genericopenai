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

use aiprovider_genericopenai\screening_log;

/**
 * Delete content screening log rows older than the retention period of their provider instance.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class purge_screening_log extends \core\task\scheduled_task {
    #[\Override]
    public function get_name(): string {
        return get_string('task:purgescreeninglog', 'aiprovider_genericopenai');
    }

    #[\Override]
    public function execute(): void {
        $deleted = screening_log::purge();
        mtrace("Deleted {$deleted} content screening log rows.");
    }
}
