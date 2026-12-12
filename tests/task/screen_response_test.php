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

use aiprovider_genericopenai\abstract_processor;
use aiprovider_genericopenai\process_generate_image;
use aiprovider_genericopenai\process_generate_text;
use aiprovider_genericopenai\screening_log;
use aiprovider_genericopenai\test\testcase_helper_trait;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for queueing and running the screen_response task.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\task\screen_response
 * @covers     \aiprovider_genericopenai\abstract_processor
 */
#[CoversClass(screen_response::class)]
#[CoversClass(abstract_processor::class)]
final class screen_response_test extends \advanced_testcase {
    use testcase_helper_trait;

    /** @var string The generated content in the text_request_success.json fixture. */
    private const FIXTURE_TEXT = 'Sure, here is some sample text';

    /**
     * Create a provider instance for text generation.
     *
     * @param array $config Settings to add to, or replace, the screening defaults.
     * @return \core_ai\provider
     */
    private function create_screening_provider(array $config = []): \core_ai\provider {
        return $this->create_provider(
            actionclass: \core_ai\aiactions\generate_text::class,
            actionconfig: ['systeminstruction' => ''],
            config: $config + [
                'screeningenabled' => 1,
                'screeningmodel' => 'guard-model',
                'screeningprompt' => 'Check this.',
                'screeningparser' => 'auto',
            ],
        );
    }

    /**
     * Process a generate text action, with a mocked successful response.
     *
     * @param \core_ai\provider $provider The provider instance.
     * @param array $history Receives the HTTP requests made.
     * @return array The result of query_ai_api().
     */
    private function generate_text(\core_ai\provider $provider, array &$history = []): array {
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append(new Response(
            200,
            ['Content-Type' => 'application/json'],
            file_get_contents(self::get_fixture_path('aiprovider_genericopenai', 'text_request_success.json')),
        ));
        $action = new \core_ai\aiactions\generate_text(
            contextid: \context_system::instance()->id,
            userid: 2,
            prompttext: 'A prompt'
        );
        $processor = new process_generate_text($provider, $action);
        return (new \ReflectionMethod($processor, 'query_ai_api'))->invoke($processor);
    }

    /**
     * Get the queued screen_response tasks.
     *
     * @return screen_response[]
     */
    private function get_queued_tasks(): array {
        return \core\task\manager::get_adhoc_tasks(screen_response::class);
    }

    /**
     * Run a queued task with a mocked guard response.
     *
     * @param screen_response $task The task.
     * @param Response|null $guardresponse The guard response, or null to expect no guard request.
     * @return array The HTTP requests made.
     */
    private function run_task(screen_response $task, ?Response $guardresponse): array {
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        if ($guardresponse !== null) {
            $mock->append($guardresponse);
        }
        ob_start();
        try {
            $task->execute();
        } finally {
            ob_end_clean();
        }
        return $history;
    }

