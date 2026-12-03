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
 * Seeds the demo dictionaries that the CAMP listing screenshots show.
 *
 * Builds four reference domains through the plugin's own manager, the way its tests do: regions
 * and campuses (each campus has a region as its parent item), departments and job titles. Every
 * domain it makes has a shortname starting with "lddemo_", so a second run finds them and
 * creates nothing. Idempotent and additive: a domain that already exists is left as it is, and
 * no record outside that prefix is read for change or written.
 *
 * Usage, inside the stack's webserver container:
 *   docker exec -i -u www-data m503-webserver-1 php < docs/screenshots/tools/seed_camp_demo.php
 *
 * @package    local_dictionaries
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require('/var/www/html/config.php');
require_once($CFG->libdir . '/testing/generator/lib.php');

\core\session\manager::set_user(get_admin());

$manager = new \local_dictionaries\local\manager();

$domains = [
    [
        'shortname' => 'lddemo_regions',
        'name' => 'Regions',
        'description' => 'The four operating regions of the institution',
        'visibility' => \local_dictionaries\api::VISIBILITY_LOGGEDIN,
        'parentdomain' => null,
        'items' => [
            ['north', 'Northern region'],
            ['south', 'Southern region'],
            ['east', 'Eastern region'],
            ['west', 'Western region'],
        ],
    ],
    [
        'shortname' => 'lddemo_campuses',
        'name' => 'Campuses',
        'description' => 'Teaching sites, each placed in its region',
        'visibility' => \local_dictionaries\api::VISIBILITY_LOGGEDIN,
        'parentdomain' => 'lddemo_regions',
        'items' => [
            ['RIV', 'Riverside campus', 'north'],
            ['HIL', 'Hillcrest campus', 'north'],
            ['HAR', 'Harbour campus', 'south'],
            ['MEA', 'Meadow Park campus', 'south'],
            ['STA', 'Station Square campus', 'east'],
            ['OAK', 'Oakfield campus', 'east'],
            ['LAK', 'Lakeshore campus', 'west'],
            ['MIL', 'Millbrook campus', 'west'],
        ],
    ],
    [
        'shortname' => 'lddemo_departments',
        'name' => 'Departments',
        'description' => 'Academic and administrative departments',
        'visibility' => \local_dictionaries\api::VISIBILITY_LOGGEDIN,
        'parentdomain' => null,
        'items' => [
            ['BIO', 'Biological sciences'],
            ['CHEM', 'Chemistry'],
            ['CS', 'Computer science'],
            ['ECON', 'Economics'],
            ['EDU', 'Education'],
            ['ENG', 'English literature'],
            ['HIST', 'History'],
            ['MATH', 'Mathematics'],
            ['NURS', 'Nursing and midwifery'],
            ['PHYS', 'Physics'],
            ['HR', 'Human resources'],
            ['IT', 'Information technology services'],
        ],
    ],
    [
        'shortname' => 'lddemo_job_titles',
        'name' => 'Job titles',
        'description' => 'Staff roles, restricted to users who manage dictionaries',
        'visibility' => \local_dictionaries\api::VISIBILITY_RESTRICTED,
        'parentdomain' => null,
        'items' => [
            ['PROF', 'Professor'],
            ['ASSOC', 'Associate professor'],
            ['LECT', 'Lecturer'],
            ['TA', 'Teaching assistant'],
            ['RES', 'Research fellow'],
            ['TECH', 'Laboratory technician'],
            ['ADV', 'Student adviser'],
            ['LIB', 'Librarian'],
            ['ADMIN', 'Administrative officer'],
            ['HEAD', 'Head of department'],
        ],
    ],
];

foreach ($domains as $spec) {
    if ($manager->get_domain($spec['shortname'])) {
        echo "found   {$spec['shortname']}\n";
        continue;
    }
    $manager->upsert_domain($spec['shortname'], $spec['name'], $spec['description'], $spec['visibility']);
    $items = [];
    $order = 10;
    foreach ($spec['items'] as $row) {
        $item = ['code' => $row[0], 'label' => $row[1], 'sortorder' => $order];
        if (isset($row[2])) {
            $item['parentcode'] = $row[2];
        }
        $items[] = $item;
        $order += 10;
    }
    $counts = $manager->upsert_items($spec['shortname'], $items, $spec['parentdomain']);
    echo "created {$spec['shortname']} with " . count($items) . " items (" . json_encode($counts) . ")\n";
}
