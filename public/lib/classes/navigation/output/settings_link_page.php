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

namespace core\navigation\output;

use core\navigation\navigation_node;
use renderable;
use renderer_base;
use stdClass;
use templatable;

/**
 * The admin tree shown as tabs of grouped links, as on the site administration page.
 *
 * Each tab is a list of sections. Links that sit directly in a tab, rather than in a sub-category,
 * are gathered into a section of their own so every section looks the same to the template.
 *
 * @package    core
 * @category   navigation
 * @copyright  2026 Catalyst IT
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class settings_link_page implements renderable, templatable {
    /**
     * Constructor.
     *
     * @param navigation_node $node The node whose children are shown as tabs.
     * @param array|false $secondarynavigation The exported secondary navigation which provides the tabs, or
     *      false to show the tabs in the page itself.
     * @param string|null $firsttext The name of the first tab, which holds the links directly in the node.
     *      Defaults to the text of the node.
     */
    public function __construct(
        /** @var navigation_node The node whose children are shown as tabs. */
        protected navigation_node $node,
        /** @var array|false The exported secondary navigation which provides the tabs. */
        protected array|false $secondarynavigation = false,
        /** @var string|null The name of the first tab. */
        protected ?string $firsttext = null,
    ) {
    }

    /**
     * Export a node and everything below it.
     *
     * @param navigation_node $node
     * @return stdClass
     */
    protected function export_node(navigation_node $node): stdClass {
        $url = $node->action instanceof \moodle_url ? $node->action->out() : (string) $node->action;
        $children = [];
        foreach ($node->children as $child) {
            if ($child->display) {
                $children[] = $this->export_node($child);
            }
        }
        return (object) [
            'text' => $node->text,
            'url' => $url,
            'current' => false,
            'haschildren' => !empty($children),
            'children' => $children,
        ];
    }

    /**
     * Export a section, which is a heading above a list of nodes.
     *
     * @param string $text The heading, or an empty string for none.
     * @param navigation_node[] $nodes The nodes in the section.
     * @return stdClass
     */
    protected function export_section(string $text, array $nodes): stdClass {
        return (object) [
            'text' => $text,
            'children' => array_map($this->export_node(...), $nodes),
        ];
    }

    /**
     * Export a tab, with the links directly in it as its first section.
     *
     * @param navigation_node $node The node the tab is for.
     * @param string $text The name of the tab, which is also the heading of its first section.
     * @param navigation_node[] $sections The sub-categories which are sections of the tab.
     * @return stdClass
     */
    protected function export_tab(navigation_node $node, string $text, array $sections): stdClass {
        $links = [];
        foreach ($node->children as $child) {
            if ($child->display && !$child->has_children()) {
                $links[] = $child;
            }
        }

        $exported = [];
        if ($links) {
            $exported[] = $this->export_section($text, $links);
        }
        foreach ($sections as $section) {
            $children = [];
            foreach ($section->children as $child) {
                if ($child->display) {
                    $children[] = $child;
                }
            }
            $exported[] = $this->export_section($section->text, $children);
        }

        return (object) [
            'key' => $node->key,
            'text' => $text,
            'sections' => $exported,
        ];
    }

    #[\Override]
    public function export_for_template(renderer_base $output): array {
        // Short branches are grouped together on the first tab, the rest each get a tab.
        $short = [];
        $tabs = [];
        foreach ($this->node->children as $child) {
            if (!$child->display || !$child->has_children()) {
                continue;
            }
            if ($child->is_short_branch()) {
                $short[] = $child;
            } else {
                $tabs[] = $child;
            }
        }

        $first = $this->export_tab($this->node, $this->firsttext ?? $this->node->text, $short);
        $first->active = true;
        $exported = [$first];
        foreach ($tabs as $tab) {
            $exported[] = $this->export_tab($tab, $tab->text, array_filter(
                iterator_to_array($tab->children, false),
                fn($child) => $child->display && $child->has_children(),
            ));
        }

        return [
            'secondarynavigation' => $this->secondarynavigation,
            'tabs' => $exported,
        ];
    }
}
