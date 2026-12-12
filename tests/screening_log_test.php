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

use aiprovider_genericopenai\test\testcase_helper_trait;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the content screening log.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\screening_log
 * @covers     \aiprovider_genericopenai\task\purge_screening_log
 */
#[CoversClass(screening_log::class)]
#[CoversClass(task\purge_screening_log::class)]
final class screening_log_test extends \advanced_testcase {
    use testcase_helper_trait;

    /**
     * Record a flagged response for a provider instance.
     *
     * @param int $providerid The provider instance id.
     * @return int The row id.
     */
    private function record(int $providerid): int {
        $request = (object) [
            'providerid' => $providerid,
            'actionname' => 'generate_text',
            'userid' => 2,
            'contextid' => \context_system::instance()->id,
            'model' => 'gpt-4o',
            'responseid' => '',
            'timerequested' => 1000,
        ];
        $result = new screening_result(
            flagged: true,
            categories: ['email', 'phone'],
            rawverdict: str_repeat('x', 2000),
            latencyms: 42
        );
        return screening_log::record($request, $result, 'guard-model', null);
    }

    /**
     * Test a row is recorded.
     */
    public function test_record(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(5000);

        $row = $DB->get_record(screening_log::TABLE, ['id' => $this->record(7)]);

        $this->assertEquals(7, $row->providerid);
        $this->assertSame('email,phone', $row->categories);
        $this->assertSame(1000, \core_text::strlen($row->verdict));
        $this->assertNull($row->responseid);
        $this->assertNull($row->excerpt);
        $this->assertEquals(42, $row->latencyms);
        $this->assertEquals(1000, $row->timerequested);
        $this->assertEquals($clock->time(), $row->timecreated);
    }

    /**
     * Test rows are purged by the retention period of their instance.
     */
    public function test_purge(): void {
        global $DB;
        $this->resetAfterTest();
        $clock = $this->mock_clock_with_frozen(1000 * DAYSECS);

        $tenday = $this->create_provider(\core_ai\aiactions\generate_text::class, config: ['screeningretention' => 10]);
        $forever = $this->create_provider(\core_ai\aiactions\generate_text::class, config: ['screeningretention' => 0]);
        $deletedid = 9999;

        // Rows from 20 days ago and 5 days ago for each instance, and one of a deleted instance.
        foreach ([20, 5] as $daysago) {
            $clock->set_to((1000 - $daysago) * DAYSECS);
            $this->record($tenday->id);
            $this->record($forever->id);
        }
        $clock->set_to((1000 - content_screener::DEFAULT_RETENTION - 1) * DAYSECS);
        $this->record($deletedid);
        $clock->set_to(1000 * DAYSECS);

        ob_start();
        (new task\purge_screening_log())->execute();
        ob_end_clean();

        $this->assertSame(1, $DB->count_records(screening_log::TABLE, ['providerid' => $tenday->id]));
        $this->assertSame(2, $DB->count_records(screening_log::TABLE, ['providerid' => $forever->id]));
        $this->assertSame(0, $DB->count_records(screening_log::TABLE, ['providerid' => $deletedid]));
    }
}
