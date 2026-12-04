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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace local_notifystudents\local;

use html_writer;
use moodle_url;

/**
 * Shared page parts for the admin pages, rendered with the plugin's Mustache templates and
 * Moodle's own components: the page heading, the action bar (Moodle's tertiary navigation with
 * a page selector and buttons), cards, stat cards and badges.
 *
 * @package    local_notifystudents
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ui {
    /**
     * The plugin's pages: key => [url, string, capability].
     *
     * @return array
     */
    protected static function pages(): array {
        return [
            'dashboard' => ['/local/notifystudents/index.php', 'dashboard', 'local/notifystudents:viewreport'],
            'upcoming' => ['/local/notifystudents/upcoming.php', 'upcomingcourses', 'local/notifystudents:viewreport'],
            'report' => ['/local/notifystudents/report.php', 'report', 'local/notifystudents:viewreport'],
            'schedules' => ['/local/notifystudents/schedules.php', 'schedules', 'moodle/site:config'],
            'category' => ['/local/notifystudents/category.php', 'runbycategory', 'moodle/site:config'],
            'settings' => ['/admin/settings.php?section=local_notifystudents_settings', 'settings', 'moodle/site:config'],
        ];
    }

    /**
     * Sets the page heading to the plugin name instead of the site name. Call it after
     * admin_externalpage_setup() and before $OUTPUT->header().
     *
     * @return void
     */
    public static function setup_page(): void {
        global $PAGE;
        $PAGE->set_heading(get_string('pluginname', 'local_notifystudents'));
        // Match the admin tree entry without the filter parameters, so the breadcrumb stays
        // when the page is filtered or paged.
        \navigation_node::override_active_url(new moodle_url($PAGE->url->out_omit_querystring()), true);
    }

    /**
     * The page selector: a Moodle url_select listing the pages the user can open.
     *
     * @param string $active The active page key.
     * @return string HTML.
     */
    public static function selector(string $active): string {
        global $OUTPUT;
        $context = \context_system::instance();
        $urls = [];
        $selected = '';
        foreach (self::pages() as $key => [$url, $string, $capability]) {
            if (!has_capability($capability, $context)) {
                continue;
            }
            $value = (new moodle_url($url))->out(false);
            $urls[$value] = get_string($string, 'local_notifystudents');
            if ($key === $active) {
                $selected = $value;
            }
        }
        $select = new \url_select($urls, $selected, null, 'local_notifystudents_pages');
        $select->set_label(get_string('pluginname', 'local_notifystudents'), ['class' => 'visually-hidden sr-only']);
        return $OUTPUT->render($select);
    }

    /**
     * Opens the page wrapper and prints the action bar (page selector on the left, buttons on
     * the right) and an optional description. Close it with footer().
     *
     * @param string $active The active page key.
     * @param string $description Optional HTML line under the bar.
     * @param string $actions Optional HTML buttons for the right side.
     * @return string HTML.
     */
    public static function header(string $active, string $description = '', string $actions = ''): string {
        global $OUTPUT;
        return self::bar(self::selector($active), $description, $actions);
    }

    /**
     * Opens the page wrapper and prints the action bar with any content on the left. Close it
     * with footer().
     *
     * @param string $start HTML for the left of the bar.
     * @param string $description Optional HTML line under the bar.
     * @param string $actions Optional HTML buttons for the right side.
     * @return string HTML.
     */
    public static function bar(string $start, string $description = '', string $actions = ''): string {
        global $OUTPUT;
        return html_writer::start_div('local-notifystudents') . $OUTPUT->render_from_template('local_notifystudents/action_bar', [
            'start' => $start,
            'actions' => $actions,
            'description' => $description,
        ]);
    }

    /**
     * Just the action bar, in its own wrapper: for the settings page, where Moodle prints
     * the page itself.
     *
     * @param string $active The active page key.
     * @return string HTML.
     */
    public static function nav_only(string $active): string {
        return self::bar(self::menu($active)) . self::footer();
    }

    /**
     * The page selector as a dropdown of links, for the settings page: Moodle prints that page
     * inside its own form, and the url_select's form would be nested in it and dropped by the
     * browser, so picking a page would do nothing.
     *
     * @param string $active The active page key.
     * @return string HTML.
     */
    public static function menu(string $active): string {
        $context = \context_system::instance();
        $items = '';
        $current = '';
        foreach (self::pages() as $key => [$url, $string, $capability]) {
            if (!has_capability($capability, $context)) {
                continue;
            }
            $name = get_string($string, 'local_notifystudents');
            $attributes = ['class' => 'dropdown-item' . ($key === $active ? ' active' : '')];
            if ($key === $active) {
                $current = $name;
                $attributes['aria-current'] = 'page';
            }
            $items .= html_writer::link(new moodle_url($url), $name, $attributes);
        }
        $id = \html_writer::random_id('ns-pages');
        $button = html_writer::tag('button', $current, ['type' => 'button', 'id' => $id,
            'class' => 'btn btn-outline-secondary dropdown-toggle', 'data-toggle' => 'dropdown', 'data-bs-toggle' => 'dropdown',
            'aria-haspopup' => 'true', 'aria-expanded' => 'false',
            'aria-label' => get_string('pluginname', 'local_notifystudents') . ': ' . $current]);
        return html_writer::div($button . html_writer::div($items, 'dropdown-menu', ['aria-labelledby' => $id]), 'dropdown');
    }

    /**
     * Closes the page wrapper.
     *
     * @return string HTML.
     */
    public static function footer(): string {
        return html_writer::end_div();
    }

    /**
     * A row of stat cards.
     *
     * @param array $stats Each from stat().
     * @param bool $wide Four cards to a row instead of six.
     * @return string HTML.
     */
    public static function stats(array $stats, bool $wide = false): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_notifystudents/stats', ['stats' => array_values($stats), 'wide' => $wide]);
    }

    /**
     * One stat card's data, for stats().
     *
     * @param string $label The label.
     * @param int|string $value The big number.
     * @param string $icon Font Awesome classes.
     * @param string $tone neutral, success, danger, warning or info.
     * @param moodle_url|null $link Where the card links to.
     * @return array
     */
    public static function stat(string $label, $value, string $icon, string $tone = 'neutral', ?moodle_url $link = null): array {
        return [
            'label' => $label,
            'value' => (string) $value,
            'icon' => $icon,
            'tone' => $tone,
            'url' => $link ? $link->out(false) : null,
        ];
    }

    /**
     * A Bootstrap card with a title, an optional link on the right, and a body.
     *
     * @param string $title The title.
     * @param string $body HTML.
     * @param string $action Optional HTML for the right of the title.
     * @param bool $flush True when the body is a table or list that should reach the card edges.
     * @return string HTML.
     */
    public static function card(string $title, string $body, string $action = '', bool $flush = false): string {
        global $OUTPUT;
        return $OUTPUT->render_from_template('local_notifystudents/card', [
            'title' => $title,
            'action' => $action,
            'body' => $body,
            'flush' => $flush,
        ]);
    }

    /**
     * A small link for a card's title row, with an arrow.
     *
     * @param moodle_url $url The target.
     * @param string $text The text.
     * @return string HTML.
     */
    public static function cardlink(moodle_url $url, string $text): string {
        return html_writer::link($url, s($text) . ' ' . self::icon('fa-solid fa-arrow-right'), ['class' => 'small']);
    }

    /**
     * A pill badge.
     *
     * @param string $text The text.
     * @param string $tone neutral, success, danger, warning or info.
     * @return string HTML.
     */
    public static function badge(string $text, string $tone = 'neutral'): string {
        return html_writer::span(s($text), 'badge rounded-pill ns-badge ns-tone-' . $tone);
    }

    /**
     * A muted empty-state line.
     *
     * @param string $text The text.
     * @return string HTML.
     */
    public static function empty(string $text): string {
        return html_writer::div(s($text), 'text-muted text-center py-4');
    }

    /**
     * A Font Awesome icon, hidden from screen readers.
     *
     * @param string $classes e.g. 'fa-solid fa-envelope'.
     * @return string HTML.
     */
    public static function icon(string $classes): string {
        return html_writer::tag('i', '', ['class' => 'icon ' . $classes, 'aria-hidden' => 'true']);
    }
}
