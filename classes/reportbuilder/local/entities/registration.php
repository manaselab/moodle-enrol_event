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

declare(strict_types=1);

namespace enrol_event\reportbuilder\local\entities;

use core_reportbuilder\local\entities\base;
use core_reportbuilder\local\filters\boolean_select;
use core_reportbuilder\local\filters\date;
use core_reportbuilder\local\filters\select;
use core_reportbuilder\local\helpers\format;
use core_reportbuilder\local\report\column;
use core_reportbuilder\local\report\filter;
use enrol_event\local\event_status;
use enrol_event\local\registration_manager;
use lang_string;

/**
 * Registration entity: the columns and filters of the registration row.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class registration extends base {
    #[\Override]
    protected function get_default_tables(): array {
        return ['enrol_event_reg'];
    }

    #[\Override]
    protected function get_default_entity_title(): lang_string {
        return new lang_string('entityregistration', 'enrol_event');
    }

    /**
     * Returns the status labels.
     *
     * @return string[] status value => label
     */
    public static function get_status_options(): array {
        return [
            event_status::REG_REGISTERED => get_string('statusregistered', 'enrol_event'),
            event_status::REG_WAITING => get_string('statuswaiting', 'enrol_event'),
            event_status::REG_CANCELLED => get_string('statuscancelled', 'enrol_event'),
        ];
    }

    /**
     * Returns the source labels.
     *
     * @return string[] source value => label
     */
    public static function get_source_options(): array {
        return [
            registration_manager::SOURCE_SELF => get_string('sourceself', 'enrol_event'),
            registration_manager::SOURCE_MANAGER => get_string('sourcemanager', 'enrol_event'),
        ];
    }

    #[\Override]
    protected function get_available_columns(): array {
        $alias = $this->get_table_alias('enrol_event_reg');
        $columns = [];

        $columns[] = (new column('status', new lang_string('status', 'enrol_event'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.status")
            ->set_is_sortable(true)
            ->add_callback(static fn(?int $value): string => self::get_status_options()[$value] ?? '');

        $columns[] = (new column('source', new lang_string('source', 'enrol_event'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_INTEGER)
            ->add_field("{$alias}.source")
            ->set_is_sortable(true)
            ->add_callback(static fn(?int $value): string => self::get_source_options()[$value] ?? '');

        $times = [
            'timeregistered' => 'timeregistered',
            'timeconsented' => 'timeconsented',
            'timecancelled' => 'timecancelled',
        ];
        foreach ($times as $name => $field) {
            $columns[] = (new column($name, new lang_string($name, 'enrol_event'), $this->get_entity_name()))
                ->add_joins($this->get_joins())
                ->set_type(column::TYPE_TIMESTAMP)
                ->add_field("{$alias}.{$field}")
                ->set_is_sortable(true)
                ->add_callback([format::class, 'userdate']);
        }

        $columns[] = (new column('attended', new lang_string('attended', 'enrol_event'), $this->get_entity_name()))
            ->add_joins($this->get_joins())
            ->set_type(column::TYPE_BOOLEAN)
            ->add_field("{$alias}.attended")
            ->set_is_sortable(true)
            ->add_callback([format::class, 'boolean_as_text']);

        return $columns;
    }

    #[\Override]
    protected function get_available_filters(): array {
        $alias = $this->get_table_alias('enrol_event_reg');
        $filters = [];

        $filters[] = (new filter(
            select::class,
            'status',
            new lang_string('status', 'enrol_event'),
            $this->get_entity_name(),
            "{$alias}.status"
        ))
            ->add_joins($this->get_joins())
            ->set_options(self::get_status_options());

        $filters[] = (new filter(
            select::class,
            'source',
            new lang_string('source', 'enrol_event'),
            $this->get_entity_name(),
            "{$alias}.source"
        ))
            ->add_joins($this->get_joins())
            ->set_options(self::get_source_options());

        $filters[] = (new filter(
            boolean_select::class,
            'attended',
            new lang_string('attended', 'enrol_event'),
            $this->get_entity_name(),
            "{$alias}.attended"
        ))
            ->add_joins($this->get_joins());

        $filters[] = (new filter(
            date::class,
            'timeregistered',
            new lang_string('timeregistered', 'enrol_event'),
            $this->get_entity_name(),
            "{$alias}.timeregistered"
        ))
            ->add_joins($this->get_joins());

        return $filters;
    }
}
