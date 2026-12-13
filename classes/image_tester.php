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

use core\http_client;
use core_ai\aiactions\generate_image;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\RequestOptions;

/**
 * Test the generate image action settings of a saved provider instance by generating one image.
 *
 * The image is generated with the saved settings, at square size and standard quality, and returned as a data URL
 * for preview. It is not stored, and the request is not rate limited or recorded in the AI usage log.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class image_tester {
    /** @var int The largest image accepted, in bytes. */
    public const MAX_BYTES = 20 * 1024 * 1024;

    /** @var string[] The image types that can be previewed. SVG is not accepted, as it can contain script. */
    private const MIME_TYPES = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    /**
     * Constructor.
     *
     * @param provider $provider The provider instance to test.
     */
    public function __construct(
        /** @var provider The provider instance to test. */
        private readonly provider $provider,
    ) {
    }

    /**
     * Generate a test image.
     *
     * @param int $userid The user running the test.
     * @return array The result: success, message, imageurl (a data URL, or empty), revisedprompt, model and timems.
     */
    public function test(int $userid): array {
        $settings = $this->provider->actionconfig[generate_image::class]['settings'] ?? [];
        if (trim($settings['model'] ?? '') === '') {
            return $this->failure(get_string('imagetest:nomodel', 'aiprovider_genericopenai'));
        }

        $action = new generate_image(
            contextid: \context_system::instance()->id,
            userid: $userid,
            prompttext: get_string('imagetest:prompt', 'aiprovider_genericopenai'),
            quality: 'standard',
            aspectratio: 'square',
            numimages: 1,
            style: 'natural',
        );
        $processor = new process_generate_image($this->provider, $action);

        $start = microtime(true);
        $result = $processor->generate_test_image();
        if (empty($result['success'])) {
            // The test is for admins, so the server's own error is shown rather than core's general message.
            $error = $processor->get_last_error_detail() ?: trim(($result['errormessage'] ?? '') ?: ($result['error'] ?? ''));
            return $this->failure(get_string('imagetest:failed', 'aiprovider_genericopenai', $error));
        }

        try {
            $bytes = $this->get_image_bytes($result);
        } catch (GuzzleException $e) {
            // The exception message names the URL, so it is only shown to developers.
            debugging("aiprovider_genericopenai: {$e->getMessage()}", DEBUG_DEVELOPER);
            return $this->failure(get_string('error:imagedownload', 'aiprovider_genericopenai'));
        }
        if ($bytes === null) {
            return $this->failure(get_string('imagetest:notimage', 'aiprovider_genericopenai'));
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            return $this->failure(get_string('imagetest:toobig', 'aiprovider_genericopenai', display_size(self::MAX_BYTES)));
        }

        $mimetype = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!in_array($mimetype, self::MIME_TYPES, true)) {
            return $this->failure(get_string('imagetest:notimage', 'aiprovider_genericopenai'));
        }

        $timems = (int) round((microtime(true) - $start) * 1000);
        $model = $result['model'] ?? '';
        return [
            'success' => true,
            'message' => get_string('imagetest:success', 'aiprovider_genericopenai', (object) [
                'model' => $model,
                'seconds' => format_float($timems / 1000, 1),
            ]),
            'imageurl' => "data:{$mimetype};base64," . base64_encode($bytes),
            'revisedprompt' => $result['revisedprompt'] ?? '',
            'model' => $model,
            'timems' => $timems,
        ];
    }

    /**
     * Get the image from a successful result, decoding it or downloading it from the URL given.
     *
     * @param array $result The result of the request.
     * @return string|null The image, or null if the result has none.
     * @throws GuzzleException If the image could not be downloaded.
     */
    private function get_image_bytes(array $result): ?string {
        global $CFG;

        if (!empty($result['b64json'])) {
            $bytes = base64_decode($result['b64json'], true);
            return $bytes === false ? null : $bytes;
        }
        if (empty($result['sourceurl'])) {
            return null;
        }

        // The Moodle http client applies the curl security block list.
        $response = \core\di::get(http_client::class)->get($result['sourceurl'], [
            RequestOptions::TIMEOUT => $CFG->repositorygetfiletimeout,
        ]);
        return (string) $response->getBody();
    }

    /**
     * Create a failed result.
     *
     * @param string $message The message to show.
     * @return array
     */
    private function failure(string $message): array {
        return [
            'success' => false,
            'message' => $message,
            'imageurl' => '',
            'revisedprompt' => '',
            'model' => '',
            'timems' => 0,
        ];
    }
}
