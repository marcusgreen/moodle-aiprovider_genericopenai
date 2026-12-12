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

/**
 * Display the log of AI responses flagged by content screening.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use aiprovider_genericopenai\reportbuilder\local\systemreports\screening_log;
use core_reportbuilder\system_report_factory;

require(__DIR__ . '/../../../config.php');

$providerid = optional_param('providerid', 0, PARAM_INT);

require_login();
$systemcontext = context_system::instance();
require_capability('aiprovider/genericopenai:viewscreeninglog', $systemcontext);

$PAGE->set_url(new moodle_url('/ai/provider/genericopenai/screeninglog.php', ['providerid' => $providerid]));
$PAGE->set_context($systemcontext);
$PAGE->set_pagelayout('report');
$PAGE->set_title(get_string('screeninglog', 'aiprovider_genericopenai'));
$PAGE->set_heading(get_string('screeninglog', 'aiprovider_genericopenai'));
$PAGE->set_primary_active_tab('siteadminnode');

echo $OUTPUT->header();

$report = system_report_factory::create(screening_log::class, $systemcontext, '', '', 0, ['providerid' => $providerid]);
echo $OUTPUT->heading($report::get_name());
$provider = \aiprovider_genericopenai\helper::get_provider($providerid);
if ($provider !== null) {
    echo html_writer::tag('p', get_string('screeninglog:instance', 'aiprovider_genericopenai', format_string($provider->name)));
}
echo $report->output();
echo $OUTPUT->footer();
