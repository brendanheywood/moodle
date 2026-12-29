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

namespace core;

/**
 * Helper utility for Moodle language pack selection.
 *
 * @package    core
 * @copyright  2026 Brendan Heywood <brendan@catalyst-au.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class lang {
    /**
     * Given an HTTP Accept-Language header value, return the best matching installed
     * Moodle language pack code.
     *
     * Returns null when the header is absent or when no installed pack matches
     * any of the browser's preferred languages.
     *
     * Matching is attempted from most exact match to more relaxed matching:
     *   1. Exact match after normalising  eg 'en-AU' -> "en_au'.
     *   2. Base language match eg 'en-US' -> 'en'.
     *   3. Same base family match eg 'en-CA' -> 'en_us'.
     *
     * @param string|null $header the raw value of the HTTP Accept-Language header,
     *                            or null when the header is not present
     * @return string|null matched language pack code, null if no match
     */
    public static function match_lang_from_browser_header(?string $header): ?string {
        if ($header === null) {
            return null;
        }

        // Extract and clean langs from header, preserving q-value order.
        $rawlangs = str_replace('-', '_', $header);
        $rawlangs = explode(',', $rawlangs);

        // Build a list of [lang, q, sequence] to handle equal-priority entries correctly.
        $candidates = [];
        $sequence = 0;
        foreach ($rawlangs as $lang) {
            $lang = trim($lang);
            if (strpos($lang, ';') === false) {
                $candidates[] = ['lang' => $lang, 'q' => 1.0, 'seq' => $sequence++];
            } else {
                $parts = explode(';', $lang);
                $pos = strpos($parts[1], '=');
                $q = (float) substr($parts[1], $pos + 1);
                $candidates[] = ['lang' => trim($parts[0]), 'q' => $q, 'seq' => $sequence++];
            }
        }

        // Sort by q descending, then by original sequence ascending as tie-breaker.
        usort($candidates, function ($a, $b) {
            if ($b['q'] !== $a['q']) {
                return $b['q'] <=> $a['q'];
            }
            return $a['seq'] <=> $b['seq'];
        });

        $langs = array_column($candidates, 'lang');

        $stringmanager = get_string_manager();
        $installed = $stringmanager->get_list_of_translations();

        // For each language in priority order, try matching from most to least specific before
        // moving on to the next candidate. This ensures a higher-priority language with only a
        // family match (e.g. en-AU → en_us) correctly beats a lower-priority exact match (e.g. fr).
        foreach ($langs as $lang) {
            $lang = strtolower(clean_param($lang, PARAM_SAFEDIR));
            $base = explode('_', $lang, 2)[0];

            // 1. Exact match, e.g. 'en-AU' → 'en_au'.
            if ($stringmanager->translation_exists($lang, false)) {
                return $lang;
            }

            // 2. Base language match, e.g. 'en-US' → 'en'.
            if ($stringmanager->translation_exists($base, false)) {
                return $base;
            }

            // 3. Same-base family match, e.g. 'en-CA' → 'en_us'.
            foreach ($installed as $pack => $name) {
                if ($base === explode('_', $pack, 2)[0]) {
                    return $pack;
                }
            }
        }

        return null;
    }

    /**
     * Find the key matching a Moodle language code in a list of keys that use BCP 47 style language tags.
     *
     * Moodle codes are lowercase with underscores, such as 'pt_br', whereas external data such as GeoIP2
     * place names and the Accept-Language header use BCP 47 tags (https://www.rfc-editor.org/info/bcp47),
     * such as 'pt-BR'. Matching ignores case and treats '-' and '_' the same, trying an exact match first
     * and then the base language, e.g. 'en_au' matches 'en'.
     *
     * Only simple language and region tags are handled. Script subtags (e.g. 'zh-Hant-TW') are not matched,
     * and Moodle variant packs (e.g. 'de_du') only match their base language, e.g. 'de'.
     *
     * @param string $lang A Moodle language code, e.g. 'pt_br'.
     * @param string[] $keys The available keys, e.g. ['en', 'pt-BR'].
     * @return string|null The matching key exactly as given in $keys, or null if there is no match.
     */
    public static function match_key_from_lang(string $lang, array $keys): ?string {
        $normalised = [];
        foreach ($keys as $key) {
            $normalised[strtolower(str_replace('-', '_', (string) $key))] ??= $key;
        }

        $lang = strtolower(str_replace('-', '_', $lang));
        foreach ([$lang, explode('_', $lang, 2)[0]] as $candidate) {
            if (isset($normalised[$candidate])) {
                return $normalised[$candidate];
            }
        }

        return null;
    }

    /**
     * Convert a Moodle language code to a BCP 47 language tag, for use by external services.
     *
     * Moodle codes are lowercase with underscores, such as 'pt_br', whereas BCP 47 tags
     * (https://www.rfc-editor.org/info/bcp47) use hyphens and an uppercase region, such as 'pt-BR'.
     *
     * Moodle has many language packs that are not real locales, such as the variants 'de_du', 'de_comm' and
     * 'de_kids'. Only a second part that is a real country code is kept as the region, so those variants
     * become their base language, e.g. 'de'. The Serbian script packs 'sr_lt' and 'sr_cr' become 'sr-Latn'
     * and 'sr-Cyrl'.
     *
     * The 'localecldr' string in langconfig is deliberately not used. It is the locale for formatting numbers and
     * currencies, not a statement of the pack's language, and packs often leave it as an untranslated default.
     *
     * @param string $lang A Moodle language code, e.g. 'pt_br'.
     * @return string The BCP 47 language tag, e.g. 'pt-BR'.
     */
    public static function to_bcp47(string $lang): string {
        $parts = explode('_', strtolower(str_replace('-', '_', $lang)));
        $language = $parts[0];

        $scripts = ['sr_lt' => 'sr-Latn', 'sr_cr' => 'sr-Cyrl'];
        if (isset($parts[1]) && isset($scripts["{$language}_{$parts[1]}"])) {
            return $scripts["{$language}_{$parts[1]}"];
        }

        $region = strtoupper($parts[1] ?? '');
        if ($region !== '' && isset(get_string_manager()->get_list_of_countries(true)[$region])) {
            return "{$language}-{$region}";
        }

        return $language;
    }
}
