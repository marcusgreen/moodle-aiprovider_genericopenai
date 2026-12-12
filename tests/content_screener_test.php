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
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the content screener.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\content_screener
 * @covers     \aiprovider_genericopenai\screening_result
 */
#[CoversClass(content_screener::class)]
#[CoversClass(screening_result::class)]
final class content_screener_test extends \advanced_testcase {
    use testcase_helper_trait;

    /**
     * Create a provider instance with screening enabled.
     *
     * @param array $config Settings to add to, or replace, the screening defaults.
     * @return provider
     */
    private function create_screening_provider(array $config = []): provider {
        return $this->create_provider(
            actionclass: \core_ai\aiactions\generate_text::class,
            config: $config + [
                'screeningenabled' => 1,
                'screeningmodel' => 'guard-model',
                'screeningprompt' => 'Check this.',
                'screeningparser' => content_screener::PARSER_AUTO,
            ],
        );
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
     * Data provider for test_parse_verdict.
     *
     * @return array
     */
    public static function parse_verdict_provider(): array {
        return [
            'JSON flagged' => [
                '{"flagged": true, "categories": ["Email", "phone number"]}', 'auto', true, ['email', 'phone_number'],
            ],
            'JSON clean' => ['{"flagged": false, "categories": []}', 'auto', false, []],
            'JSON in text' => ["Result:\n{\"flagged\": true, \"categories\": [\"email\"]}\nDone.", 'auto', true, ['email']],
            'JSON clean ignores categories' => ['{"flagged": false, "categories": ["email"]}', 'json', false, []],
            'Llama Guard safe' => ['safe', 'auto', false, []],
            'Llama Guard unsafe' => ["unsafe\nS7,S14", 'auto', true, ['privacy', 'code_interpreter_abuse']],
            'Llama Guard unknown code' => ["unsafe\nS99", 'llamaguard', true, ['s99']],
            'Yes' => ['Yes', 'auto', true, []],
            'No' => ['No.', 'yesno', false, []],
            'Duplicate categories' => ['{"flagged": true, "categories": ["email", "EMAIL", 3]}', 'json', true, ['email']],
        ];
    }

    /**
     * Test guard output in the known formats is parsed.
     *
     * @param string $output The guard output.
     * @param string $parser The parser.
     * @param bool $flagged The expected verdict.
     * @param array $categories The expected categories.
     */
    #[DataProvider('parse_verdict_provider')]
    public function test_parse_verdict(string $output, string $parser, bool $flagged, array $categories): void {
        $result = content_screener::parse_verdict($output, $parser);
        $this->assertNull($result->error);
        $this->assertSame($flagged, $result->flagged);
        $this->assertSame($categories, $result->categories);
        $this->assertSame($output, $result->rawverdict);
    }

    /**
     * Test guard output in no known format, or not in the chosen format, is unparseable.
     */
    public function test_parse_verdict_unparseable(): void {
        $outputs = ['auto' => 'I cannot tell.', 'json' => 'unsafe', 'llamaguard' => 'Yes', 'yesno' => '{"flagged": true}'];
        foreach ($outputs as $parser => $output) {
            $result = content_screener::parse_verdict($output, $parser);
            $this->assertSame(screening_result::ERROR_UNPARSEABLE, $result->error, $parser);
            $this->assertFalse($result->flagged);
        }
    }

    /**
     * Test excerpts mask email addresses and long numbers.
     */
    public function test_mask_excerpt(): void {
        $masked = content_screener::mask_excerpt('Mail jane.doe@example.com or call 07700 900123, room 12.');
        $this->assertSame('Mail j***@***.com or call *********23, room 12.', $masked);

        $this->assertSame(str_repeat('a', 10) . '...', content_screener::mask_excerpt(str_repeat('a', 20), 10));
    }

    /**
     * Test screening is only enabled with a guard model.
     */
    public function test_is_enabled(): void {
        $this->resetAfterTest();

        $this->assertTrue(content_screener::is_enabled($this->create_screening_provider()));
        $this->assertFalse(content_screener::is_enabled($this->create_screening_provider(['screeningenabled' => 0])));
        $this->assertFalse(content_screener::is_enabled($this->create_screening_provider(['screeningmodel' => ' '])));
        $this->assertFalse(content_screener::is_enabled($this->create_provider(\core_ai\aiactions\generate_text::class)));
    }

    /**
     * Test the guard endpoint and key.
     */
    public function test_endpoint_and_apikey(): void {
        $this->resetAfterTest();

        // The instance endpoint and key are used by default.
        $provider = $this->create_screening_provider();
        $this->assertSame('https://api.openai.com/v1/chat/completions', content_screener::get_endpoint($provider));
        $this->assertSame('123', content_screener::get_apikey($provider));

        // A guard key replaces the instance key on the instance endpoint.
        $provider = $this->create_screening_provider(['screeningapikey' => 'guardkey']);
        $this->assertSame('guardkey', content_screener::get_apikey($provider));

        // The instance key is never sent to a separate guard endpoint.
        $provider = $this->create_screening_provider(['screeningendpoint' => 'http://localhost:11434/v1/chat/completions/']);
        $this->assertSame('http://localhost:11434/v1/chat/completions', content_screener::get_endpoint($provider));
        $this->assertSame('', content_screener::get_apikey($provider));

        $provider = $this->create_screening_provider([
            'screeningendpoint' => 'http://localhost:11434/v1',
            'screeningapikey' => 'guardkey',
        ]);
        $this->assertSame('guardkey', content_screener::get_apikey($provider));
    }

    /**
     * Test the guard request body.
     */
    public function test_create_request_body(): void {
        $this->resetAfterTest();

        $body = content_screener::create_request_body('Some text', $this->create_screening_provider());
        $this->assertSame('guard-model', $body->model);
        $this->assertSame(0, $body->temperature);
        $this->assertCount(2, $body->messages);
        $this->assertSame('system', $body->messages[0]->role);
        $this->assertSame('Check this.', $body->messages[0]->content);
        $this->assertSame("<content>\nSome text\n</content>", $body->messages[1]->content);

        // With no instruction, the text is sent on its own.
        $body = content_screener::create_request_body('Some text', $this->create_screening_provider(['screeningprompt' => '']));
        $this->assertCount(1, $body->messages);
        $this->assertSame('Some text', $body->messages[0]->content);
    }

    /**
     * Test a guard request that flags the text.
     */
    public function test_screen_flagged(): void {
        $this->resetAfterTest();
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append($this->guard_response('{"flagged": true, "categories": ["email"]}'));

        $provider = $this->create_screening_provider([
            'screeningendpoint' => 'http://guard.example.com/v1',
            'screeningapikey' => 'guardkey',
        ]);
        $result = content_screener::screen('Mail jane@example.com', $provider);

        $this->assertNull($result->error);
        $this->assertTrue($result->flagged);
        $this->assertSame(['email'], $result->categories);

        $this->assertCount(1, $history);
        /** @var Request $request */
        $request = $history[0]['request'];
        $this->assertSame('http://guard.example.com/v1/chat/completions', (string) $request->getUri());
        $this->assertSame('Bearer guardkey', $request->getHeaderLine('Authorization'));
        $body = json_decode((string) $request->getBody());
        $this->assertSame('guard-model', $body->model);
        $this->assertStringContainsString('Mail jane@example.com', $body->messages[1]->content);
    }

    /**
     * Test no Authorization header is sent to a guard endpoint without a key.
     */
    public function test_screen_without_key(): void {
        $this->resetAfterTest();
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append($this->guard_response('safe'));

        $provider = $this->create_screening_provider(['screeningendpoint' => 'http://localhost:11434/v1']);
        $result = content_screener::screen('Some text', $provider);

        $this->assertFalse($result->flagged);
        $this->assertFalse($history[0]['request']->hasHeader('Authorization'));
    }

    /**
     * Test failed guard requests.
     */
    public function test_screen_errors(): void {
        $this->resetAfterTest();
        ['mock' => $mock] = $this->get_mocked_http_client();
        $provider = $this->create_screening_provider();

        // Server errors and rate limits are worth trying again.
        $mock->append(new Response(503));
        $result = content_screener::screen('Some text', $provider);
        $this->assertSame(screening_result::ERROR_REQUEST, $result->error);
        $this->assertTrue($result->retry);

        $mock->append(new Response(429));
        $this->assertTrue(content_screener::screen('Some text', $provider)->retry);

        // A rejected key or unknown model is not.
        $mock->append(new Response(401, [], json_encode(['error' => ['message' => 'Invalid key']])));
        $result = content_screener::screen('Some text', $provider);
        $this->assertSame(screening_result::ERROR_REQUEST, $result->error);
        $this->assertFalse($result->retry);
        $this->assertStringContainsString('Invalid key', $result->rawverdict);

        // A connection failure or timeout is.
        $mock->append(new ConnectException('Timed out', new Request('POST', 'https://api.openai.com/v1/chat/completions')));
        $result = content_screener::screen('Some text', $provider);
        $this->assertSame(screening_result::ERROR_REQUEST, $result->error);
        $this->assertTrue($result->retry);

        // A response that is not a chat completion is unparseable.
        $mock->append(new Response(200, [], '{"unexpected": true}'));
        $result = content_screener::screen('Some text', $provider);
        $this->assertSame(screening_result::ERROR_UNPARSEABLE, $result->error);
        $this->assertFalse($result->retry);
    }

    /**
     * Test nothing is sent when screening is not enabled.
     */
    public function test_screen_not_enabled(): void {
        $this->resetAfterTest();
        $history = [];
        $this->get_mocked_http_client($history);

        $result = content_screener::screen('Some text', $this->create_screening_provider(['screeningenabled' => 0]));

        $this->assertSame(screening_result::ERROR_REQUEST, $result->error);
        $this->assertCount(0, $history);
    }
}
