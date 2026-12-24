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

namespace local_dictionaries\local;

/**
 * A chunked import that failed after earlier chunks were committed.
 *
 * Carries the error code, the parameters and the message of the failure, so a caller that knows
 * nothing about this class handles it as that failure, and what stays saved.
 *
 * @package    local_dictionaries
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class partial_import_exception extends \moodle_exception {
    /** @var array Counts of the committed chunks: 'inserted', 'updated' and 'ignored'. */
    public array $totals;

    /**
     * Constructor.
     *
     * @param \moodle_exception $failure What stopped the import.
     * @param array $totals ['inserted' => int, 'updated' => int, 'ignored' => int]
     */
    public function __construct(\moodle_exception $failure, array $totals) {
        parent::__construct($failure->errorcode, $failure->module, $failure->link, $failure->a, $failure->debuginfo);
        $this->message = $failure->getMessage();
        $this->totals = $totals;
    }

    /**
     * The failure and, after it, what the import saved before it.
     *
     * @return string Plain text, not escaped.
     */
    public function message_with_totals(): string {
        return $this->getMessage() . ' ' . get_string('importpartial', 'local_dictionaries', (object)$this->totals);
    }
}
