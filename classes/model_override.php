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

use core_ai\aiactions\base;

/**
 * Per action override of the model set in the provider action settings.
 *
 * A plugin sets an override on an action object before passing it to \core_ai\manager::process_action().
 * The override is only used if the provider instance allows it (the allowmodeloverride setting).
 * Overrides are held against the action object, so they end when the action object is destroyed and
 * cannot affect any other request.
 *
 * This lets one provider instance serve more than one model, for example a grading model and a
 * classifier such as granite3-guardian on the same Ollama server.
 *
 * Usage:
 *     $action = new \core_ai\aiactions\generate_text(...);
 *     if (class_exists(\aiprovider_genericopenai\model_override::class)) {
 *         \aiprovider_genericopenai\model_override::set_for_action($action, 'granite3-guardian:2b');
 *     }
 *     $response = \core\di::get(\core_ai\manager::class)->process_action($action);
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class model_override {
    /** @var \WeakMap|null Model overrides keyed by action object. */
    private static ?\WeakMap $overrides = null;

    /**
     * Set the model to use for an action instead of the one in the provider action settings.
     *
     * @param base $action The action that will be processed.
     * @param string $model The model name, as the API server knows it. An empty string removes the override.
     */
    public static function set_for_action(base $action, string $model): void {
        self::$overrides ??= new \WeakMap();
        $model = trim($model);
        if ($model === '') {
            unset(self::$overrides[$action]);
            return;
        }
        self::$overrides[$action] = $model;
    }

    /**
     * Get the model override for an action.
     *
     * @param base $action The action being processed.
     * @return string|null The override, or null if none was set.
     */
    public static function get_for_action(base $action): ?string {
        return self::$overrides[$action] ?? null;
    }

    /**
     * Check whether a provider instance allows plugins to override the model.
     *
     * @param \core_ai\provider $provider The provider instance.
     * @return bool
     */
    public static function is_override_allowed(\core_ai\provider $provider): bool {
        return !empty($provider->config['allowmodeloverride']);
    }

    /**
     * Check whether a provider instance offers a model, so it can be used as an override.
     *
     * The models offered are those in the models setting of the instance and those listed by its API server. The server is
     * asked for its models if they are not known. If the instance offers no models of the type at all, for example because
     * the server cannot list them, any model is taken as offered, as there is nothing to check it against.
     *
     * @param \core_ai\provider $provider The provider instance.
     * @param string $model The model name.
     * @param int $type openai_base::MODEL_TYPE_TEXT or openai_base::MODEL_TYPE_IMAGE.
     * @return bool
     */
    public static function is_model_offered(\core_ai\provider $provider, string $model, int $type): bool {
        if ($provider instanceof provider) {
            model_registry::fetch_server_models($provider);
        }
        $options = model_registry::get_model_options($type, $provider);
        return $options === [] || array_key_exists($model, $options);
    }
}
