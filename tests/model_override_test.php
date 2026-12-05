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
 * Tests for the per action model override.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \aiprovider_genericopenai\model_override
 * @covers     \aiprovider_genericopenai\abstract_processor
 */
#[CoversClass(\aiprovider_genericopenai\model_override::class)]
#[CoversClass(\aiprovider_genericopenai\abstract_processor::class)]
final class model_override_test extends \advanced_testcase {
    /**
     * Create a provider instance.
     *
     * @param bool $allowoverride Whether the instance allows the override.
     * @param string[] $servermodels The models the API server is taken to list.
     * @return \core_ai\provider
     */
    private function create_provider(
        bool $allowoverride,
        array $servermodels = ['llama3.1', 'granite3-guardian:2b', 'granite3-guardian:8b'],
    ): \core_ai\provider {
        $manager = \core\di::get(\core_ai\manager::class);
        $provider = $manager->create_provider_instance(
            classname: '\aiprovider_genericopenai\provider',
            name: 'dummy',
            config: [
                'apiendpoint' => 'http://localhost:11434/v1',
                'apikey' => '123',
                'allowmodeloverride' => $allowoverride ? 1 : 0,
            ],
            actionconfig: [
                \core_ai\aiactions\generate_text::class => [
                    'settings' => [
                        'model' => 'llama3.1',
                        'endpoint' => '',
                        'systeminstruction' => 'Admin instruction',
                    ],
                ],
            ],
        );
        // Remember the server models, so the override check does not ask the server.
        model_registry::set_server_models($provider, $servermodels);
        return $provider;
    }

    /**
     * Create a generate text action.
     *
     * @return \core_ai\aiactions\generate_text
     */
    private function create_action(): \core_ai\aiactions\generate_text {
        return new \core_ai\aiactions\generate_text(
            contextid: 1,
            userid: 1,
            prompttext: 'This is a test prompt',
        );
    }

    /**
     * Get the model the processor would send.
     *
     * @param \core_ai\provider $provider The provider.
     * @param \core_ai\aiactions\generate_text $action The action.
     * @return string The model.
     */
    private function get_request_model(\core_ai\provider $provider, \core_ai\aiactions\generate_text $action): string {
        $processor = new process_generate_text($provider, $action);
        $method = new \ReflectionMethod($processor, 'create_request_object');
        $request = $method->invoke($processor, '1');
        return json_decode((string) $request->getBody())->model;
    }

    /**
     * Data provider for test_override.
     *
     * @return array
     */
    public static function override_provider(): array {
        return [
            'No override' => [true, null, 'llama3.1'],
            'Override allowed' => [true, 'granite3-guardian:2b', 'granite3-guardian:2b'],
            'Override not allowed' => [false, 'granite3-guardian:2b', 'llama3.1'],
            'Empty override is ignored' => [true, '  ', 'llama3.1'],
            'Override is trimmed' => [true, ' granite3-guardian:8b ', 'granite3-guardian:8b'],
        ];
    }

    /**
     * Test the model sent for each combination of setting and override.
     *
     * @dataProvider override_provider
     * @param bool $allowoverride Whether the provider instance allows the override.
     * @param string|null $override The override to set, or null for none.
     * @param string $expected The expected model.
     */
    #[DataProvider('override_provider')]
    public function test_override(bool $allowoverride, ?string $override, string $expected): void {
        $this->resetAfterTest();
        $provider = $this->create_provider($allowoverride);
        $action = $this->create_action();
        if ($override !== null) {
            model_override::set_for_action($action, $override);
        }

        $this->assertEquals($expected, $this->get_request_model($provider, $action));
    }

    /**
     * Test an empty override removes one set earlier.
     */
    public function test_empty_override_removes_override(): void {
        $this->resetAfterTest();
        $action = $this->create_action();
        model_override::set_for_action($action, 'granite3-guardian:2b');
        model_override::set_for_action($action, '');

        $this->assertNull(model_override::get_for_action($action));
        $this->assertEquals('llama3.1', $this->get_request_model($this->create_provider(true), $action));
    }

