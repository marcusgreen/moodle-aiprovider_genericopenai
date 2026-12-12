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

use core_ai\hook\after_ai_action_settings_form_hook;
use core_ai\hook\after_ai_provider_form_hook;

/**
 * Hook listener for Generic OpenAI provider.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2024 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class hook_listener {
    /**
     * Hook listener for the Open AI instance setup form.
     *
     * @param after_ai_provider_form_hook $hook The hook to add to the AI instance setup.
     */
    public static function set_form_definition_for_aiprovider_genericopenai(after_ai_provider_form_hook $hook): void {
        if ($hook->plugin !== 'aiprovider_genericopenai') {
            return;
        }

        $mform = $hook->mform;

        // Required setting to store the base API endpoint.
        $mform->addElement(
            'text',
            'apiendpoint',
            get_string('apiendpoint', 'aiprovider_genericopenai'),
            ['size' => 75],
        );
        $mform->setType('apiendpoint', PARAM_URL);
        $mform->setDefault('apiendpoint', 'https://api.openai.com/v1');
        $mform->addHelpButton('apiendpoint', 'apiendpoint', 'aiprovider_genericopenai');
        $mform->addRule('apiendpoint', get_string('required'), 'required', null, 'client');

        // Required setting to store the API key.
        $mform->addElement(
            'passwordunmask',
            'apikey',
            get_string('apikey', 'aiprovider_genericopenai'),
            ['size' => 75],
        );
        $mform->addHelpButton('apikey', 'apikey', 'aiprovider_genericopenai');
        $mform->addRule('apikey', get_string('required'), 'required', null, 'client');

        // Setting to store the organization ID (sent as OpenAI-Organization header).
        $mform->addElement(
            'text',
            'orgid',
            get_string('orgid', 'aiprovider_genericopenai'),
            ['size' => 25],
        );
        $mform->setType('orgid', PARAM_TEXT);
        $mform->addHelpButton('orgid', 'orgid', 'aiprovider_genericopenai');

        // Setting to allow plugins to replace the action system instruction.
        $mform->addElement(
            'advcheckbox',
            'allowinstructionoverride',
            get_string('allowinstructionoverride', 'aiprovider_genericopenai'),
        );
        $mform->setDefault('allowinstructionoverride', 0);
        $mform->addHelpButton('allowinstructionoverride', 'allowinstructionoverride', 'aiprovider_genericopenai');

        // Setting to allow plugins to replace the action model.
        $mform->addElement(
            'advcheckbox',
            'allowmodeloverride',
            get_string('allowmodeloverride', 'aiprovider_genericopenai'),
        );
        $mform->setDefault('allowmodeloverride', 0);
        $mform->addHelpButton('allowmodeloverride', 'allowmodeloverride', 'aiprovider_genericopenai');

        // The hook does not pass the instance, so take the id from the request as /ai/configure.php does.
        $providerid = optional_param('id', 0, PARAM_INT);
        helper::add_connection_test($mform, $providerid);

        // Few instances need model descriptions, so the section starts collapsed unless the instance has some.
        $mform->addElement('header', 'modelsheader', get_string('modelsheader', 'aiprovider_genericopenai'));
        $saved = helper::get_provider($providerid)?->config[model_registry::CONFIG_KEY] ?? '';
        $submitted = optional_param(model_registry::CONFIG_KEY, '', PARAM_RAW);
        $mform->setExpanded('modelsheader', trim($saved) !== '' || trim($submitted) !== '');
        self::add_models_setting($mform);

        self::add_screening_settings($mform, $providerid);

        // Core adds the rate limit settings after this hook. Without a header of their own they would be in the
        // collapsed models section.
        $mform->addElement('header', 'ratelimitheader', get_string('ratelimitheader', 'aiprovider_genericopenai'));
        $mform->setExpanded('ratelimitheader');
    }

    /**
     * Add the content screening settings to the provider instance form.
     *
     * @param \MoodleQuickForm $mform The provider instance form.
     * @param int $providerid The provider instance id, or 0 for a new instance.
     */
    private static function add_screening_settings(\MoodleQuickForm $mform, int $providerid): void {
        $mform->addElement('header', 'screeningheader', get_string('screeningheader', 'aiprovider_genericopenai'));
        $saved = !empty(helper::get_provider($providerid)?->config['screeningenabled']);
        $mform->setExpanded('screeningheader', $saved || optional_param('screeningenabled', 0, PARAM_BOOL));

        $mform->addElement('static', 'screening_desc', '', get_string('screening_desc', 'aiprovider_genericopenai'));

        $mform->addElement('advcheckbox', 'screeningenabled', get_string('screeningenabled', 'aiprovider_genericopenai'));
        $mform->setDefault('screeningenabled', 0);
        $mform->addHelpButton('screeningenabled', 'screeningenabled', 'aiprovider_genericopenai');

        $mform->addElement(
            'text',
            'screeningendpoint',
            get_string('screeningendpoint', 'aiprovider_genericopenai'),
            ['size' => 75]
        );
        $mform->setType('screeningendpoint', PARAM_URL);
        $mform->addHelpButton('screeningendpoint', 'screeningendpoint', 'aiprovider_genericopenai');

        $mform->addElement(
            'passwordunmask',
            'screeningapikey',
            get_string('screeningapikey', 'aiprovider_genericopenai'),
            ['size' => 75]
        );
        $mform->addHelpButton('screeningapikey', 'screeningapikey', 'aiprovider_genericopenai');

        $mform->addElement('text', 'screeningmodel', get_string('screeningmodel', 'aiprovider_genericopenai'), ['size' => 40]);
        $mform->setType('screeningmodel', PARAM_TEXT);
        $mform->addHelpButton('screeningmodel', 'screeningmodel', 'aiprovider_genericopenai');

        $mform->addElement(
            'textarea',
            'screeningprompt',
            get_string('screeningprompt', 'aiprovider_genericopenai'),
            ['rows' => 8, 'cols' => 75]
        );
        $mform->setType('screeningprompt', PARAM_RAW);
        $mform->setDefault('screeningprompt', get_string('screeningprompt_default', 'aiprovider_genericopenai'));
        $mform->addHelpButton('screeningprompt', 'screeningprompt', 'aiprovider_genericopenai');

        $mform->addElement(
            'select',
            'screeningparser',
            get_string('screeningparser', 'aiprovider_genericopenai'),
            content_screener::get_parser_options()
        );
        $mform->setDefault('screeningparser', content_screener::PARSER_AUTO);
        $mform->addHelpButton('screeningparser', 'screeningparser', 'aiprovider_genericopenai');

        $mform->addElement('text', 'screeningtimeout', get_string('screeningtimeout', 'aiprovider_genericopenai'), ['size' => 5]);
        $mform->setType('screeningtimeout', PARAM_INT);
        $mform->setDefault('screeningtimeout', content_screener::DEFAULT_TIMEOUT);
        $mform->addHelpButton('screeningtimeout', 'screeningtimeout', 'aiprovider_genericopenai');

        $mform->addElement(
            'advcheckbox',
            'screeningstoreexcerpt',
            get_string('screeningstoreexcerpt', 'aiprovider_genericopenai')
        );
        $mform->setDefault('screeningstoreexcerpt', 0);
        $mform->addHelpButton('screeningstoreexcerpt', 'screeningstoreexcerpt', 'aiprovider_genericopenai');

        $mform->addElement(
            'text',
            'screeningretention',
            get_string('screeningretention', 'aiprovider_genericopenai'),
            ['size' => 5]
        );
        $mform->setType('screeningretention', PARAM_INT);
        $mform->setDefault('screeningretention', content_screener::DEFAULT_RETENTION);
        $mform->addHelpButton('screeningretention', 'screeningretention', 'aiprovider_genericopenai');

        foreach (
            ['screeningendpoint', 'screeningapikey', 'screeningmodel', 'screeningprompt', 'screeningparser',
                'screeningtimeout', 'screeningstoreexcerpt', 'screeningretention'] as $element
        ) {
            $mform->hideIf($element, 'screeningenabled', 'notchecked');
        }

        if ($providerid > 0) {
            $url = new \moodle_url('/ai/provider/genericopenai/screeninglog.php', ['providerid' => $providerid]);
            $mform->addElement(
                'static',
                'screeninglog',
                '',
                \html_writer::link($url, get_string('screeninglog:view', 'aiprovider_genericopenai'))
            );
        }
    }

    /**
     * Add the models setting, with a file picker that loads a JSON file into it, to the provider instance form.
     *
     * @param \MoodleQuickForm $mform The provider instance form.
     */
    private static function add_models_setting(\MoodleQuickForm $mform): void {
        global $PAGE;

        // Models are usually described in a file, so loading one comes first. The setting below shows what is saved.
        $PAGE->requires->js_call_amd('aiprovider_genericopenai/modelsfile', 'init');
        $mform->addElement(
            'static',
            'modelsfile',
            get_string('modelsfile', 'aiprovider_genericopenai'),
            // The file is read in the browser into the setting below, so the native input is hidden behind a button
            // worded like the Moodle file picker.
            \html_writer::div(
                \html_writer::empty_tag('input', [
                    'type' => 'file',
                    'accept' => '.json,application/json',
                    'class' => 'd-none',
                    'id' => 'id_modelsfile_input',
                    'data-action' => 'aiprovider_genericopenai-loadmodels',
                    'data-target' => 'id_' . model_registry::CONFIG_KEY,
                ]) .
                \html_writer::tag('button', get_string('openpicker', 'repository'), [
                    'type' => 'button',
                    'class' => 'btn btn-secondary',
                    'data-action' => 'aiprovider_genericopenai-choosemodelsfile',
                    'aria-controls' => 'id_modelsfile_input',
                ]) .
                \html_writer::span('', 'aiprovider_genericopenai-modelsfilename text-muted', [
                    'data-region' => 'aiprovider_genericopenai-modelsfilename',
                    'aria-live' => 'polite',
                ]),
                'd-flex align-items-center gap-2',
            ),
        );
        $mform->addHelpButton('modelsfile', 'modelsfile', 'aiprovider_genericopenai');

        $mform->addElement(
            'textarea',
            model_registry::CONFIG_KEY,
            get_string('models', 'aiprovider_genericopenai'),
            [
                'rows' => 4,
                'cols' => 60,
                'class' => 'text-monospace',
                'spellcheck' => 'false',
                'placeholder' => get_string('models_placeholder', 'aiprovider_genericopenai'),
            ],
        );
        $mform->setType(model_registry::CONFIG_KEY, PARAM_RAW);
        $mform->addHelpButton(model_registry::CONFIG_KEY, 'models', 'aiprovider_genericopenai');
        $PAGE->requires->js_call_amd(
            'aiprovider_genericopenai/jsonfield',
            'init',
            ['id_' . model_registry::CONFIG_KEY, 'models.json'],
        );

        // A rule message is fixed when the rule is added, so the errors are worked out from the submitted value here.
        $submitted = optional_param(model_registry::CONFIG_KEY, null, PARAM_RAW);
        $errors = $submitted === null ? [] : model_registry::validate_json($submitted);
        $mform->addRule(
            model_registry::CONFIG_KEY,
            implode('<br>', array_map('s', $errors)),
            'callback',
            [model_registry::class, 'is_valid_json'],
            'server',
        );
    }

    /**
     * Hook listener for the Open AI action settings form.
     *
     * @param after_ai_action_settings_form_hook $hook The hook to add to config action settings.
     */
    public static function set_model_form_definition_for_aiprovider_genericopenai(after_ai_action_settings_form_hook $hook): void {
        global $PAGE;

        if ($hook->plugin !== 'aiprovider_genericopenai') {
            return;
        }

        $mform = $hook->mform;
        if (isset($mform->_elementIndex['modeltemplate'])) {
            $model = $mform->getElementValue('modeltemplate');
            if (is_array($model)) {
                $model = $model[0];
            }

            $mform->addElement('header', 'modelsettingsheader', get_string('settings', 'aiprovider_genericopenai'));
            $settingshelp = \html_writer::tag('p', get_string('settings_help', 'aiprovider_genericopenai'));
            $mform->addElement('html', $settingshelp);

            // A model described in the models setting can have its own settings fields.
            if ($model != 'custom') {
                // The action form adds the provider id as a hidden field before the hook runs.
                $providerid = isset($mform->_elementIndex['providerid']) ? (int) $mform->getElementValue('providerid') : 0;
                $targetmodel = helper::get_model_class($model, helper::get_provider($providerid));
                if ($targetmodel && $targetmodel->has_model_settings()) {
                    $targetmodel->add_model_settings($mform);
                }
            }

            // Most models come from the server list and have no settings fields, so any model can have extra parameters.
            $mform->addElement(
                'textarea',
                'modelextraparams',
                get_string('extraparams', 'aiprovider_genericopenai'),
                [
                    'rows' => 5,
                    'cols' => 20,
                    'placeholder' => get_string('extraparams_placeholder', 'aiprovider_genericopenai'),
                ],
            );
            $mform->setType('modelextraparams', PARAM_TEXT);
            $PAGE->requires->js_call_amd('aiprovider_genericopenai/jsonfield', 'init', ['id_modelextraparams']);
            $mform->addElement('static', 'modelextraparams_help', null, get_string('extraparams_help', 'aiprovider_genericopenai'));
        }
    }
}
