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

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for the helper.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\helper
 */
#[CoversClass(helper::class)]
final class helper_test extends \advanced_testcase {
    /**
     * Data provider for test_get_base_endpoint.
     *
     * @return array
     */
    public static function get_base_endpoint_provider(): array {
        return [
            'Version' => ['https://api.together.ai/v1', 'https://api.together.ai/v1'],
            'Trailing slash' => ['https://api.together.ai/v1/', 'https://api.together.ai/v1'],
            'Models list' => ['https://api.together.ai/v1/models', 'https://api.together.ai/v1'],
            'Path before version' => ['https://api.groq.com/openai/v1', 'https://api.groq.com/openai/v1'],
            'Beta version' => ['https://example.com/v1beta', 'https://example.com/v1beta'],
            'Full action URL' => ['https://api.together.ai/v1/images/generations', null],
            'Query' => ['https://example.com/v1?key=1', null],
            'No version' => ['http://localhost:8080', null],
            'Not a URL' => ['api.together.ai/v1', null],
        ];
    }

    /**
     * Test base URLs are recognised.
     *
     * @param string $url The URL.
     * @param string|null $expected The base, or null for a full action URL.
     */
    #[DataProvider('get_base_endpoint_provider')]
    public function test_get_base_endpoint(string $url, ?string $expected): void {
        $this->assertSame($expected, helper::get_base_endpoint($url));
    }
}
