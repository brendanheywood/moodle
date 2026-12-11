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

namespace core_admin\output;

use core_admin\setting\tree\category;
use core_admin\setting\tree\part_of_admin_tree;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * The navigation shown beside an admin settings page, listing everything in its section.
 *
 * A section is the node two levels below the top of the admin tree, for example "Report settings"
 * in Grades > Report settings. All of its descendants are shown, however deep they are, with the
 * page being viewed highlighted.
 *
 * @package    core_admin
 * @copyright  2026 Catalyst IT
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class section_navigation implements renderable, templatable {
    /** @var int The depth of a section, counting the root of the admin tree as 0. */
    protected const SECTION_DEPTH = 2;

    /**
     * Constructor.
     *
     * @param category $root The root of the admin tree.
     * @param string $current The name of the settings page being viewed.
     */
    public function __construct(
        /** @var category The root of the admin tree. */
        protected category $root,
        /** @var string The name of the settings page being viewed. */
        protected string $current,
    ) {
    }

    /**
     * Find the section containing the current page.
     *
     * @return category|null The section, or null if the page is not inside one.
     */
    protected function get_section(): ?category {
        return $this->find_section($this->root, 0, null);
    }

    /**
     * Search below a node for the current page, returning the section it is in.
     *
     * @param category $node The node to search below.
     * @param int $depth The depth of $node, counting the root as 0.
     * @param category|null $section The section $node is in, once past the section depth.
     * @return category|null
     */
    protected function find_section(category $node, int $depth, ?category $section): ?category {
        foreach ($node->get_children() as $child) {
            if ($child->name === $this->current) {
                // A category at the section depth is its own section, and a page directly
                // below a tab, which has no section, is listed with its siblings in the tab.
                if ($section === null && $depth + 1 === self::SECTION_DEPTH) {
                    return $child instanceof category ? $child : $node;
                }
                return $section;
            }
            if ($child instanceof category) {
                $childsection = $depth + 1 === self::SECTION_DEPTH ? $child : $section;
                if ($found = $this->find_section($child, $depth + 1, $childsection)) {
                    return $found;
                }
            }
        }
        return null;
    }

    /**
     * Whether the current page is a page directly in a tab, rather than in a section of it.
     *
     * @param category $node
     * @return bool
     */
    protected function is_loose_page(category $node): bool {
        if (!in_array($node, $this->root->get_children(), true)) {
            return false;
        }
        foreach ($node->get_children() as $child) {
            if ($child->name === $this->current && !($child instanceof category)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Whether a node should be listed.
     *
     * @param part_of_admin_tree $node
     * @return bool
     */
    protected function is_listed(part_of_admin_tree $node): bool {
        return !$node->is_hidden() && $node->check_access();
    }

    /**
     * Export one node, and everything below it.
     *
     * @param part_of_admin_tree $node
     * @return stdClass|null Null if the node isn't listed.
     */
    protected function export_node(part_of_admin_tree $node): ?stdClass {
        if (!$this->is_listed($node)) {
            return null;
        }

        $children = [];
        if ($node instanceof category) {
            foreach ($node->get_children() as $child) {
                if ($exported = $this->export_node($child)) {
                    $children[] = $exported;
                }
            }
            // A category with nothing listed in it is just noise.
            if (!$children) {
                return null;
            }
        }

        return (object) [
            'name' => $node->name,
            'text' => $node->visiblename,
            'url' => $node->get_settings_page_url()->out(false),
            'iscategory' => $node instanceof category,
            'current' => $node->name === $this->current,
            'haschildren' => !empty($children),
            'children' => $children,
        ];
    }

    /**
     * Export the General tab, if the current page is one of the pages directly in the root.
     *
     * Those pages have no category of their own, so they are listed together as the General tab.
     *
     * @return stdClass|null Null if the current page isn't one of them.
     */
    protected function export_general(): ?stdClass {
        $children = [];
        $iscurrent = false;
        foreach ($this->root->get_children() as $child) {
            if ($child instanceof category || !($exported = $this->export_node($child))) {
                continue;
            }
            $iscurrent = $iscurrent || $exported->current;
            $children[] = $exported;
        }
        if (!$iscurrent) {
            return null;
        }

        return (object) [
            'hasnavigation' => true,
            'text' => get_string('general'),
            'url' => (new \moodle_url('/admin/search.php', [], 'linkroot'))->out(false),
            'children' => $children,
        ];
    }

    #[\Override]
    public function export_for_template(renderer_base $output): stdClass {
        $data = (object) ['hasnavigation' => false];

        if ($general = $this->export_general()) {
            return $general;
        }

        $section = $this->get_section();
        if (!$section) {
            return $data;
        }

        $exported = $this->export_node($section);
        if (!$exported) {
            return $data;
        }

        $children = $exported->children;
        if ($this->is_loose_page($section)) {
            // The sections of a tab are separate from the pages directly in it, as on the admin index.
            $children = array_values(array_filter($children, fn($child) => !$child->iscategory));
        }

        $data->hasnavigation = true;
        $data->text = $exported->text;
        $data->url = $exported->url;
        $data->children = $children;
        return $data;
    }
}
