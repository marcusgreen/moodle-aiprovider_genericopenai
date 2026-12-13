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

/**
 * Generate image action provider settings form.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2024 Matt Porritt <matt.porritt@moodle.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class action_generate_image_form extends action_form {
    #[\Override]
    protected function definition(): void {
        parent::definition();
        $mform = $this->_form;

        $this->add_model_fields(openai_base::MODEL_TYPE_IMAGE);

        // API endpoint.
        $mform->addElement(
            'text',
            'endpoint',
            get_string("action:{$this->actionname}:endpoint", 'aiprovider_genericopenai'),
            'maxlength="255" size="30"',
        );
        $mform->setType('endpoint', PARAM_URL);
        $mform->setDefault('endpoint', $this->get_endpoint_default());
        $mform->addHelpButton('endpoint', "action:{$this->actionname}:endpoint", 'aiprovider_genericopenai');

        $this->add_image_test();

        if ($this->returnurl) {
            $mform->addElement('hidden', 'returnurl', $this->returnurl);
            $mform->setType('returnurl', PARAM_LOCALURL);
        }

        // Add the action class as a hidden field.
        $mform->addElement('hidden', 'action', $this->action);
        $mform->setType('action', PARAM_TEXT);

        // Add the provider class as a hidden field.
        $mform->addElement('hidden', 'provider', $this->providername);
        $mform->setType('provider', PARAM_TEXT);

        // Add the provider id as a hidden field.
        $mform->addElement('hidden', 'providerid', $this->providerid);
        $mform->setType('providerid', PARAM_INT);

        $this->set_data($this->actionconfig);
    }

    /**
     * Get the value shown in the endpoint field: the saved endpoint, or else the provider API endpoint.
     *
     * @return string
     */
    protected function get_endpoint_default(): string {
        $saved = trim($this->actionconfig['endpoint'] ?? '');
        return $saved !== '' ? $saved : ($this->get_provider()?->get_api_endpoint() ?? '');
    }

    #[\Override]
    public function set_data($data): void {
        // The saved settings have no endpoint when the provider API endpoint is used, so show that instead.
        $data['endpoint'] = $this->get_endpoint_default();
        parent::set_data($data);
    }

    #[\Override]
    public function get_data(): ?\stdClass {
        $data = parent::get_data();
        // The provider API endpoint is not saved, so the action follows it if it changes.
        $base = isset($data->endpoint) ? helper::get_base_endpoint($data->endpoint) : null;
        if ($base !== null && $base === $this->get_provider()?->get_api_endpoint()) {
            unset($data->endpoint);
        }
        return $data;
    }

    /**
     * Add the button that generates a test image with the saved settings.
     *
     * Nothing is added for an unsaved provider instance.
     */
    protected function add_image_test(): void {
        global $OUTPUT, $PAGE;

        if ($this->providerid <= 0) {
            return;
        }
        $PAGE->requires->js_call_amd('aiprovider_genericopenai/imagetest', 'init');
        $this->_form->addElement(
            'static',
            'imagetest',
            '',
            $OUTPUT->render_from_template('aiprovider_genericopenai/image_test', ['providerid' => $this->providerid]),
        );
    }
}
