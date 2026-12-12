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

namespace aiprovider_genericopenai\reportbuilder\local\entities;

use aiprovider_genericopenai\provider;
use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\filters\text;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use lang_string;

/**
 * Content screening log entity.
 *
 * The guard output and excerpts are model output, so every text column is escaped.
 *
 * @package    aiprovider_genericopenai
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class screening_log extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return [
            'aiprovider_genericopenai_screen',
            'ai_providers',
        ];
    }

    #[\Override]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('screeninglog', 'aiprovider_genericopenai');
    }

    /**
     * Get the join to the provider instance table.
     *
     * @return string
     */
    private function get_provider_join(): string {
        $mainalias = $this->get_table_alias('aiprovider_genericopenai_screen');
        $provideralias = $this->get_table_alias('ai_providers');
        return "LEFT JOIN {ai_providers} {$provideralias} ON {$provideralias}.id = {$mainalias}.providerid";
    }

    /**
     * Returns list of all available columns.
     *
     * @return column[]
     */
    protected function get_available_columns(): array {
        $mainalias = $this->get_table_alias('aiprovider_genericopenai_screen');
        $provideralias = $this->get_table_alias('ai_providers');
        $escape = static fn(?string $value): string => s($value ?? '');

        $columns[] = (new column(
            'timecreated',
            new lang_string('screeninglog:timecreated', 'aiprovider_genericopenai'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$mainalias}.timecreated")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate']);

        $columns[] = (new column(
            'timerequested',
            new lang_string('screeninglog:timerequested', 'aiprovider_genericopenai'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TIMESTAMP)
            ->add_field("{$mainalias}.timerequested")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'userdate']);

        $columns[] = (new column('provider', new lang_string('provider', 'core_ai'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->add_join($this->get_provider_join())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$provideralias}.name")
            ->set_is_sortable(true)
            ->add_callback(static fn(?string $name): string => $name === null ? '-' : format_string($name));

        $columns[] = (new column('actionname', new lang_string('action', 'core_ai'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_TEXT)
            ->add_field("{$mainalias}.actionname")
            ->set_is_sortable(true)
            ->add_callback(static fn(string $actionname): string => get_string("action_{$actionname}", 'core_ai'));

        foreach (['model', 'guardmodel', 'categories', 'verdict', 'excerpt'] as $field) {
            $columns[] = (new column(
                $field,
                new lang_string("screeninglog:{$field}", 'aiprovider_genericopenai'),
                $this->get_entity_name()
            ))
                ->add_joins($this->get_joins())
                ->set_type(column::TYPE_TEXT)
                ->add_field("{$mainalias}.{$field}")
                ->set_is_sortable(in_array($field, ['model', 'guardmodel', 'categories']))
                ->add_callback($escape);
        }

        $columns[] = (new column(
            'latencyms',
            new lang_string('screeninglog:latencyms', 'aiprovider_genericopenai'),
            $this->get_entity_name()
        ))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$mainalias}.latencyms")
            ->set_is_sortable(true);

        return $columns;
    }

    /**
     * Returns list of all available filters.
     *
     * @return filter[]
     */
    protected function get_available_filters(): array {
        $mainalias = $this->get_table_alias('aiprovider_genericopenai_screen');

        $filters[] = (new filter(
            date::class,
            'timecreated',
            new lang_string('screeninglog:timecreated', 'aiprovider_genericopenai'),
            $this->get_entity_name(),
            "{$mainalias}.timecreated"
        ))
            ->add_joins($this->get_joins());

        $filters[] = (new filter(
            select::class,
            'provider',
            new lang_string('provider', 'core_ai'),
            $this->get_entity_name(),
            "{$mainalias}.providerid"
        ))
            ->add_joins($this->get_joins())
            ->set_options_callback(static function (): array {
                $options = [];
                $manager = \core\di::get(\core_ai\manager::class);
                foreach ($manager->get_provider_instances(['provider' => provider::class]) as $instance) {
                    $options[$instance->id] = format_string($instance->name);
                }
                return $options;
            });

        $filters[] = (new filter(
            select::class,
            'actionname',
            new lang_string('action', 'core_ai'),
            $this->get_entity_name(),
            "{$mainalias}.actionname"
        ))
            ->add_joins($this->get_joins())
            ->set_options([
                'explain_text' => new lang_string('action_explain_text', 'core_ai'),
                'generate_text' => new lang_string('action_generate_text', 'core_ai'),
                'summarise_text' => new lang_string('action_summarise_text', 'core_ai'),
            ]);

        foreach (['categories', 'guardmodel'] as $field) {
            $filters[] = (new filter(
                text::class,
                $field,
                new lang_string("screeninglog:{$field}", 'aiprovider_genericopenai'),
                $this->get_entity_name(),
                "{$mainalias}.{$field}"
            ))
                ->add_joins($this->get_joins());
        }

        return $filters;
    }
}
