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

namespace aiprovider_genericopenai\reportbuilder\local\systemreports;

use aiprovider_genericopenai\reportbuilder\local\entities\screening_log as screening_log_entity;
use core\reportbuilder\local\entities\context;
use core_reportbuilder\local\entities\user;
use core_reportbuilder\system_report;

/**
 * Content screening log system report.
 *
 * Takes an optional providerid parameter to show the rows of one provider instance.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class screening_log extends system_report {
    #[\Override]
    protected function initialise(): void {
        $entitymain = new screening_log_entity();
        $entitymainalias = $entitymain->get_table_alias('aiprovider_genericopenai_screen');

        $this->set_main_table('aiprovider_genericopenai_screen', $entitymainalias);
        $this->add_entity($entitymain);

        $providerid = $this->get_parameter('providerid', 0, PARAM_INT);
        if ($providerid > 0) {
            $this->add_base_condition_simple("{$entitymainalias}.providerid", $providerid);
        }

        $entityuser = new user();
        $entityuseralias = $entityuser->get_table_alias('user');
        $this->add_entity($entityuser->add_join(
            "LEFT JOIN {user} {$entityuseralias} ON {$entityuseralias}.id = {$entitymainalias}.userid"
        ));

        $entitycontext = new context();
        $entitycontextalias = $entitycontext->get_table_alias('context');
        $this->add_entity($entitycontext->add_join(
            "LEFT JOIN {context} {$entitycontextalias} ON {$entitycontextalias}.id = {$entitymainalias}.contextid"
        ));

        $this->add_columns_from_entities([
            'screening_log:timecreated',
            'screening_log:timerequested',
            'screening_log:provider',
            'screening_log:actionname',
            'user:fullnamewithlink',
            'context:name',
            'screening_log:model',
            'screening_log:guardmodel',
            'screening_log:categories',
            'screening_log:verdict',
            'screening_log:excerpt',
            'screening_log:latencyms',
        ]);
        $this->set_initial_sort_column('screening_log:timecreated', SORT_DESC);

        $this->add_filters_from_entities([
            'screening_log:timecreated',
            'screening_log:provider',
            'screening_log:actionname',
            'screening_log:categories',
            'screening_log:guardmodel',
            'user:fullname',
        ]);

        $this->set_downloadable(true, get_string('screeninglog', 'aiprovider_genericopenai'));
    }

    #[\Override]
    protected function can_view(): bool {
        return has_capability('aiprovider/genericopenai:viewscreeninglog', $this->get_context());
    }

    #[\Override]
    public static function get_name(): string {
        return get_string('screeninglog', 'aiprovider_genericopenai');
    }
}
