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

/**
 * Suggests a landing page slug for a new event from the course short name.
 *
 * @package    enrol_event
 * @copyright  2026 Antoni Bertran
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class slug_suggester {
    /** @var int Maximum slug length, as accepted by the slug validation. */
    private const MAXLENGTH = 100;

    /**
     * Returns a valid, unused slug built from the course short name, or '' when there is none.
     *
     * @param string $shortname course short name
     * @return string
     */
    public static function suggest(string $shortname): string {
        $base = self::slugify($shortname);
        if ($base === '') {
            return '';
        }
        $slug = $base;
        for ($n = 2; self::is_taken($slug); $n++) {
            $suffix = '-' . $n;
            $slug = rtrim(substr($base, 0, self::MAXLENGTH - strlen($suffix)), '-') . $suffix;
        }
        return self::is_valid($slug) ? $slug : '';
    }

    /**
     * Lowercases, transliterates and collapses everything that is not a letter or a digit into hyphens.
     *
     * @param string $text
     * @return string
     */
    private static function slugify(string $text): string {
        $text = \core_text::strtolower(\core_text::specialtoascii($text));
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
        $slug = rtrim(substr($slug, 0, self::MAXLENGTH), '-');
        return self::is_valid($slug) ? $slug : '';
    }

    /**
     * Applies the format rules of the slug validation.
     *
     * @param string $slug
     * @return bool
     */
    private static function is_valid(string $slug): bool {
        global $CFG;
        require_once($CFG->dirroot . '/enrol/event/lib.php');
        return \enrol_event_plugin::is_valid_slug($slug);
    }

    /**
     * Checks whether another event already uses the slug.
     *
     * @param string $slug
     * @return bool
     */
    private static function is_taken(string $slug): bool {
        global $DB;
        return $DB->record_exists('enrol_event', ['slug' => $slug]);
    }
}
