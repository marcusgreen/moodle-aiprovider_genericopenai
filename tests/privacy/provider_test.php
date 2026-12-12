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
use aiprovider_genericopenai\screening_result;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use core_privacy\tests\provider_testcase;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the privacy provider.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\privacy\provider
 */
#[CoversClass(provider::class)]
final class provider_test extends provider_testcase {
    /** @var \stdClass A user. */
    private \stdClass $user1;

    /** @var \stdClass Another user. */
    private \stdClass $user2;

    /** @var \context A course context. */
    private \context $context1;

    /** @var \context Another course context. */
    private \context $context2;

    #[\Override]
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        $this->user1 = $this->getDataGenerator()->create_user();
        $this->user2 = $this->getDataGenerator()->create_user();
        $this->context1 = \context_course::instance($this->getDataGenerator()->create_course()->id);
        $this->context2 = \context_course::instance($this->getDataGenerator()->create_course()->id);

        $this->record($this->user1, $this->context1);
        $this->record($this->user1, $this->context2);
        $this->record($this->user2, $this->context1);
    }

    /**
     * Record a flagged response.
     *
     * @param \stdClass $user The user.
     * @param \context $context The context.
     */
    private function record(\stdClass $user, \context $context): void {
        screening_log::record(
            (object) [
                'providerid' => 1,
                'actionname' => 'generate_text',
                'userid' => $user->id,
                'contextid' => $context->id,
                'model' => 'gpt-4o',
                'responseid' => 'abc',
                'timerequested' => 1000,
            ],
            new screening_result(flagged: true, categories: ['email'], rawverdict: '{"flagged": true}'),
            'guard-model',
            'j***@***.com',
        );
    }

    /**
     * Test the contexts of a user.
     */
    public function test_get_contexts_for_userid(): void {
        $contextids = provider::get_contexts_for_userid($this->user1->id)->get_contextids();
        $this->assertEqualsCanonicalizing([$this->context1->id, $this->context2->id], $contextids);
    }

    /**
     * Test the users in a context.
     */
    public function test_get_users_in_context(): void {
        $userlist = new userlist($this->context1, 'aiprovider_genericopenai');
        provider::get_users_in_context($userlist);
        $this->assertEqualsCanonicalizing([$this->user1->id, $this->user2->id], $userlist->get_userids());
    }

    /**
     * Test the export of a user's data.
     */
    public function test_export_user_data(): void {
        $this->export_context_data_for_user($this->user1->id, $this->context1, 'aiprovider_genericopenai');

        $writer = writer::with_context($this->context1);
        $this->assertTrue($writer->has_any_data());
        $data = $writer->get_data([get_string('privacy:screeninglog', 'aiprovider_genericopenai')]);
        $this->assertCount(1, $data->flaggedresponses);
        $this->assertSame('email', $data->flaggedresponses[0]->categories);
        $this->assertSame('j***@***.com', $data->flaggedresponses[0]->excerpt);
    }

    /**
     * Test deleting all data in a context.
     */
    public function test_delete_data_for_all_users_in_context(): void {
        global $DB;

        provider::delete_data_for_all_users_in_context($this->context1);

        $this->assertSame(0, $DB->count_records(screening_log::TABLE, ['contextid' => $this->context1->id]));
        $this->assertSame(1, $DB->count_records(screening_log::TABLE, ['contextid' => $this->context2->id]));
    }

    /**
     * Test deleting a user's data in a set of contexts.
     */
    public function test_delete_data_for_user(): void {
        global $DB;

        provider::delete_data_for_user(new approved_contextlist(
            $this->user1,
            'aiprovider_genericopenai',
            [$this->context1->id]
        ));

        $this->assertSame(1, $DB->count_records(screening_log::TABLE, ['userid' => $this->user1->id]));
        $this->assertSame(1, $DB->count_records(screening_log::TABLE, ['userid' => $this->user2->id]));
    }

    /**
     * Test deleting the data of a set of users in a context.
     */
    public function test_delete_data_for_users(): void {
        global $DB;

        provider::delete_data_for_users(new approved_userlist(
            $this->context1,
            'aiprovider_genericopenai',
            [$this->user2->id]
        ));

        $this->assertSame(2, $DB->count_records(screening_log::TABLE, ['userid' => $this->user1->id]));
        $this->assertSame(0, $DB->count_records(screening_log::TABLE, ['userid' => $this->user2->id]));
    }
}
