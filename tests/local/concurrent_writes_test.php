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

use local_dictionaries\scripted_lock_factory;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/../fixtures/scripted_lock_factory.php');

/**
 * Tests for the lock every writer of items takes, and for an import that fails half way.
 *
 * Metadata stays in docblocks: the plugin supports Moodle 4.5, whose moodle-cs cannot read
 * PHPUnit attributes.
 *
 * @package    local_dictionaries
 * @category   test
 * @covers     \local_dictionaries\local\manager
 * @covers     \local_dictionaries\local\partial_import_exception
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class concurrent_writes_test extends \advanced_testcase {
    /**
     * Install the scripted locks and a domain with two items.
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $manager = new manager();
        $manager->upsert_domain('org', 'Org');
        $manager->upsert_items('org', [['code' => 'A', 'label' => 'A'], ['code' => 'B', 'label' => 'B']]);
        scripted_lock_factory::reset();
        $CFG->lock_factory = scripted_lock_factory::class;
    }

    /**
     * The two write paths.
     *
     * @return array
     */
    public static function write_path_provider(): array {
        return [
            'upsert_items' => ['upsert_items'],
            'upsert_items_chunked' => ['upsert_items_chunked'],
        ];
    }

    /**
     * The stored rows, by code key.
     *
     * @return array
     */
    private function items(): array {
        global $DB;
        return $DB->get_records('local_dictionaries_item', [], 'codekey', 'codekey, id, label, parentid');
    }

    /**
     * A parent link another request wrote while this one waited is seen by the cycle check.
     *
     * @dataProvider write_path_provider
     * @param string $method
     */
    public function test_two_writers_cannot_close_a_cycle(string $method): void {
        $manager = new manager();
        scripted_lock_factory::$before = function (): void {
            (new manager())->upsert_items('org', [['code' => 'B', 'label' => 'B', 'parentcode' => 'A']]);
        };

        try {
            $manager->$method('org', [['code' => 'A', 'label' => 'A', 'parentcode' => 'B']]);
            $this->fail('The second link closes a cycle.');
        } catch (\moodle_exception $e) {
            $this->assertSame('errorparentcycle', $e->errorcode);
        }
        $items = $this->items();
        $this->assertNull($items['a']->parentid);
        $this->assertSame((int)$items['a']->id, (int)$items['b']->parentid);
        $this->assertSame(0, scripted_lock_factory::$held, 'A refused write releases the lock');

        // Control: the same write is accepted once the other link is gone.
        $manager->upsert_items('org', [['code' => 'B', 'label' => 'B', 'parentcode' => '']]);
        $manager->$method('org', [['code' => 'A', 'label' => 'A', 'parentcode' => 'B']]);
        $this->assertSame((int)$items['b']->id, (int)$this->items()['a']->parentid);
        $this->assertSame(0, scripted_lock_factory::$held);
    }

    /**
     * A code another request added while this one waited is updated, not reported as a collision.
     *
     * @dataProvider write_path_provider
     * @param string $method
     */
    public function test_two_writers_of_one_new_code(string $method): void {
        scripted_lock_factory::$before = function (): void {
            (new manager())->upsert_items('org', [['code' => 'SP', 'label' => 'Other']]);
        };

        $counts = (new manager())->$method('org', [['code' => 'SP', 'label' => 'Mine'], ['code' => 'RJ', 'label' => 'Rio']]);

        $this->assertSame(['inserted' => 1, 'updated' => 1, 'ignored' => 0], $counts);
        $this->assertSame('Mine', $this->items()['sp']->label);
    }

    /**
     * While another write runs, every writer is refused as busy, with nothing written.
     */
    public function test_a_busy_dictionary_refuses_the_write(): void {
        $sink = $this->redirectEvents();
        $writes = [
            fn() => (new manager())->upsert_items('org', [['code' => 'C', 'label' => 'C']]),
            fn() => (new manager())->upsert_items_chunked('org', [['code' => 'C', 'label' => 'C']], 1),
            fn() => (new manager())->rekey_items(),
        ];

        foreach ($writes as $write) {
            $before = $this->items();
            scripted_lock_factory::$refuse = true;
            try {
                $write();
                $this->fail('The write must be refused.');
            } catch (\moodle_exception $e) {
                $this->assertSame('errorbusy', $e->errorcode);
            }
            $this->assertEquals($before, $this->items());

            // Control: with the lock free the same call goes through.
            scripted_lock_factory::$refuse = false;
            $write();
        }
        $this->assertArrayHasKey('c', $this->items());
        $resource = manager::LOCK_TYPE . '/' . manager::LOCK_RESOURCE;
        $this->assertSame([$resource], array_values(array_unique(scripted_lock_factory::$asked)));
        $this->assertCount(2, $sink->get_events());
        $sink->close();
    }

    /**
     * An import that fails in a later chunk says what the earlier ones saved, and keeps the original error.
     */
    public function test_a_later_chunk_that_fails_reports_what_was_saved(): void {
        global $DB;
        // Only a real rollback takes the failed chunk's rows away.
        $this->preventResetByRollback();
        // The parent disappears after the first chunk is committed, so the second one fails.
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\local_dictionaries\event\items_imported',
            'callback' => function () use ($DB): void {
                $DB->delete_records('local_dictionaries_item', ['codekey' => 'b']);
            },
        ]]);
        $items = [
            ['code' => 'A', 'label' => 'A changed'],
            ['code' => 'N1', 'label' => 'New 1'],
            ['code' => 'N2', 'label' => 'New 2', 'parentcode' => 'B'],
        ];

        try {
            (new manager())->upsert_items_chunked('org', $items, 2);
            $this->fail('The second chunk must fail.');
        } catch (partial_import_exception $e) {
            $this->assertSame('errorunknownparent', $e->errorcode);
            $this->assertSame(['inserted' => 1, 'updated' => 1, 'ignored' => 0], $e->totals);
            $failure = get_string('errorunknownparent', 'local_dictionaries', 'b');
            $this->assertSame($failure, $e->getMessage());
            $saved = get_string('importpartial', 'local_dictionaries', (object)$e->totals);
            $this->assertSame($failure . ' ' . $saved, $e->message_with_totals());
        }
        $this->assertArrayHasKey('n1', $this->items());
        $this->assertArrayNotHasKey('n2', $this->items());
        $this->assertSame(0, scripted_lock_factory::$held);
    }

    /**
     * An import whose failure follows no saved row is thrown as it is.
     */
    public function test_a_failure_before_any_saved_row_is_thrown_as_it_is(): void {
        global $DB;
        \core\event\manager::phpunit_replace_observers([[
            'eventname' => '\local_dictionaries\event\items_imported',
            'callback' => function () use ($DB): void {
                $DB->delete_records('local_dictionaries_item', ['codekey' => 'b']);
            },
        ]]);

        // The first chunk changes nothing.
        try {
            (new manager())->upsert_items_chunked('org', [
                ['code' => 'A', 'label' => 'A'],
                ['code' => 'N', 'label' => 'New', 'parentcode' => 'B'],
            ], 1);
            $this->fail('The second chunk must fail.');
        } catch (\moodle_exception $e) {
            $this->assertNotInstanceOf(partial_import_exception::class, $e);
            $this->assertSame('errorunknownparent', $e->errorcode);
        }
    }
}
