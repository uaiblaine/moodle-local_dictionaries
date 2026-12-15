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

namespace local_dictionaries\output;

use local_dictionaries\local\domain_rows;
use local_dictionaries\local\manager;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * The sentences the management page builds from a value are printed escaped once.
 *
 * The page builds each sentence from the plain value (`get_string()` with the shortname or the count) and the
 * templates print it with a double stash; before, they handed the value to `{{#str}}`, which prints the lang
 * string unescaped ({@see string_helper_arguments_test}, fleet D200, defect shape K41).
 *
 * @package    local_dictionaries
 * @category   test
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(domain_rows::class)]
final class string_helper_sinks_test extends \advanced_testcase {
    /**
     * The "Edit" link of a domain row is the lang string built from the shortname, as the text of its link. A
     * shortname is `[a-z0-9_]` only, so the control is that the text is the sentence and the row carries it.
     *
     * @return void
     */
    public function test_the_edit_link_text_is_built_by_the_row(): void {
        global $OUTPUT;
        $this->resetAfterTest();
        $this->setAdminUser();
        (new manager())->upsert_domain('regional_boards', 'Regional boards', '');

        $rows = domain_rows::build(
            (new manager())->list_domains(),
            \context_system::instance(),
            new \moodle_url('/local/dictionaries/manage.php')
        );
        $this->assertSame(get_string('editdomain', 'local_dictionaries', 'regional_boards'), $rows[0]['editlabel']);

        $html = $OUTPUT->render_from_template('local_dictionaries/manage', ['hasdomains' => true, 'domains' => $rows]);
        $this->assertSame(1, preg_match('~<a href="[^"]*">([^<]*)</a>~', $html, $found), 'The row carries the link.');
        $this->assertSame(s($rows[0]['editlabel']), $found[1]);
    }

    /**
     * The "more rejected rows" line of the CSV import report is the lang string built from the count.
     *
     * manage.php builds the context of this template inline, with no builder class to call, so the test builds
     * it the way the script does: the label as `get_string()` makes it from the integer.
     *
     * @return void
     */
    public function test_the_hidden_rows_line_is_printed_escaped_once(): void {
        global $OUTPUT;
        $hidden = 4;
        $html = $OUTPUT->render_from_template('local_dictionaries/import_report', [
            'summary' => 'Import completed.',
            'rows' => [['text' => 'Line 3: fewer than two columns.']],
            'hashidden' => $hidden > 0,
            'hiddenlabel' => get_string('csvrejectedhidden', 'local_dictionaries', $hidden),
        ]);
        $this->assertSame(1, preg_match('~<p>([^<]*)</p>\s*</div>~', $html, $found), 'The report carries the line.');
        $this->assertSame(s(get_string('csvrejectedhidden', 'local_dictionaries', 4)), $found[1]);
    }
}
