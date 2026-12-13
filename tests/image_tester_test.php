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
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the image tester.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\image_tester
 * @covers     \aiprovider_genericopenai\process_generate_image
 */
#[CoversClass(image_tester::class)]
#[CoversClass(process_generate_image::class)]
final class image_tester_test extends \advanced_testcase {
    use testcase_helper_trait;

    /** @var string A 1x1 PNG image, base64 encoded. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /**
     * Create a provider instance with an image model.
     *
     * @param string $model The image model.
     * @return provider
     */
    private function create_image_provider(string $model = 'image-model'): provider {
        return $this->create_provider(
            actionclass: \core_ai\aiactions\generate_image::class,
            actionconfig: ['model' => $model, 'endpoint' => ''],
        );
    }

    /**
     * Create an images API response.
     *
     * @param array $image The image data: b64_json or url.
     * @return Response
     */
    private function image_response(array $image): Response {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode(['data' => [$image]]));
    }

    /**
     * Test an image returned as base64 is shown, and nothing is stored or logged.
     */
    public function test_b64_image(): void {
        global $DB;
        $this->resetAfterTest();
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append($this->image_response(['b64_json' => self::PNG, 'revised_prompt' => 'A red circle']));
        $filecount = $DB->count_records('files');

        $result = (new image_tester($this->create_image_provider()))->test(2);

        $this->assertTrue($result['success']);
        $this->assertSame('data:image/png;base64,' . self::PNG, $result['imageurl']);
        $this->assertSame('A red circle', $result['revisedprompt']);
        $this->assertSame('image-model', $result['model']);
        $this->assertStringContainsString('image-model', $result['message']);

        $this->assertCount(1, $history);
        $request = $history[0]['request'];
        $this->assertSame('https://api.openai.com/v1/images/generations', (string) $request->getUri());
        $body = json_decode((string) $request->getBody());
        $this->assertSame('image-model', $body->model);
        $this->assertSame('1024x1024', $body->size);
        $this->assertSame(get_string('imagetest:prompt', 'aiprovider_genericopenai'), $body->prompt);

        $this->assertSame($filecount, $DB->count_records('files'));
        $this->assertSame(0, $DB->count_records('ai_action_register'));
    }

    /**
     * Test an action endpoint that is a base URL has the images path appended, and a full URL is used as it is.
     */
    public function test_action_endpoint(): void {
        $this->resetAfterTest();
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $endpoints = [
            'https://api.together.ai/v1/' => 'https://api.together.ai/v1/images/generations',
            'https://api.together.ai/v1/models' => 'https://api.together.ai/v1/images/generations',
            'https://example.com/custom/generate?key=1' => 'https://example.com/custom/generate?key=1',
        ];
        foreach ($endpoints as $endpoint => $expected) {
            $mock->append($this->image_response(['b64_json' => self::PNG]));
            $provider = $this->create_provider(
                actionclass: \core_ai\aiactions\generate_image::class,
                actionconfig: ['model' => 'image-model', 'endpoint' => $endpoint],
            );
            $this->assertTrue((new image_tester($provider))->test(2)['success']);
            $this->assertSame($expected, (string) end($history)['request']->getUri(), $endpoint);
        }
    }

    /**
     * Test an image returned as a URL is downloaded by the server.
     */
    public function test_url_image(): void {
        $this->resetAfterTest();
        $history = [];
        ['mock' => $mock] = $this->get_mocked_http_client($history);
        $mock->append($this->image_response(['url' => 'https://images.example.com/abc.jpg']));
        $mock->append(new Response(200, [], file_get_contents(self::get_fixture_path('aiprovider_genericopenai', 'test.jpg'))));

        $result = (new image_tester($this->create_image_provider()))->test(2);

        $this->assertTrue($result['success']);
        $this->assertStringStartsWith('data:image/jpeg;base64,', $result['imageurl']);
        $this->assertCount(2, $history);
        $this->assertSame('https://images.example.com/abc.jpg', (string) $history[1]['request']->getUri());
    }

    /**
     * Test a failed image download.
     */
    public function test_url_download_failed(): void {
        $this->resetAfterTest();
        ['mock' => $mock] = $this->get_mocked_http_client();
        $mock->append($this->image_response(['url' => 'https://images.example.com/abc.jpg']));
        $mock->append(new Response(404));

        $result = (new image_tester($this->create_image_provider()))->test(2);

        $this->assertDebuggingCalled();
        $this->assertFalse($result['success']);
        $this->assertSame(get_string('error:imagedownload', 'aiprovider_genericopenai'), $result['message']);
        $this->assertSame('', $result['imageurl']);
    }

    /**
     * Test content that is not an image that can be shown is rejected.
     */
    public function test_not_an_image(): void {
        $this->resetAfterTest();
        ['mock' => $mock] = $this->get_mocked_http_client();
        $svg = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';
        $mock->append($this->image_response(['b64_json' => base64_encode($svg)]));
        $mock->append($this->image_response(['b64_json' => base64_encode('Not an image')]));

        $tester = new image_tester($this->create_image_provider());
        foreach ([1, 2] as $attempt) {
            $result = $tester->test(2);
            $this->assertFalse($result['success'], "Attempt {$attempt}");
            $this->assertSame(get_string('imagetest:notimage', 'aiprovider_genericopenai'), $result['message']);
            $this->assertSame('', $result['imageurl']);
        }
    }

    /**
     * Test an API error is reported.
     */
    public function test_api_error(): void {
        $this->resetAfterTest();
        ['mock' => $mock] = $this->get_mocked_http_client();
        $mock->append(new Response(401, [], json_encode(['error' => ['message' => 'Invalid API key']])));
        $mock->append(new Response(403, [], json_encode(['error' => ['message' => 'Enable third-party data sharing']])));

        $result = (new image_tester($this->create_image_provider()))->test(2);

        $this->assertDebuggingCalled();
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('HTTP 401: Invalid API key', $result['message']);

        // Core hides the server error from placement users unless debugging is on, but the test shows it to the admin.
        set_debugging(DEBUG_NONE);
        $result = (new image_tester($this->create_image_provider()))->test(2);
        $this->assertFalse($result['success']);
        $this->assertStringContainsString('HTTP 403: Enable third-party data sharing', $result['message']);
    }

    /**
     * Test no request is made without a model.
     */
    public function test_no_model(): void {
        $this->resetAfterTest();
        $history = [];
        $this->get_mocked_http_client($history);

        $result = (new image_tester($this->create_image_provider(' ')))->test(2);

        $this->assertFalse($result['success']);
        $this->assertSame(get_string('imagetest:nomodel', 'aiprovider_genericopenai'), $result['message']);
        $this->assertCount(0, $history);
    }
}
