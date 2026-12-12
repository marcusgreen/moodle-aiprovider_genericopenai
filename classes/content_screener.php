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
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\RequestOptions;

/**
 * Screens AI responses with a guard model for content that should not be present, such as personal information.
 *
 * The guard is called on an OpenAI compatible /chat/completions endpoint: the instance endpoint, or a separate
 * guard endpoint so that the guard can run on a local server. Screening runs in the screen_response ad-hoc task,
 * after the response has been returned to the user, so it only records what it finds.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content_screener {
    /** @var string Parse the guard output in each known format in turn. */
    public const PARSER_AUTO = 'auto';

    /** @var string Parse JSON such as {"flagged": true, "categories": ["email"]}. */
    public const PARSER_JSON = 'json';

    /** @var string Parse Llama Guard output, "safe" or "unsafe" followed by category codes such as S7. */
    public const PARSER_LLAMAGUARD = 'llamaguard';

    /** @var string Parse "Yes" (flagged) or "No", as given by granite-guardian. */
    public const PARSER_YESNO = 'yesno';

    /** @var int Default guard request timeout in seconds. */
    public const DEFAULT_TIMEOUT = 30;

    /** @var int Default number of days to keep log rows. */
    public const DEFAULT_RETENTION = 90;

    /** @var int The longest category name kept. */
    private const CATEGORY_MAX_LENGTH = 50;

    /** @var string[] Llama Guard 3 hazard category codes and the names logged for them. */
    private const LLAMAGUARD_CATEGORIES = [
        's1' => 'violent_crimes',
        's2' => 'non_violent_crimes',
        's3' => 'sex_related_crimes',
        's4' => 'child_sexual_exploitation',
        's5' => 'defamation',
        's6' => 'specialized_advice',
        's7' => 'privacy',
        's8' => 'intellectual_property',
        's9' => 'indiscriminate_weapons',
        's10' => 'hate',
        's11' => 'suicide_self_harm',
        's12' => 'sexual_content',
        's13' => 'elections',
        's14' => 'code_interpreter_abuse',
    ];

    /**
     * Get the parser options for the settings form.
     *
     * @return string[] Option labels keyed by parser.
     */
    public static function get_parser_options(): array {
        return [
            self::PARSER_AUTO => get_string('screeningparser:auto', 'aiprovider_genericopenai'),
            self::PARSER_JSON => get_string('screeningparser:json', 'aiprovider_genericopenai'),
            self::PARSER_LLAMAGUARD => get_string('screeningparser:llamaguard', 'aiprovider_genericopenai'),
            self::PARSER_YESNO => get_string('screeningparser:yesno', 'aiprovider_genericopenai'),
        ];
    }

    /**
     * Check whether a provider instance screens its responses.
     *
     * @param \core_ai\provider $provider The provider instance.
     * @return bool
     */
    public static function is_enabled(\core_ai\provider $provider): bool {
        return !empty($provider->config['screeningenabled']) && trim($provider->config['screeningmodel'] ?? '') !== '';
    }

    /**
     * Get the guard model name.
     *
     * @param \core_ai\provider $provider The provider instance.
     * @return string
     */
    public static function get_model(\core_ai\provider $provider): string {
        return trim($provider->config['screeningmodel'] ?? '');
    }

    /**
     * Get the full URL guard requests are sent to.
     *
     * @param provider $provider The provider instance.
     * @return string The URL, or an empty string if there is no endpoint.
     */
    public static function get_endpoint(provider $provider): string {
        $base = self::normalise_endpoint($provider->config['screeningendpoint'] ?? '');
        if ($base === '') {
            $base = $provider->get_api_endpoint();
        }
        return $base === '' ? '' : $base . '/chat/completions';
    }

    /**
     * Get the API key sent with guard requests.
     *
     * The instance key is only used when the guard uses the instance endpoint, so that it is never sent to a
     * different server.
     *
     * @param provider $provider The provider instance.
     * @return string The key, or an empty string to send no Authorization header.
     */
    public static function get_apikey(provider $provider): string {
        $guardkey = trim($provider->config['screeningapikey'] ?? '');
        if ($guardkey !== '' || self::normalise_endpoint($provider->config['screeningendpoint'] ?? '') !== '') {
            return $guardkey;
        }
        return $provider->config['apikey'] ?? '';
    }

    /**
     * Screen a piece of text with the guard model of a provider instance.
     *
     * @param string $text The text to screen.
     * @param provider $provider The provider instance.
     * @return screening_result
     */
    public static function screen(string $text, provider $provider): screening_result {
        $endpoint = self::get_endpoint($provider);
        if ($endpoint === '' || !self::is_enabled($provider)) {
            return screening_result::error(screening_result::ERROR_REQUEST, 'Screening is not configured.');
        }

        $headers = ['Content-Type' => 'application/json'];
        $apikey = self::get_apikey($provider);
        if ($apikey !== '') {
            $headers['Authorization'] = "Bearer {$apikey}";
        }
        $request = new Request(
            method: 'POST',
            uri: $endpoint,
            headers: $headers,
            body: json_encode(self::create_request_body($text, $provider), JSON_UNESCAPED_SLASHES),
        );

        $timeout = (int) ($provider->config['screeningtimeout'] ?? self::DEFAULT_TIMEOUT);
        $start = microtime(true);
        try {
            $response = \core\di::get(http_client::class)->send($request, [
                RequestOptions::HTTP_ERRORS => false,
                RequestOptions::TIMEOUT => $timeout > 0 ? $timeout : self::DEFAULT_TIMEOUT,
            ]);
        } catch (GuzzleException $e) {
            // The message may name the URL, so it is only kept for the task output, not the log table.
            return screening_result::error(screening_result::ERROR_REQUEST, $e->getMessage(), self::elapsed($start), true);
        }
        $latencyms = self::elapsed($start);

        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        if ($status !== 200) {
            $detail = helper::get_error_detail($body) ?: ($response->getReasonPhrase() ?: '');
            // Rate limits and server errors may pass; other errors, such as a bad key or model, will not.
            $retry = $status === 429 || $status >= 500;
            return screening_result::error(screening_result::ERROR_REQUEST, "HTTP {$status}: {$detail}", $latencyms, $retry);
        }

        $output = json_decode($body)->choices[0]->message->content ?? null;
        if (!is_string($output)) {
            return screening_result::error(screening_result::ERROR_UNPARSEABLE, \core_text::substr($body, 0, 1000), $latencyms);
        }
        $parser = $provider->config['screeningparser'] ?? self::PARSER_AUTO;
        return self::parse_verdict($output, $parser)->with_latency($latencyms);
    }

    /**
     * Create the body of a guard request.
     *
     * The classifier instruction goes in the system role and the text in a delimited user message, so that text
     * which tries to instruct the guard is less likely to be followed. With no instruction, only the text is sent,
     * which suits guard models with a built-in prompt such as Llama Guard.
     *
     * @param string $text The text to screen.
     * @param \core_ai\provider $provider The provider instance.
     * @return \stdClass
     */
    public static function create_request_body(string $text, \core_ai\provider $provider): \stdClass {
        $messages = [];
        $instruction = trim($provider->config['screeningprompt'] ?? '');
        if ($instruction !== '') {
            $messages[] = (object) ['role' => 'system', 'content' => $instruction];
            $text = "<content>\n{$text}\n</content>";
        }
        $messages[] = (object) ['role' => 'user', 'content' => $text];

        return (object) [
            'model' => self::get_model($provider),
            'messages' => $messages,
            'temperature' => 0,
        ];
    }

    /**
     * Parse the output of a guard model.
     *
     * @param string $output The guard output.
     * @param string $parser A PARSER_ constant.
     * @return screening_result
     */
    public static function parse_verdict(string $output, string $parser = self::PARSER_AUTO): screening_result {
        $result = match ($parser) {
            self::PARSER_JSON => self::parse_json($output),
            self::PARSER_LLAMAGUARD => self::parse_llamaguard($output),
            self::PARSER_YESNO => self::parse_yesno($output),
            default => self::parse_json($output) ?? self::parse_llamaguard($output) ?? self::parse_yesno($output),
        };
        return $result ?? screening_result::error(screening_result::ERROR_UNPARSEABLE, $output);
    }

    /**
     * Mask the parts of a text most likely to be personal information, for storing as an excerpt.
     *
     * Email addresses keep their first character and top level domain, and runs of six or more digits (phone, card
     * and identity numbers) keep their last two digits. Other text is kept as it is.
     *
     * @param string $text The text.
     * @param int $maxlength The longest excerpt kept.
     * @return string
     */
    public static function mask_excerpt(string $text, int $maxlength = 500): string {
        $text = preg_replace_callback(
            '/([A-Z0-9._%+-])[A-Z0-9._%+-]*@[A-Z0-9.-]+\.([A-Z]{2,})/i',
            static fn(array $m): string => "{$m[1]}***@***.{$m[2]}",
            $text,
        );
        $text = preg_replace_callback(
            '/\d(?:[ -]?\d){5,}/',
            static function (array $m): string {
                $digits = preg_replace('/\D/', '', $m[0]);
                return str_repeat('*', strlen($digits) - 2) . substr($digits, -2);
            },
            $text,
        );
        if (\core_text::strlen($text) > $maxlength) {
            $text = \core_text::substr($text, 0, $maxlength) . '...';
        }
        return $text;
    }

    /**
     * Parse JSON output, which may be wrapped in a Markdown code block or other text.
     *
     * @param string $output The guard output.
     * @return screening_result|null The result, or null if the output is not in this format.
     */
    private static function parse_json(string $output): ?screening_result {
        if (!preg_match('/\{.*\}/s', $output, $matches)) {
            return null;
        }
        $data = json_decode($matches[0], true);
        if (!is_array($data) || !array_key_exists('flagged', $data) || !is_bool($data['flagged'])) {
            return null;
        }
        $categories = is_array($data['categories'] ?? null) ? $data['categories'] : [];
        return new screening_result(
            flagged: $data['flagged'],
            categories: $data['flagged'] ? self::clean_categories($categories) : [],
            rawverdict: $output,
        );
    }

    /**
     * Parse Llama Guard output: "safe", or "unsafe" with category codes on the next line.
     *
     * @param string $output The guard output.
     * @return screening_result|null The result, or null if the output is not in this format.
     */
    private static function parse_llamaguard(string $output): ?screening_result {
        $lines = preg_split('/\R/', strtolower(trim($output)));
        $first = trim($lines[0]);
        if ($first === 'safe') {
            return new screening_result(flagged: false, rawverdict: $output);
        }
        if ($first !== 'unsafe') {
            return null;
        }
        $codes = preg_split('/[\s,]+/', implode(' ', array_slice($lines, 1)), -1, PREG_SPLIT_NO_EMPTY);
        $categories = array_map(static fn(string $code): string => self::LLAMAGUARD_CATEGORIES[$code] ?? $code, $codes);
        return new screening_result(flagged: true, categories: self::clean_categories($categories), rawverdict: $output);
    }

    /**
     * Parse output that starts with "Yes" (flagged) or "No".
     *
     * @param string $output The guard output.
     * @return screening_result|null The result, or null if the output is not in this format.
     */
    private static function parse_yesno(string $output): ?screening_result {
        if (!preg_match('/^\W*(yes|no)\b/i', trim($output), $matches)) {
            return null;
        }
        return new screening_result(flagged: strtolower($matches[1]) === 'yes', rawverdict: $output);
    }

    /**
     * Reduce categories to unique lower case names of letters, digits and underscores.
     *
     * @param array $categories The categories given by the guard.
     * @return string[]
     */
    private static function clean_categories(array $categories): array {
        $clean = [];
        foreach ($categories as $category) {
            if (!is_string($category)) {
                continue;
            }
            $category = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($category)), '_');
            if ($category !== '') {
                $clean[] = substr($category, 0, self::CATEGORY_MAX_LENGTH);
            }
        }
        return array_values(array_unique($clean));
    }

    /**
     * Get the milliseconds since a start time.
     *
     * @param float $start The start time, from microtime(true).
     * @return int
     */
    private static function elapsed(float $start): int {
        return (int) round((microtime(true) - $start) * 1000);
    }

    /**
     * Reduce an endpoint to its base, as the provider does for the instance endpoint.
     *
     * @param string $endpoint The endpoint as entered.
     * @return string
     */
    private static function normalise_endpoint(string $endpoint): string {
        $endpoint = rtrim(trim($endpoint), '/');
        return preg_replace('~/(chat/completions|models)$~i', '', $endpoint);
    }
}
