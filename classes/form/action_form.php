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

namespace aiprovider_genericopenai\form;

use aiprovider_genericopenai\aimodel\openai_base;
use aiprovider_genericopenai\helper;
use aiprovider_genericopenai\model_registry;
use aiprovider_genericopenai\provider;
use core_ai\form\action_settings_form;

/**
 * Base action settings form for Generic OpenAI provider.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2025 Huong Nguyen <huongnv13@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class action_form extends action_settings_form {
    /** @var int The AI model list is searchable when it has more options than this. */
    public const AUTOCOMPLETE_MIN_MODELS = 10;

    /**
     * @var array Action configuration.
     */
    protected array $actionconfig;
    /**
     * @var string|null Return URL.
     */
    protected ?string $returnurl;
    /**
     * @var string Action name.
     */
    protected string $actionname;
    /**
     * @var string Action class.
     */
    protected string $action;
    /**
     * @var int Provider ID.
     */
    protected int $providerid;
    /**
     * @var string Provider name.
     */
    protected string $providername;
    /**
     * @var array Stored model settings.
     */
    protected array $storedmodelsettings;
    /**
     * @var provider|false The provider instance, false if the form is not for a saved instance. Set on first use.
     */
    protected provider|false $provider;

    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;
        $this->actionconfig = $this->_customdata['actionconfig']['settings'] ?? [];
        $this->returnurl = $this->_customdata['returnurl'] ?? null;
        $this->actionname = $this->_customdata['actionname'];
        $this->action = $this->_customdata['action'];
        $this->providerid = $this->_customdata['providerid'] ?? 0;
        $this->providername = $this->_customdata['providername'] ?? 'aiprovider_genericopenai';
        $this->storedmodelsettings = $this->_customdata['actionconfig']['modelsettings'] ?? [];

        $mform->addElement('header', 'generalsettingsheader', get_string('general', 'core'));
    }

    #[\Override]
    public function set_data($data): void {
        if (!empty($data['modelextraparams'])) {
            $data['modelextraparams'] = json_encode(json_decode($data['modelextraparams']), JSON_PRETTY_PRINT);
        }
        parent::set_data($data);
    }

    #[\Override]
    public function get_data(): ?\stdClass {
        $data = parent::get_data();

        if (isset($data->model)) {
            // Servers match model names exactly, so a pasted name must not keep stray spaces.
            $data->model = trim($data->model);
            if (($data->modeltemplate ?? '') === 'custom') {
                $data->modelsettings['custom']['modelextraparams'] = $data->modelextraparams ?? '';
            } else {
                $modeldata = [];
                $modelclass = helper::get_model_class($data->model, $this->get_provider());
                if ($modelclass && $modelclass->has_model_settings()) {
                    $modelsettings = $modelclass->get_model_settings();
                    $modelsettingskeys = array_keys($modelsettings);
                    // Process the model settings.
                    foreach ($data as $key => $value) {
                        if (in_array($key, $modelsettingskeys)) {
                            $type = $modelsettings[$key]['type'];
                            // Cast form values to their intended types.
                            $modeldata[$key] = $this->cast_value_to_type($value, $type);
                            $data->$key = $this->cast_value_to_type($value, $type);
                        }
                    }
                }
                // Remembered per model, so the field is filled in again when the model is chosen.
                if (!empty($data->modelextraparams)) {
                    $modeldata['modelextraparams'] = $data->modelextraparams;
                }
                if (!empty($modeldata)) {
                    $data->modelsettings[$data->model] = $modeldata;
                }
            }
        }

        if (!empty($data)) {
            unset($data->custommodel);
            unset($data->modeltemplate);
            // Unset any false-y values.
            $data = (object) array_filter((array) $data);
        }

        return $data;
    }

    #[\Override]
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);

        // Validate the extra parameters.
        if (!empty($data['modelextraparams'])) {
            json_decode($data['modelextraparams']);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors['modelextraparams'] = get_string('invalidjson', 'aiprovider_genericopenai');
            }
        }

        // Validate the model.
        if (($data['modeltemplate'] ?? '') === 'custom' && trim($data['custommodel'] ?? '') === '') {
            $errors['custommodel'] = get_string('required');
        }

        return $errors;
    }

    #[\Override]
    public function get_defaults(): array {
        $data = parent::get_defaults();

        unset(
            $data['modeltemplate'],
            $data['custommodel'],
            $data['modelextraparams'],
        );

        return $data;
    }

    /**
     * Add model fields to the form.
     *
     * @param int $modeltype Model type.
     */
    protected function add_model_fields(int $modeltype): void {
        global $PAGE;
        $PAGE->requires->js_call_amd('aiprovider_genericopenai/modelchooser', 'init');
        $mform = $this->_form;

        $savedmodel = $this->actionconfig['model'] ?? '';
        $modellist = $this->get_model_list($modeltype);

        // Determine which model to use as the default.
        if ($savedmodel !== '' && !array_key_exists($savedmodel, $modellist)) {
            $defaultmodel = 'custom';
        } else if ($savedmodel === '') {
            $defaultmodel = model_registry::get_default_model($modeltype, $this->get_provider()) ?? model_registry::CUSTOM_MODEL;
        } else {
            $defaultmodel = $savedmodel;
        }

        // Get this model's stored values to assist model switching and value population in JS.
        $modeltemplate = optional_param('modeltemplate', $defaultmodel, PARAM_TEXT);
        if (isset($this->storedmodelsettings[$modeltemplate])) {
            $this->storedmodelsettings = [$modeltemplate => $this->storedmodelsettings[$modeltemplate]];
        }

        // Model chooser. Servers such as Together AI and OpenRouter list hundreds of models, so a long list can be searched.
        $attributes = [
            'data-modelchooser-field' => 'selector',
            'data-storedmodelsettings' => json_encode($this->storedmodelsettings),
        ];
        if (count($modellist) > self::AUTOCOMPLETE_MIN_MODELS) {
            $mform->addElement(
                'autocomplete',
                'modeltemplate',
                get_string("action:{$this->actionname}:model", 'aiprovider_genericopenai'),
                $modellist,
                $attributes + [
                    'noselectionstring' => get_string('choosemodel', 'aiprovider_genericopenai'),
                    'placeholder' => get_string('searchmodels', 'aiprovider_genericopenai'),
                ],
            );
        } else {
            $mform->addElement(
                'select',
                'modeltemplate',
                get_string("action:{$this->actionname}:model", 'aiprovider_genericopenai'),
                $modellist,
                $attributes,
            );
        }
        $mform->setType('modeltemplate', PARAM_TEXT);
        $mform->addRule('modeltemplate', null, 'required', null, 'client');
        $mform->setDefault('modeltemplate', $defaultmodel);
        $mform->addHelpButton('modeltemplate', "action:{$this->actionname}:model", 'aiprovider_genericopenai');

        // With only Custom to choose, say why the list is empty.
        if (count($modellist) === 1) {
            $identifier = $modeltype === openai_base::MODEL_TYPE_IMAGE ? 'nomodels:image' : 'nomodels:text';
            $mform->addElement(
                'static',
                'nomodels',
                '',
                \html_writer::div(
                    get_string($identifier, 'aiprovider_genericopenai', (new \moodle_url('/ai/configure.php', [
                        'id' => $this->providerid,
                    ]))->out()),
                    'alert alert-info mb-0',
                ),
            );
        }

        $mform->addElement('hidden', 'model', $defaultmodel === model_registry::CUSTOM_MODEL ? $savedmodel : $defaultmodel);
        $mform->setType('model', PARAM_TEXT);

        $mform->addElement('text', 'custommodel', get_string('custom_model_name', 'aiprovider_genericopenai'));
        $mform->setType('custommodel', PARAM_TEXT);
        $mform->setDefault('custommodel', $defaultmodel === model_registry::CUSTOM_MODEL ? $savedmodel : '');
        $mform->addHelpButton('custommodel', 'custom_model_name', 'aiprovider_genericopenai');
        $mform->hideIf('custommodel', 'modeltemplate', 'neq', 'custom');

        $mform->registerNoSubmitButton('updateactionsettings');
        $mform->addElement(
            'submit',
            'updateactionsettings',
            'updateactionsettings',
            ['data-modelchooser-field' => 'updateButton', 'class' => 'd-none']
        );
    }

    /**
     * Get the list of models.
     *
     * @param int $modeltype Model type.
     * @return array List of models.
     */
    protected function get_model_list(int $modeltype): array {
        return [model_registry::CUSTOM_MODEL => get_string('custom', 'core_form')]
            + model_registry::get_model_options($modeltype, $this->get_provider());
    }

    /**
     * Get the provider instance the form is for.
     *
     * @return provider|null The instance, or null if the form is not for a saved instance.
     */
    protected function get_provider(): ?provider {
        if (!isset($this->provider)) {
            $this->provider = helper::get_provider($this->providerid) ?? false;
            if ($this->provider) {
                model_registry::fetch_server_models($this->provider);
            }
        }
        return $this->provider ?: null;
    }

    /**
     * Cast a value to its intended type.
     *
     * When form values are submitted they come through as strings.
     * We need to reassign the types for correct use with model requests.
     *
     * @param string $value Value to cast
     * @param string $type Intended type
     * @return mixed Cast value (string, int, float, null)
     */
    protected function cast_value_to_type(string $value, string $type): mixed {
        switch ($type) {
            case PARAM_INT:
                $castvalue = $value !== '' ? intval($value) : null;
                break;

            case PARAM_FLOAT:
            case PARAM_RAW:
                $castvalue = $value !== '' ? floatval($value) : null;
                break;

            default:
                $castvalue = $value;
                break;
        }

        return $castvalue;
    }
}
