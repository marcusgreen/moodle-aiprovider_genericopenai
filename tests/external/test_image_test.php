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

namespace aiprovider_genericopenai\external;

use aiprovider_genericopenai\test\testcase_helper_trait;
use core_external\external_api;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests for the test_image external function.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\external\test_image
 */
#[CoversClass(test_image::class)]
final class test_image_test extends \core_external\tests\externallib_testcase {
    use testcase_helper_trait;

    /**
     * Create a provider instance with an image model.
     *
     * @return \core_ai\provider
     */
    private function create_image_provider(): \core_ai\provider {
        return $this->create_provider(
            actionclass: \core_ai\aiactions\generate_image::class,
            actionconfig: ['model' => 'image-model', 'endpoint' => ''],
        );
    }

    /**
     * Test an admin can generate a test image.
     */
    public function test_execute(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        ['mock' => $mock] = $this->get_mocked_http_client();
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';
        $mock->append(new Response(200, [], json_encode(['data' => [['b64_json' => $png]]])));

        $result = test_image::execute($this->create_image_provider()->id);
        $result = external_api::clean_returnvalue(test_image::execute_returns(), $result);

        $this->assertTrue($result['success']);
        $this->assertSame('data:image/png;base64,' . $png, $result['imageurl']);
    }

    /**
     * Test a user without the capability cannot generate a test image.
     */
    public function test_execute_no_capability(): void {
        $this->resetAfterTest();
        $provider = $this->create_image_provider();
        $this->setUser($this->getDataGenerator()->create_user());

        $this->expectException(\required_capability_exception::class);
        test_image::execute($provider->id);
    }

    /**
     * Test an unknown provider instance.
     */
    public function test_execute_invalid_provider(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $this->expectException(\moodle_exception::class);
        test_image::execute(999999);
    }
}