    /**
     * Create a guard API response.
     *
     * @param string $content The guard output.
     * @return Response
     */
    private function guard_response(string $content): Response {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'choices' => [['message' => ['role' => 'assistant', 'content' => $content]]],
        ]));
    }

    /**
     * Test nothing is queued, and only the AI request is made, when screening is off.
     */
    public function test_not_queued_when_disabled(): void {
        $this->resetAfterTest();

        $history = [];
        $result = $this->generate_text(
            $this->create_provider(\core_ai\aiactions\generate_text::class, ['systeminstruction' => '']),
            $history,
        );

        $this->assertTrue($result['success']);
        $this->assertCount(1, $history);
        $this->assertEmpty($this->get_queued_tasks());
    }

    /**
     * Test a successful response is queued, with its text encrypted, and the guard is not called in the request.
     */
    public function test_queued_when_enabled(): void {
        $this->resetAfterTest();
        $provider = $this->create_screening_provider();

        $history = [];
        $result = $this->generate_text($provider, $history);

        $this->assertTrue($result['success']);
        $this->assertCount(1, $history);
        $tasks = $this->get_queued_tasks();
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assertSame(screen_response::ATTEMPTS, $task->get_attempts_available());

        $data = $task->get_custom_data();
        $this->assertEquals($provider->id, $data->providerid);
        $this->assertSame('generate_text', $data->actionname);
        $this->assertEquals(2, $data->userid);
        $this->assertSame('chatcmpl-9lkwPWOIiQEvI3nfcGofJcmS5lPYo', $data->responseid);
        $this->assertStringNotContainsString(self::FIXTURE_TEXT, $task->get_custom_data_as_string());
        $this->assertStringContainsString(self::FIXTURE_TEXT, \core\encryption::decrypt($data->text));
    }

    /**
     * Test failed, empty and image results are not queued.
     */
    public function test_not_queued_without_text(): void {
        $this->resetAfterTest();
        $provider = $this->create_screening_provider();
        $action = new \core_ai\aiactions\generate_text(contextid: 1, userid: 2, prompttext: 'A prompt');
        $processor = new process_generate_text($provider, $action);
        $method = new \ReflectionMethod($processor, 'queue_screening');

        $method->invoke($processor, ['success' => false, 'generatedcontent' => 'Text']);
        $method->invoke($processor, ['success' => true, 'generatedcontent' => '  ']);
        $method->invoke($processor, ['success' => true, 'sourceurl' => 'https://example.com/image.png']);

        $imageaction = new \core_ai\aiactions\generate_image(
            contextid: 1,
            userid: 2,
            prompttext: 'A prompt',
            quality: 'standard',
            aspectratio: 'square',
            numimages: 1,
            style: 'vivid'
        );
        $imageprocessor = new process_generate_image($provider, $imageaction);
        (new \ReflectionMethod($imageprocessor, 'queue_screening'))->invoke(
            $imageprocessor,
            ['success' => true, 'b64json' => 'abc', 'revisedprompt' => 'A prompt']
        );

        $this->assertEmpty($this->get_queued_tasks());
    }

    /**
     * Test a flagged response is logged.
     */
    public function test_execute_flagged(): void {
        global $DB;
        $this->resetAfterTest();
        $provider = $this->create_screening_provider();
        $this->generate_text($provider);
        $tasks = $this->get_queued_tasks();

        $history = $this->run_task(reset($tasks), $this->guard_response('{"flagged": true, "categories": ["email"]}'));

        $this->assertCount(1, $history);
        $guardbody = json_decode((string) $history[0]['request']->getBody());
        $this->assertStringContainsString(self::FIXTURE_TEXT, $guardbody->messages[1]->content);

        $rows = $DB->get_records(screening_log::TABLE);
        $this->assertCount(1, $rows);
        $row = reset($rows);
        $this->assertEquals($provider->id, $row->providerid);
        $this->assertSame('generate_text', $row->actionname);
        $this->assertEquals(2, $row->userid);
        $this->assertSame('gpt-4o-2024-05-13', $row->model);
        $this->assertSame('guard-model', $row->guardmodel);
        $this->assertSame('email', $row->categories);
        $this->assertNull($row->excerpt);
        foreach ((array) $row as $value) {
            $this->assertStringNotContainsString(self::FIXTURE_TEXT, (string) $value);
        }
    }

    /**
     * Test an excerpt is stored when the instance stores them.
     */
    public function test_execute_flagged_with_excerpt(): void {
        global $DB;
        $this->resetAfterTest();
        $this->generate_text($this->create_screening_provider(['screeningstoreexcerpt' => 1]));
        $tasks = $this->get_queued_tasks();

        $this->run_task(reset($tasks), $this->guard_response("unsafe\nS7"));

        $row = $DB->get_record(screening_log::TABLE, []);
        $this->assertSame('privacy', $row->categories);
        $this->assertStringStartsWith(self::FIXTURE_TEXT, $row->excerpt);
    }

    /**
     * Test a clean response is not logged.
     */
    public function test_execute_clean(): void {
        global $DB;
        $this->resetAfterTest();
        $this->generate_text($this->create_screening_provider());
        $tasks = $this->get_queued_tasks();

        $this->run_task(reset($tasks), $this->guard_response('{"flagged": false, "categories": []}'));

        $this->assertSame(0, $DB->count_records(screening_log::TABLE));
    }

    /**
     * Test the guard is not called if screening was turned off, or the instance deleted, after queueing.
     */
    public function test_execute_no_longer_enabled(): void {
        global $DB;
        $this->resetAfterTest();
        $manager = \core\di::get(\core_ai\manager::class);

        $provider = $this->create_screening_provider();
        $this->generate_text($provider);
        $tasks = $this->get_queued_tasks();
        $config = $provider->config;
        $config['screeningenabled'] = 0;
        $manager->update_provider_instance($provider, $config);
        $this->assertCount(0, $this->run_task(reset($tasks), null));

        $provider = $this->create_screening_provider();
        $this->generate_text($provider);
        $tasks = array_filter($this->get_queued_tasks(), fn($task) => $task->get_custom_data()->providerid == $provider->id);
        $manager->delete_provider_instance($provider);
        $this->assertCount(0, $this->run_task(reset($tasks), null));

        $this->assertSame(0, $DB->count_records(screening_log::TABLE));
    }

    /**
     * Test a temporary guard failure is retried, except on the last attempt.
     */
    public function test_execute_retry(): void {
        $this->resetAfterTest();
        $this->generate_text($this->create_screening_provider());
        $tasks = $this->get_queued_tasks();
        $task = reset($tasks);

        try {
            $this->run_task($task, new Response(503));
            $this->fail('A temporary failure should throw so the task is tried again.');
        } catch (\moodle_exception $e) {
            $this->assertSame('error:screening', $e->errorcode);
        }

        // On the last attempt, the task ends so that the response text does not stay in the queue.
        $task->set_attempts_available(1);
        $this->run_task($task, new Response(503));

        // A failure that will not pass is not retried.
        $task->set_attempts_available(3);
        $this->run_task($task, new Response(401));
        $this->run_task($task, $this->guard_response('I cannot tell.'));
    }
}