    /**
     * Test an override only applies to the action it was set on.
     */
    public function test_override_is_per_action(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(true);
        $action = $this->create_action();
        model_override::set_for_action($action, 'granite3-guardian:2b');

        $other = $this->create_action();
        $this->assertNull(model_override::get_for_action($other));
        $this->assertEquals('llama3.1', $this->get_request_model($provider, $other));
    }

    /**
     * Test the model and system instruction overrides work together, as a classifier check needs both.
     */
    public function test_with_system_instruction_override(): void {
        $this->resetAfterTest();
        $manager = \core\di::get(\core_ai\manager::class);
        $provider = $manager->update_provider_instance(
            $this->create_provider(true),
            config: [
                'apiendpoint' => 'http://localhost:11434/v1',
                'apikey' => '123',
                'allowmodeloverride' => 1,
                'allowinstructionoverride' => 1,
            ],
        );
        $action = $this->create_action();
        model_override::set_for_action($action, 'granite3-guardian:2b');
        system_instruction::set_for_action($action, 'jailbreak');

        $processor = new process_generate_text($provider, $action);
        $method = new \ReflectionMethod($processor, 'create_request_object');
        $body = json_decode((string) $method->invoke($processor, '1')->getBody());

        $this->assertEquals('granite3-guardian:2b', $body->model);
        $this->assertEquals('jailbreak', $body->messages[0]->content);
    }

    /**
     * Test an override for a model the provider instance does not offer is ignored.
     */
    public function test_model_not_offered_is_ignored(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(true);
        $action = $this->create_action();
        model_override::set_for_action($action, 'no-such-model');

        $this->assertEquals('llama3.1', $this->get_request_model($provider, $action));
        $this->assertDebuggingCalled(
            'aiprovider_genericopenai: the model override no-such-model is not offered by this provider instance, '
                . 'so llama3.1 has been used.'
        );
    }

    /**
     * Test a model in the models setting can be used, even if the server does not list it.
     */
    public function test_configured_model_is_offered(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(true);
        $provider = \core\di::get(\core_ai\manager::class)->update_provider_instance(
            $provider,
            config: $provider->config + ['models' => json_encode([['name' => 'my-fine-tune', 'type' => 'text']])],
        );
        $action = $this->create_action();
        model_override::set_for_action($action, 'my-fine-tune');

        $this->assertEquals('my-fine-tune', $this->get_request_model($provider, $action));
    }

    /**
     * Test any override is used when the provider instance offers no models to check it against.
     */
    public function test_override_used_when_no_models_known(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(true, []);
        $action = $this->create_action();
        model_override::set_for_action($action, 'granite3-guardian:2b');

        $this->assertEquals('granite3-guardian:2b', $this->get_request_model($provider, $action));
    }

    /**
     * Test the models offered are checked by type, so an image model cannot be used for text.
     */
    public function test_is_model_offered_checks_type(): void {
        $this->resetAfterTest();
        $provider = $this->create_provider(true);
        $provider = \core\di::get(\core_ai\manager::class)->update_provider_instance(
            $provider,
            config: $provider->config + ['models' => json_encode([[
                'name' => 'flux',
                'type' => 'image',
                'sizes' => ['square' => '1024x1024', 'landscape' => '1792x1024', 'portrait' => '1024x1792'],
                'quality' => ['standard' => 'standard', 'hd' => 'hd'],
            ]])],
        );

        $this->assertTrue(model_override::is_model_offered($provider, 'flux', aimodel\openai_base::MODEL_TYPE_IMAGE));
        $this->assertFalse(model_override::is_model_offered($provider, 'flux', aimodel\openai_base::MODEL_TYPE_TEXT));
        $this->assertTrue(model_override::is_model_offered($provider, 'llama3.1', aimodel\openai_base::MODEL_TYPE_TEXT));
    }
}
