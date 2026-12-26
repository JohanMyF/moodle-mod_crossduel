<?php
// This file is part of Moodle - https://moodle.org/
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
 * Serialise writes to unique records.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_crossduel\local;

/**
 * Serialise writes to unique records.
 *
 * @package    mod_crossduel
 * @copyright  2026 Johan Venter
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class record_lock {
    /**
     * Obtain a lock for one logical row. The caller releases it in finally.
     *
     * @param string $key Record type and index values.
     * @return \core\lock\lock
     */
    public static function acquire(string $key): \core\lock\lock {
        $factory = \core\lock\lock_config::get_lock_factory('mod_crossduel_records');
        $lock = $factory->get_lock($key, 5);
        if (!$lock) {
            throw new \moodle_exception('recordbusy', 'crossduel');
        }
        return $lock;
    }
}
