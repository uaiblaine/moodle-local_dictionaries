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

use local_dictionaries\api;
use local_dictionaries\resolver;

/**
 * Tests for what the read paths ask of the database and the cache, and how they degrade.
 *
 * Metadata stays in docblocks: the plugin supports Moodle 4.5, whose moodle-cs cannot read
 * PHPUnit attributes.
 *
 * @package    local_dictionaries
 * @category   test
 * @covers     \local_dictionaries\local\domains
 * @covers     \local_dictionaries\resolver
 * @covers     \local_dictionaries\api
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class read_paths_test extends \advanced_testcase {
    /**
     * Create an open domain with two items.
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $manager = new manager();
        $manager->upsert_domain('uf', 'States', null, api::VISIBILITY_LOGGEDIN);
        $manager->upsert_items('uf', [['code' => 'SP', 'label' => 'Sao Paulo'], ['code' => 'RJ', 'label' => 'Rio']]);
    }

    /**
     * Every public read path, each with its answer for the domain and without the tables.
     *
     * @return array Name => [callable, its answer when there is nothing to read].
     */
    private function reads(): array {
        return [
            'resolve_bulk' => [fn() => resolver::resolve_bulk('uf', ['SP', 'RJ']), []],
            'resolve' => [fn() => resolver::resolve('uf', 'SP'), null],
            'domain_exists' => [fn() => resolver::domain_exists('uf'), false],
            'lookup' => [fn() => api::lookup('uf', ['SP']), []],
            'search' => [fn() => api::search('uf', 'sao'), ['items' => [], 'hasmore' => false]],
            'list_domains' => [fn() => api::list_domains(), []],
            'can_read' => [fn() => api::can_read('uf'), false],
        ];
    }

    /**
     * Forget what this process knows about the tables and return the property that keeps it.
     *
     * @return \ReflectionProperty
     */
    private function forget_tables(): \ReflectionProperty {
        $property = new \ReflectionProperty(domains::class, 'tablesavailable');
        $property->setValue(null, null);
        return $property;
    }

    /**
     * No read path asks the database for the list of its tables; a write does.
     */
    public function test_read_paths_do_not_list_the_tables(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $known = $this->forget_tables();

        foreach ($this->reads() as $name => [$read, $empty]) {
            $this->assertNotEquals($empty, $read(), $name);
            $this->assertNull($known->getValue(), $name . ' listed the tables');
        }

        // Control: the write side still checks them, and the check is what the property records.
        (new manager())->list_domains();
        $this->assertTrue($known->getValue());
    }

    /**
     * Before the plugin is installed the read paths answer nothing.
     */
    public function test_read_paths_answer_nothing_before_the_install(): void {
        $this->setUser($this->getDataGenerator()->create_user());
        $version = get_config('local_dictionaries', 'version');
        unset_config('version', 'local_dictionaries');
        foreach ($this->reads() as $name => [$read, $empty]) {
            $this->assertSame($empty, $read(), $name);
        }
        set_config('version', $version, 'local_dictionaries');
        $this->assertTrue(resolver::domain_exists('uf'));
    }

    /**
     * Whether the domain row is still readable when the tables are missing.
     *
     * @return array
     */
    public static function missing_table_provider(): array {
        return ['both tables' => [false], 'the item table' => [true]];
    }

    /**
     * With a table missing and the version still recorded, the read paths answer nothing instead of failing.
     *
     * @dataProvider missing_table_provider
     * @param bool $domainknown
     */
    public function test_read_paths_degrade_when_a_table_is_missing(bool $domainknown): void {
        global $DB;
        $this->setUser($this->getDataGenerator()->create_user());
        // Warms what the paths read besides the plugin's tables.
        api::can_read('nowhere');
        $domaincache = \cache::make('local_dictionaries', 'domains');
        $domaincache->purge();
        \cache::make('local_dictionaries', 'labels')->purge();
        if ($domainknown) {
            $this->assertNotNull(domains::get('uf'));
        }

        $real = $DB;
        $reads = $this->reads();
        unset($reads['can_read']);
        if ($domainknown) {
            unset($reads['domain_exists']);
        }
        $answers = [];
        $DB = $this->broken_database($real, false);
        try {
            foreach ($reads as $name => [$read, $empty]) {
                $this->forget_tables();
                $answers[$name] = [$empty, $read()];
            }
        } finally {
            $DB = $real;
        }
        $this->forget_tables();
        $this->assertCount(count($reads), $answers);
        foreach ($answers as $name => [$empty, $answer]) {
            $this->assertSame($empty, $answer, $name);
        }
        $this->assertGreaterThanOrEqual(count($reads), count($this->getDebuggingMessages()));
        $this->resetDebugging();
    }

    /**
     * A database error with the tables in place is not hidden.
     */
    public function test_another_database_error_is_thrown(): void {
        global $DB;
        \cache::make('local_dictionaries', 'domains')->purge();
        get_config('local_dictionaries', 'version');
        $real = $DB;
        $DB = $this->broken_database($real, true);
        $this->forget_tables();
        $thrown = null;
        try {
            resolver::domain_exists('uf');
        } catch (\dml_exception $e) {
            $thrown = $e;
        } finally {
            $DB = $real;
        }
        $this->forget_tables();
        $this->assertInstanceOf(\dml_read_exception::class, $thrown);
    }

    /**
     * A database whose reads fail, with or without the plugin's tables in its catalogue.
     *
     * @param \moodle_database $real
     * @param bool $tablesexist
     * @return \moodle_database
     */
    private function broken_database(\moodle_database $real, bool $tablesexist): \moodle_database {
        $dbman = $this->createStub(\database_manager::class);
        $dbman->method('table_exists')->willReturn($tablesexist);
        $broken = $this->createStub(\moodle_database::class);
        $broken->method('get_manager')->willReturn($dbman);
        $broken->method('get_in_or_equal')->willReturnCallback(fn(...$args) => $real->get_in_or_equal(...$args));
        $broken->method('sql_like')->willReturnCallback(fn(...$args) => $real->sql_like(...$args));
        $broken->method('sql_like_escape')->willReturnCallback(fn(...$args) => $real->sql_like_escape(...$args));
        foreach (['get_record', 'get_records', 'get_records_select', 'get_records_sql', 'get_recordset_sql'] as $method) {
            $broken->method($method)->willThrowException(new \dml_read_exception('no such table'));
        }
        return $broken;
    }

    /**
     * Labels missing from the cache are stored with one call, however many there are.
     */
    public function test_missing_labels_are_cached_in_one_call(): void {
        $stored = [];
        $cache = $this->getMockBuilder(\core_cache\application_cache::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get_many', 'set', 'set_many'])
            ->getMock();
        $cache->method('get_many')->willReturnCallback(fn(array $keys) => array_fill_keys($keys, false));
        $cache->expects($this->never())->method('set');
        $cache->expects($this->once())->method('set_many')->willReturnCallback(
            function (array $entries) use (&$stored): int {
                $stored = $entries;
                return count($entries);
            }
        );
        $loaded = new \ReflectionProperty(\core_cache\factory::class, 'cachesfromdefinitions');
        $factory = \core_cache\factory::instance();
        $loaded->setValue($factory, ['local_dictionaries/labels' => $cache] + $loaded->getValue($factory));

        $labels = resolver::resolve_bulk('uf', ['SP', 'RJ', 'nowhere']);
        $this->assertSame(['SP' => 'Sao Paulo', 'RJ' => 'Rio'], $labels);
        $this->assertEqualsCanonicalizing(['Sao Paulo', 'Rio'], array_values($stored));

        // Nothing found, nothing to store: the single expected call was the one above.
        $this->assertSame([], resolver::resolve_bulk('uf', ['nowhere']));
        \core_cache\factory::reset();
    }

    /**
     * Labels stored in one call are read back from the cache.
     */
    public function test_cached_labels_are_read_back(): void {
        global $DB;
        resolver::resolve_bulk('uf', ['SP', 'RJ']);
        $DB->set_field('local_dictionaries_item', 'label', 'Changed behind the plugin', []);
        $this->assertSame(['SP' => 'Sao Paulo', 'RJ' => 'Rio'], resolver::resolve_bulk('uf', ['SP', 'RJ']));
    }
}
