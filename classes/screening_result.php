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

/**
 * The verdict of a guard model on one AI response.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class screening_result {
    /** @var string Error code for a guard request that could not be sent or that failed. */
    public const ERROR_REQUEST = 'request';

    /** @var string Error code for guard output that matched no known verdict format. */
    public const ERROR_UNPARSEABLE = 'unparseable';

    /**
     * Constructor.
     *
     * @param bool $flagged Whether the guard flagged the content.
     * @param string[] $categories The categories the guard gave, if any.
     * @param string $rawverdict The guard output, as returned.
     * @param int $latencyms The time the guard request took, in milliseconds.
     * @param string|null $error An ERROR_ constant if no verdict was reached, or null.
     * @param bool $retry Whether a failed request is worth trying again, for example after a timeout.
     */
    public function __construct(
        /** @var bool Whether the guard flagged the content. */
        public readonly bool $flagged,
        /** @var string[] The categories the guard gave, if any. */
        public readonly array $categories = [],
        /** @var string The guard output, as returned. */
        public readonly string $rawverdict = '',
        /** @var int The time the guard request took, in milliseconds. */
        public readonly int $latencyms = 0,
        /** @var string|null An ERROR_ constant if no verdict was reached, or null. */
        public readonly ?string $error = null,
        /** @var bool Whether a failed request is worth trying again. */
        public readonly bool $retry = false,
    ) {
    }

    /**
     * Create a result for a guard request that did not give a verdict.
     *
     * @param string $error An ERROR_ constant.
     * @param string $rawverdict Any output or error detail.
     * @param int $latencyms The time the request took, in milliseconds.
     * @param bool $retry Whether the request is worth trying again.
     * @return self
     */
    public static function error(string $error, string $rawverdict = '', int $latencyms = 0, bool $retry = false): self {
        return new self(
            flagged: false,
            rawverdict: $rawverdict,
            latencyms: $latencyms,
            error: $error,
            retry: $retry,
        );
    }

    /**
     * Copy the result with the request latency set.
     *
     * @param int $latencyms The time the request took, in milliseconds.
     * @return self
     */
    public function with_latency(int $latencyms): self {
        return new self($this->flagged, $this->categories, $this->rawverdict, $latencyms, $this->error, $this->retry);
    }
}
