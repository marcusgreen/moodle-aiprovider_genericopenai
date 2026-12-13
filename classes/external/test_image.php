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

use aiprovider_genericopenai\helper;
use aiprovider_genericopenai\image_tester;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Test the generate image action settings of a saved provider instance by generating one image.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class test_image extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'providerid' => new external_value(PARAM_INT, 'The provider instance id'),
        ]);
    }

    /**
     * Generate a test image with a provider instance.
     *
     * @param int $providerid The provider instance id.
     * @return array
     */
    public static function execute(int $providerid): array {
        global $USER;

        ['providerid' => $providerid] = self::validate_parameters(self::execute_parameters(), [
            'providerid' => $providerid,
        ]);

        $context = \context_system::instance();
        self::validate_context($context);
        require_capability('moodle/site:config', $context);

        $instance = helper::get_provider($providerid);
        if ($instance === null) {
            throw new \moodle_exception('connectiontest:invalidprovider', 'aiprovider_genericopenai');
        }

        // Image generation can take a minute or more.
        \core_php_time_limit::raise(300);

        return (new image_tester($instance))->test((int) $USER->id);
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Whether an image was generated'),
            'message' => new external_value(PARAM_TEXT, 'Result message'),
            'imageurl' => new external_value(PARAM_RAW, 'The image as a data URL, or empty'),
            'revisedprompt' => new external_value(PARAM_TEXT, 'The prompt as revised by the model, if any'),
            'model' => new external_value(PARAM_TEXT, 'The model used'),
            'timems' => new external_value(PARAM_INT, 'The time taken, in milliseconds'),
        ]);
    }
}
