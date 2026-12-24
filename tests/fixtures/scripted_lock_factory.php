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

namespace local_dictionaries;

/**
 * A lock factory that plays another request, which one PHPUnit process cannot run.
 *
 * It runs the work set in {@see self::$before} once, before it grants the first lock (the other
 * request finished while this one waited), refuses every lock while {@see self::$refuse} is set,
 * and counts the locks held. Install it with `$CFG->lock_factory = scripted_lock_factory::class`
 * after {@see self::reset()}.
 *
 * @package    local_dictionaries
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class scripted_lock_factory implements \core\lock\lock_factory {
    /** @var callable|null Work to run once, before the first lock is granted. */
    public static $before = null;

    /** @var bool Whether every lock is refused. */
    public static bool $refuse = false;

    /** @var int Locks granted and not released. */
    public static int $held = 0;

    /** @var array Every lock asked for, as "type/resource", in order. */
    public static array $asked = [];

    /** @var string The lock type. */
    private string $type;

    /**
     * A factory of one lock type.
     *
     * @param string $type
     */
    public function __construct($type) {
        $this->type = $type;
    }

    /**
     * Forget the script and the record.
     *
     * @return void
     */
    public static function reset(): void {
        self::$before = null;
        self::$refuse = false;
        self::$held = 0;
        self::$asked = [];
    }

    /**
     * Whether a timeout is honoured.
     *
     * @return bool
     */
    public function supports_timeout() {
        return true;
    }

    /**
     * Whether locks are released when the process ends.
     *
     * @return bool
     */
    public function supports_auto_release() {
        return true;
    }

    /**
     * Whether the factory can be used.
     *
     * @return bool
     */
    public function is_available() {
        return true;
    }

    /**
     * Answer as the script says.
     *
     * @param string $resource
     * @param int $timeout
     * @param int $maxlifetime
     * @return \core\lock\lock|bool
     */
    public function get_lock($resource, $timeout, $maxlifetime = 86400) {
        self::$asked[] = $this->type . '/' . $resource;
        if (self::$refuse) {
            return false;
        }
        if (self::$before !== null) {
            $work = self::$before;
            // Forgotten first: the work takes the lock itself.
            self::$before = null;
            $work();
        }
        self::$held++;
        return new \core\lock\lock($resource, $this);
    }

    /**
     * Release a lock.
     *
     * @param \core\lock\lock $lock
     * @return bool
     */
    public function release_lock(\core\lock\lock $lock) {
        self::$held--;
        return true;
    }
}
