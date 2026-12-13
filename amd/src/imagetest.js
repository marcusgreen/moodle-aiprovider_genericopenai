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

/**
 * Generate a test image with the saved generate image settings of a provider instance.
 *
 * @module     aiprovider_genericopenai/imagetest
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {exception as displayException, saveCancelPromise} from 'core/notification';
import {getString} from 'core/str';
import Pending from 'core/pending';
import Templates from 'core/templates';
import {addIconToContainer} from 'core/loadingicon';

const Selectors = {
    button: '[data-action="aiprovider_genericopenai-testimage"]',
    container: '[data-region="aiprovider_genericopenai-imagetest"]',
    result: '[data-region="aiprovider_genericopenai-imagetest-result"]',
};

/**
 * Call the test image web service.
 *
 * @param {Number} providerid The provider instance id.
 * @returns {Promise}
 */
const testImage = (providerid) => fetchMany([{
    methodname: 'aiprovider_genericopenai_test_image',
    args: {providerid},
}])[0];

/**
 * Ask for confirmation, as each test is a billed image generation.
 *
 * @returns {Promise<Boolean>} Whether to go ahead.
 */
const confirmTest = async() => {
    try {
        await saveCancelPromise(
            getString('imagetest', 'aiprovider_genericopenai'),
            getString('imagetest:confirm', 'aiprovider_genericopenai'),
            getString('imagetest:generate', 'aiprovider_genericopenai'),
        );
        return true;
    } catch {
        return false;
    }
};

/**
 * Run the test for a button and show the result.
 *
 * @param {HTMLButtonElement} button The test button.
 */
const runTest = async(button) => {
    if (!await confirmTest()) {
        return;
    }
    const result = button.closest(Selectors.container).querySelector(Selectors.result);
    const pending = new Pending('aiprovider_genericopenai/imagetest');
    button.disabled = true;
    result.innerHTML = '';
    addIconToContainer(result);
    try {
        const response = await testImage(parseInt(button.dataset.providerid, 10));
        const {html, js} = await Templates.renderForPromise('aiprovider_genericopenai/image_test_result', response);
        Templates.replaceNodeContents(result, html, js);
    } catch (error) {
        result.innerHTML = '';
        displayException(error);
    } finally {
        button.disabled = false;
        pending.resolve();
    }
};

/**
 * Initialise the test image buttons.
 */
export const init = () => {
    document.addEventListener('click', (e) => {
        const button = e.target.closest(Selectors.button);
        if (button) {
            e.preventDefault();
            runTest(button);
        }
    });
};
