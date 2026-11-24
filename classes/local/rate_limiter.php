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

namespace enrol_event\local;

use cache;

/**
 * Limits how many registration attempts a user and an IP address can make in a time window.
 *
 * Counters live in the application cache `ratelimit`, in a fixed window that starts at the first
 * counted attempt. An attempt that is refused is not counted. A limit of 0 disables that check.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rate_limiter {
    /** @var int Length of the window in seconds, also the TTL of the cache definition. */
    public const WINDOW = 600;

    /** @var int Default attempts per user in a window. */
    public const DEFAULT_USER_LIMIT = 5;

    /** @var int Default attempts per IP address in a window. */
    public const DEFAULT_IP_LIMIT = 20;

    /** @var callable Returns the current time. */
    private $clock;

    /** @var int Attempts per user in a window. */
    private int $userlimit;

    /** @var int Attempts per IP address in a window. */
    private int $iplimit;

    /** @var int Length of the window in seconds. */
    private int $window;

    /** @var cache */
    private cache $cache;

    /**
     * Constructor.
     *
     * @param int $userlimit attempts per user in a window, 0 for no limit
     * @param int $iplimit attempts per IP address in a window, 0 for no limit
     * @param callable|null $clock returns the current time, defaults to time()
     * @param int $window length of the window in seconds
     */
    public function __construct(int $userlimit, int $iplimit, ?callable $clock = null, int $window = self::WINDOW) {
        $this->userlimit = $userlimit;
        $this->iplimit = $iplimit;
        $this->window = $window;
        $this->clock = $clock ?? time(...);
        $this->cache = cache::make('enrol_event', 'ratelimit');
    }

    /**
     * Builds a limiter from the admin settings.
     *
     * @param callable|null $clock returns the current time, defaults to time()
     * @return self
     */
    public static function from_config(?callable $clock = null): self {
        $user = get_config('enrol_event', 'ratelimituser');
        $ip = get_config('enrol_event', 'ratelimitip');
        return new self(
            $user === false ? self::DEFAULT_USER_LIMIT : max(0, (int) $user),
            $ip === false ? self::DEFAULT_IP_LIMIT : max(0, (int) $ip),
            $clock
        );
    }

    /**
     * Counts an attempt, unless the user or the IP address is over the limit.
     *
     * @param int $userid
     * @param string $ip remote address, empty to skip the IP check (CLI, no address)
     * @return bool true when the attempt is allowed and counted, false when it is refused
     */
    public function attempt(int $userid, string $ip): bool {
        $now = (int) ($this->clock)();
        $keys = [];
        if ($this->userlimit > 0) {
            $keys['u' . $userid] = $this->userlimit;
        }
        if ($this->iplimit > 0 && $ip !== '') {
            $keys[hash('sha256', $ip)] = $this->iplimit;
        }

        $entries = [];
        foreach ($keys as $key => $limit) {
            $entries[$key] = $this->read_entry($key, $now);
            if ($entries[$key][1] >= $limit) {
                return false;
            }
        }
        foreach ($entries as $key => [$start, $count]) {
            $this->cache->set($key, $start . ':' . ($count + 1));
        }
        return true;
    }

    /**
     * Reads the counter of a key, a new one when it is missing, malformed or out of its window.
     *
     * @param string $key
     * @param int $now
     * @return int[] [window start, attempts counted]
     */
    private function read_entry(string $key, int $now): array {
        $entry = $this->cache->get($key);
        $fresh = is_string($entry) && preg_match('/^(\d+):(\d+)$/', $entry, $m) && $now - (int) $m[1] < $this->window;
        return $fresh ? [(int) $m[1], (int) $m[2]] : [$now, 0];
    }
}
