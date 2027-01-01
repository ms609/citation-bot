<?php

declare(strict_types=1);

require_once __DIR__ . '/constants.php';    // @codeCoverageIgnore

/* junior_test - tests a name for a Junior appellation or generational suffix
 * Input: $name - the name to be tested
 * Output: array ($name without suffix, generational suffix if present)
 * Recognized suffixes: Jr, Jr., and ordinal numbers (2nd, 3rd, 4th, 5th, etc.)
 */

/** @return array<string> */
function junior_test(string $name): array {
    $junior = mb_substr($name, -3) === " Jr" ? " Jr" : "";
    if ($junior) {
        $name = mb_substr($name, 0, -3);
    } else {
        $junior = mb_substr($name, -4) === " Jr." ? " Jr." : "";
        if ($junior) {
            $name = mb_substr($name, 0, -4);
        } else {
            if (preg_match('~ (\d{1,2}(?:st|nd|rd|th)\.?)$~i', $name, $matches)) {
                $junior = ' ' . $matches[1];
                $name = mb_substr($name, 0, -mb_strlen($junior));
            }
        }
    }
    if (mb_substr($name, -1) === ",") {
        $name = mb_substr($name, 0, -1);
    }
    return [$name, $junior];
}

/** @return array<string> */
function split_author(string $value): array {
    if (mb_substr_count($value, ',') !== 1) {
        return [];
    }
    return explode(',', $value, 2);
}

function clean_up_full_names(string $value): string {
    $value = mb_trim($value);
    $value = str_replace([",;", " and;", " and ", " ;", "  ", "+", "*"], [";", ";", " and ", ";", " ", "", ""], $value);
    $value = mb_trim(straighten_quotes($value, true));
    if (mb_substr($value, -1) === '.') { // Do not lose last period
        $value = sanitize_string($value) . '.';
    } else {
        $value = sanitize_string($value);
    }
    return $value;
}

function clean_up_last_names(string $value): string {
    $value = mb_trim($value);
    $value = str_replace([",;", " and;", " and ", " ;", "  ", "+", "*"], [";", ";", " ", ";", " ", "", ""], $value);
    $value = mb_trim(straighten_quotes($value, true));
    if (mb_substr($value, -1) === '.') { // Do not lose last period
        $value = sanitize_string($value) . '.';
    } else {
        $value = sanitize_string($value);
    }
    return str_replace('..', '.', $value);
}

function clean_up_first_names(string $value): string {
    $value = mb_trim($value);
    $value = str_replace([",;", " and;", " and ", " ;", "  ", "+", "*"], [";", ";", " ", ";", " ", "", ""], $value);
    $value = mb_trim(straighten_quotes($value, true));
    if (mb_substr($value, -1) === '.') { // Do not lose last period
        $value = sanitize_string($value) . '.';
    } else {
        $value = sanitize_string($value);
    }
    if ((mb_strlen($value) === 1 || preg_match('~^\p{L}\p{M}+$~uD', $value)) && is_initials($value)) {
        $value .= '.';
    } elseif (mb_substr($value, -2, 1) === " " && is_initials(mb_substr($value, -1))) {
        if (mb_strlen($value) === 3 && is_initials(mb_substr($value, 0, 1))) { // Special case for "F M" -- add dots to both
            $value = mb_substr($value, 0, 1) . '. ' . mb_substr($value, -1, 1) . '.';
        } elseif (mb_strlen($value) > 3) { // Single character at end
             $value .= '.';
        }
    }
    return $value;
}

/**
 * Surnames that start with "Mac" but are not Gaelic patronymics, so the letter after "Mac" stays lower case.
 * Lower case, as compared inside format_surname().  Extend as further names are reported.
 */
const MAC_SURNAMES_WITHOUT_INNER_CAPITAL = [
    'macaluso', 'macario', 'macaulay', 'macchi', 'macedo', 'macek', 'macias', 'macías', 'maciel',
    'mackey', 'mackie', 'macklin', 'macomber', 'macready', 'macron', 'macura',
    // Attested Polish, Filipino, Italian, and other non-Gaelic spellings.
    'macabenta', 'macalalad', 'macalinao', 'macalintal', 'macapagal', 'macaraeg',
    'macaraig', 'macaspac', 'macatangay', 'maceda', 'macera', 'maciej',
    'maciejak', 'maciejczyk', 'maciejewski', 'maciejowski', 'mackiewicz', 'macri',
    'macrini', 'macrì', 'macuga',
];

/** These letters give casing rules for dotted and dotless I in Turkic names. */
function name_uses_turkic_casing(string $name): bool {
    // Ş alone is ambiguous, including in Romanian data written with a cedilla.
    return $name === 'IŞIK' || preg_match('~[İıĞğ]~u', $name) === 1;
}

function lowercase_name(string $name, bool $turkic): string {
    return mb_strtolower($turkic ? strtr($name, ['I' => 'ı', 'İ' => 'i']) : $name);
}

function uppercase_name_initial(string $initial, bool $turkic): string {
    return mb_strtoupper($turkic ? strtr($initial, ['i' => 'İ', 'ı' => 'I']) : $initial);
}

/** Institutional author acronyms must not be formatted as personal surnames. */
function is_institutional_author_acronym(string $name): bool {
    return in_array($name, ['ESA', 'NASA'], true);
}

/** Decode imported names as plain text while protecting wikitext delimiters. */
function decode_name_entities(string $name): string {
    for ($i = 0; $i < 3 && str_contains($name, '&'); ++$i) {
        $decoded = html_entity_decode($name, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
        if ($decoded === $name) {
            break;
        }
        $name = $decoded;
    }
    $name = strtr($name, WIKITEXT_DELIMITER_ENTITIES);
    return str_replace("''", '&#0039;&#0039;', $name);
}

/**
 * Full-name spellings for apostrophe prefixes whose case cannot be inferred from
 * a one-letter prefix.  Keys use ASCII apostrophes and Unicode lowercase.
 * Exact matching avoids changing unrelated French/Italian surname particles.
 */
const SURNAME_APOSTROPHE_CASE_EXCEPTIONS = [
    "d'agostino" => "D'Agostino",
    "d'alembert" => "d'Alembert",
    "d'alessandro" => "D'Alessandro",
    "d'alessio" => "D'Alessio",
    "d'amato" => "D'Amato",
    "d'amico" => "D'Amico",
    "d'andrea" => "D'Andrea",
    "d'angelo" => "D'Angelo",
    "d'annunzio" => "D'Annunzio",
    "d'antoni" => "D'Antoni",
    "d'arc" => "d'Arc",
    "d'artagnan" => "d'Artagnan",
    "d'avila" => "D'Avila",
    "d'elia" => "D'Elia",
    "d'esposito" => "D'Esposito",
    "d'onofrio" => "D'Onofrio",
    "d'urso" => "D'Urso",
    "l'amour" => "L'Amour",
    "l'amoureux" => "L'Amoureux",
    "l'archevêque" => "L'Archevêque",
    "l'ecuyer" => "L'Ecuyer",
    "l'estrange" => "L'Estrange",
    "l'hermite" => "l'Hermite",
    "l'heureux" => "L'Heureux",
    "l'hôpital" => "L'Hôpital",
    "o'brien" => "O'Brien",
    "o'connor" => "O'Connor",
    "o'neill" => "O'Neill",
];

/**
 * Surname particles ("van der Waals", "de la Cruz") whose lower case is kept when the source already wrote them that way.
 * They are NOT lower cased on their own: the same words are capitalised in many real surnames ("Van Dyke", "Le Guin").
 * Lower case, as compared inside keep_surname_particle_case().  "von", "und" and "de la" are always lower cased by format_surname_2().
 * Extend as further names are reported.
 */
const SURNAME_PARTICLES_KEPT_IN_LOWER_CASE = [
    'af', 'al', 'av', 'bin', 'da', 'dal', 'dalla', 'das', 'de', 'degli', 'dei', 'del', 'della', 'delle',
    'den', 'der', 'des', 'di', 'do', 'dos', 'du', 'el', 'ibn', 'la', 'le', 'te', 'ten', 'ter', 'van',
    'vom', 'zu', 'zum', 'zur',
];

/**
 * Put back the lower case that the source gave to surname particles, after everything was title cased.
 * Only a name that also contains a capital is trusted: an all lower case source says nothing about its particles.
 * A particle that ends the name is not a particle ("Le Van"), so it is left as formatted.
 */
function keep_surname_particle_case(string $source, string $formatted): string {
    if ($source === mb_strtolower($source)) {
        return $formatted;
    }
    // Keep the separators, so that the original spacing survives
    $source_parts = preg_split('~(\s+)~u', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
    $formatted_parts = preg_split('~(\s+)~u', $formatted, -1, PREG_SPLIT_DELIM_CAPTURE);
    if ($source_parts === false || $formatted_parts === false || count($source_parts) !== count($formatted_parts)) {
        return $formatted;
    }
    $last_word = count($source_parts) - 1; // Words are at even positions, separators at odd positions
    foreach ($source_parts as $position => $word) {
        if ($position % 2 === 0 && $position < $last_word && in_array($word, SURNAME_PARTICLES_KEPT_IN_LOWER_CASE, true)) {
            $formatted_parts[$position] = $word;
        }
    }
    return implode('', $formatted_parts);
}

function format_surname(string $surname): string {
    $surname = decode_name_entities($surname);
    $surname = mb_trim(normalize_unicode_nfc($surname));
    if (is_institutional_author_acronym($surname)) {
        return $surname;
    }
    if ($surname === '-') {
        return '';
    }
    if ($surname === '') {
        return '';
    }
    $surname_case_key = mb_strtolower(str_replace('’', "'", $surname));
    if (isset(SURNAME_APOSTROPHE_CASE_EXCEPTIONS[$surname_case_key])) {
        $canonical = SURNAME_APOSTROPHE_CASE_EXCEPTIONS[$surname_case_key];
        return str_contains($surname, '’') ? str_replace("'", '’', $canonical) : $canonical;
    }
    if (preg_match('~^\S\.?$~u', $surname)) {
        return mb_strtoupper($surname); // Just a single initial, with or without period
    }
    $hyphenated = preg_replace("~-~u", " - ", $surname);
    if ($hyphenated !== null) {
        $surname = $hyphenated;
    }
    $prefix = mb_strtolower(mb_substr($surname, 0, 2));
    if ($prefix === "o'" || $prefix === 'o’') {
        return 'O' . mb_substr($prefix, 1) . format_surname_2(mb_substr($surname, 2));
    }
    if ($prefix === 'mc') {
        return "Mc" . format_surname_2(mb_substr($surname, 2));
    }
    $lower_surname = mb_strtolower($surname);
    if (mb_substr($lower_surname, 0, 3) === "mac" && mb_strlen($surname) > 5 && mb_strpos($surname, "-") === false && mb_substr($lower_surname, 3, 1) !== "h" && !in_array($lower_surname, MAC_SURNAMES_WITHOUT_INNER_CAPITAL, true)) {
        return "Mac" . format_surname_2(mb_substr($surname, 3));
    }
    return format_surname_2($surname); // Case of surname
}

function format_surname_2(string $surname): string {
    $ret = str_replace(" - ", "-", $surname);
    $source = $ret;
    $formatted = preg_replace_callback("~(\p{L}\p{M}*)((?:\p{L}\p{M}*)*)~u",
        static function (array $matches): string {
            if ($matches[2] === '') {
                return mb_strtolower($matches[1]);
            }
            $turkic = name_uses_turkic_casing($matches[0]);
            $lowercase = lowercase_name($matches[0], $turkic);
            $initial_length = mb_strlen(lowercase_name($matches[1], $turkic));
            return uppercase_name_initial($matches[1], $turkic) . mb_substr($lowercase, $initial_length);
        },
        $ret);
    if ($formatted !== null) {
        $ret = normalize_unicode_nfc($formatted);
    }
    $ret = str_ireplace(['Von ', 'Und ', 'De La '], ['von ', 'und ', 'de la '], $ret);
    $ret = keep_surname_particle_case($source, $ret);
    return safe_preg_replace_callback('~;\w~',
        static function (array $matches): string {
            return mb_strtolower($matches[0]);
        },
        $ret);
}

function format_forename(string $forename): string {
    $forename = decode_name_entities($forename);
    $forename = mb_trim(normalize_unicode_nfc($forename));
    if ($forename === '-' || $forename === '') {
        return '';
    }
    $formatted = preg_replace_callback("~(\p{L}\p{M}*)((?:\p{L}\p{M}*){3,})~u",
        static function (array $matches): string {
            $turkic = name_uses_turkic_casing($matches[0]);
            $lowercase = lowercase_name($matches[0], $turkic);
            $initial_length = mb_strlen(lowercase_name($matches[1], $turkic));
            return uppercase_name_initial($matches[1], $turkic) . mb_substr($lowercase, $initial_length);
        },
        $forename);
    if ($formatted !== null) {
        $forename = normalize_unicode_nfc($formatted);
    }
    return str_replace([" ."], "", mb_trim($forename));
}

/**
 * Returns a string of initials
 *
 * @param string $str A series of initials, in any format.  NOTE! Do not pass a forename here!
 */
function format_initials(string $str): string {
    $str = mb_trim(normalize_unicode_nfc($str));
    if ($str === "") {
        return "";
    }
    $end = mb_substr($str, mb_strlen($str) - 1) === ";" ? ";" : '';
    preg_match_all('~[\p{L}\p{N}_]\p{M}*~u', $str, $match);
    return mb_strtoupper(implode(".", $match[0]) . ".") . $end;
}

function is_initials(string $str): bool {
    $str = mb_trim(normalize_unicode_nfc($str));
    if (!$str) {
        return false;
    }
    if (preg_match('~\p{Lo}~u', $str) === 1) {
        return false;
    }
    $letters = safe_preg_replace('~\p{M}+~u', '', str_replace(["-", ".", ";"], "", $str));
    if (mb_strlen($letters) > 3 || $letters === '') {
        return false;
    }
    if (mb_strlen($letters) === 1) {
        return true;
    }
    if (mb_strtoupper($str) !== $str) {
        return false;
    }
    return true;
}

/**
 * Mirrors Module:Citation/CS1 is_suffix(): the generational suffixes that
 * Vancouver style accepts.  Case-sensitive — "Jr." is not the same as "Jr".
 */
function vanc_suffix_valid(string $suffix): bool {
    return in_array($suffix, ['Jr', 'Sr', 'Jnr', 'Snr', '1st', '2nd', '3rd'], true)
        || preg_match('~^\dth$~', $suffix) === 1;
}

/**
 * Runs some tests to see if the full name of a single author is unlikely to be the name of a person.
 */
function author_is_human(string $author): bool {
    $author = mb_trim($author);
    $chars = count_chars($author);
    if ($chars[ord(":")] > 0 || $chars[ord(" ")] > 3 || mb_strlen($author) > 33
        || mb_substr(mb_strtolower($author), 0, 4) === "the "
        || (str_ireplace(NON_HUMAN_AUTHORS, '', $author) !== $author)  // This is the use a replace to see if a substring is present trick
        || preg_match("~[A-Z]{3}~", $author)
        || is_institutional_author_name($author)
        || is_generic_name($author) // CS1 "Cite uses generic name" triggers
        || mb_substr(mb_strtolower($author), -4) === " inc"
        || mb_substr(mb_strtolower($author), -5) === " inc."
        || mb_substr(mb_strtolower($author), -4) === " llc"
        || mb_substr(mb_strtolower($author), -5) === " llc."
        || mb_substr(mb_strtolower($author), -5) === " book"
        || mb_substr(mb_strtolower($author), -6) === " books"
        || mb_substr(mb_strtolower($author), -8) === " nyheter"
        || mb_substr_count($author, ' ') > 3 // Even if human, hard to format
    ) {
        return false;
    }
    return true;
}

/** Recognize organization names that start with a Cyrillic institutional label. */
function is_institutional_author_name(string $name): bool {
    return preg_match(
        '~\A(?:министерство|міністерство|департамент|комитет|комітет|агентство|академия|академія|университет|університет)\s+\p{L}~iu',
        mb_trim($name)
    ) === 1;
}

/** Returns the author's name formatted as Surname, F.I. */
function format_author(string $author): string {
    // Requires an author who is formatted as SURNAME, FORENAME or SURNAME FORENAME or FORENAME SURNAME. Substitute initials for forenames if needed
    $surname = '';
    $author = html_entity_decode($author, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    $author = mb_trim(normalize_unicode_nfc($author));
    $author = safe_preg_replace('~\p{Zs}+~u', ' ', $author);
    if (is_institutional_author_acronym($author) || is_institutional_author_name($author)) {
        return $author;
    }
    // An unstructured name in a caseless script provides no signal for name order.
    if (!str_contains($author, ',') && preg_match('~\p{Lo}~u', $author) === 1 &&
            preg_match('~[\p{Lu}\p{Ll}\p{Lt}]~u', $author) === 0) {
        return $author;
    }
    [$author, $junior] = junior_test($author);
    // Google and Zotero sometimes have these (sir) and just sir
    $author = safe_preg_replace("~ ?\((?i)sir(?-i)\.?\)~", "", $author);
    $author = safe_preg_replace("~^( ?sir )~", "", $author);
    $author = safe_preg_replace("~^(, sir )~", ", ", $author);

    $ends_with_period = (mb_substr(mb_trim($author), -1) === ".");

    $author = safe_preg_replace("~(^[;,.\s]+|[;,.\s]+$)~", "", mb_trim($author)); //Housekeeping
    $author = safe_preg_replace("~^[aA]nd ~", "", mb_trim($author)); // Just in case it has been split from a Smith; Jones; and Western
    if ($author === "") {
            return "";
    }

    $auth = explode(",", $author);
    if (isset($auth[1])) {
        /* Possibilities:
        Smith, A. B.
        */
        $surname = $auth[0];
        $fore = $auth[1];
    } else { //Otherwise we've got no handy comma to separate; we'll have to use spaces and periods.
        $auth = explode(".", $author);
        if (isset($auth[1])) {
            /* Possibilities are:
            M.A. Smith
            Smith M.A.
            Smith MA.
            Martin A. Smith
            MA Smith.
            Martin Smith.
            */
            $countAuth = count($auth);
            if ($ends_with_period) {
                $i = [];
                // it ends in a .
                if (is_initials($auth[$countAuth - 1])) {
                    // it's Conway Morris S.C.
                    foreach (explode(" ", $auth[0]) as $bit) {
                        if (is_initials($bit)) {
                            $i[] = format_initials($bit);
                        } else {
                            $surname .= "{$bit} ";
                        }
                    }
                    unset($auth[0]);
                    foreach ($auth as $bit) {
                        if (is_initials($bit)) {
                            $i[] = format_initials($bit) . '.';
                        } else {
                            $i[] = $bit;
                        }
                    }
                } else {
                    foreach ($auth as $A) {
                        if (is_initials($A)) {
                            $i[] = format_initials($A) . '.';
                        } else {
                            $i[] = $A;
                        }
                    }
                }
                $fore = mb_strtoupper(implode(" ", $i));
            } else {
                // it ends with the surname
                $surname = $auth[$countAuth - 1];
                unset($auth[$countAuth - 1]);
                $fore = implode(".", $auth);
            }
        } else {
            // We have no punctuation! Let's delimit with spaces.
            $chunks = array_reverse(explode(" ", $author));
            $i = [];
            foreach ($chunks as $chunk) {
                if (!$surname && !is_initials($chunk)) {
                    $surname = $chunk;
                } else {
                    array_unshift($i, is_initials($chunk) ? format_initials($chunk) : $chunk);
                }
            }
            $fore = implode(" ", $i);
        }
    }
    // Special cases when code cannot fully determine things, or if the name is only Smith
    if (mb_trim($surname) === '') { // get this with A. B. C.
        $full_name = format_forename($fore);
    } elseif (mb_trim($fore) === '') {  // Get this with just Smith
        $full_name = format_surname($surname);
    } else {
        $full_name = format_surname($surname) . ", " . format_forename($fore);
    }
    $full_name = str_replace("..", ".", $full_name);  // Sometimes add period after period
    $full_name = str_replace(".", ". ", $full_name);  // Add spaces after all periods
    $full_name = str_replace(["   ", "  "], [" ", " "], $full_name); // Remove extra spaces
    if ($junior !== '') {
        $full_name .= $junior;
    }
    return mb_trim($full_name);
}

/**
 * Recognize only unambiguous, initial-based author lists. A comma may
 * separate authors (Smith J, Jones K) or surname and initials (Smith, J.).
 * Ambiguous prose and legacy inputs must still use the existing parser.
 *
 * @return list<string>|null Individual names, or null when not unambiguous.
 */
function split_explicit_initial_author_list(string $authors): ?array {
    $normalized = preg_replace('~\s*(?:\band\b|&)\s*~iu', ',', $authors);
    if ($normalized === null) {
        return null; // Invalid UTF-8: retain the existing best-effort fallback.
    }
    $parts = preg_split('~\s*[,;]\s*~u', mb_trim($normalized), -1, PREG_SPLIT_NO_EMPTY);
    if ($parts === false || count($parts) < 2) {
        return null;
    }
    $surname = '[\p{L}][\p{L}\p{M}\x{0027}\x{2019}-]*';
    $surnames = $surname . '(?:\s+' . $surname . '){0,2}';
    $initials = '(?:\p{Lu}\p{M}*\.?\s*){1,4}';
    $complete = '~\A(?:' . $surnames . '\s+' . $initials .
        '|(?:\p{Lu}\p{M}*\.?\s+){1,4}' . $surnames . ')\z~u';
    $name_only = '~\A' . $surnames . '\z~u';
    $initials_only = '~\A' . $initials . '\z~u';
    $names = [];
    $count = count($parts);
    for ($i = 0; $i < $count;) {
        if (preg_match($complete, $parts[$i]) === 1) {
            $names[] = $parts[$i];
            $i++;
        } elseif ($i + 1 < $count &&
            preg_match($name_only, $parts[$i]) === 1 &&
            preg_match($initials_only, $parts[$i + 1]) === 1
        ) {
            $names[] = $parts[$i] . ', ' . $parts[$i + 1];
            $i += 2;
        } else {
            return null;
        }
    }
    return count($names) >= 2 ? $names : null;
}

function format_multiple_authors(string $authors): string {
    $authors = html_entity_decode($authors, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, "UTF-8");

    $authors = safe_preg_replace('~\p{Zs}~u', ' ', $authors);
    $names = split_explicit_initial_author_list($authors);
    if ($names !== null) {
        $formatted_names = array_map('format_author', $names);
        foreach ($formatted_names as &$formatted_name) {
            // format_author() can discard the period on an explicit single-letter
            // forename ("Smith, J." or "J. Smith"). Restore it for this list only.
            if (preg_match('~(?:,\s*|\s)\p{Lu}\p{M}*$~u', $formatted_name) === 1) {
                $formatted_name .= '.';
            }
        }
        unset($formatted_name);
        return implode('; ', $formatted_names);
    }

    $return = [];
    ## Split the citation into an author by author account
    $normalized_authors = preg_replace(["~\band\b~iu", "~[\d\+\*]+~u"], ";", $authors); //Remove "and" and affiliation symbols
    if ($normalized_authors !== null) {
        $authors = $normalized_authors;
    }

    $authors = str_replace(["&nbsp;", "(", ")"], [" ", "", ""], $authors); //Remove spaces and weird punctuation
    $authors = str_replace([".,", "&", "  "], [";", ";", ";"], $authors); //Remove "and"
    if (preg_match("~[,;]$~", mb_trim($authors))) {
        $authors = mb_substr(mb_trim($authors), 0, mb_strlen(mb_trim($authors)) - 1); // remove trailing punctuation
    }

    $authors = mb_trim($authors);
    if ($authors === "") {
        return '';
    }

    $authors = explode(";", $authors);
    $savedChunk = '';
    $bits = [];
    if (isset($authors[1])) {
        foreach ($authors as $A) {
            if (mb_trim($A) !== "") {
                $return[] = format_author($A);
            }
        }
    } else {
        //Use commas as delimiters
        $chunks = explode(",", $authors[0]);
        foreach ($chunks as $chunk) {
            $chunk = mb_trim($chunk);
            if ($chunk === '') {
                continue; // Odd things with extra commas
            }
            $bits = explode(" ", $chunk);
            $bitts = [];
            foreach ($bits as $bit) {
                if ($bit) {
                    $bitts[] = $bit;
                }
            }
            $bits = $bitts;
            unset($bitts);
            if (isset($bits[1]) || $savedChunk) {
                $return[] = format_author($savedChunk . ($savedChunk ? ", " : '') . $chunk);
                $savedChunk = '';
            } else {
                $savedChunk = $chunk;// could be first author, or an author with no initials, or a surname with initials to follow.
            }
        }
    }
    if ($savedChunk && isset($bits[0])) {
        $return[] = $bits[0]; // A trailing single-word name is one more author; it must not replace the first one
    }
    $return = implode("; ", $return);
    $frags = explode(" ", $return);
    $return = [];
    foreach ($frags as $frag) {
        $return[] = is_initials($frag) ? format_initials($frag) : $frag;
    }
    return safe_preg_replace("~;$~", "", mb_trim(implode(" ", $return)));
}

function under_two_authors(string $text): bool {
    return !(mb_strpos($text, ';') !== false  //if there is a semicolon
            || mb_substr_count($text, ',') > 1  //if there is more than one comma
            || mb_substr_count($text, ',') < mb_substr_count(mb_trim($text), ' '));  //if the number of commas is less than the number of spaces in the shrunk string
}

/**
 * Assumes that there is more than one author to start with;
 * check this using under_two_authors()
 * @return array<string>
 */
function split_authors(string $str): array {
    if (mb_strpos($str, ';') !== false) {
        return explode(';', $str);
    }
    return explode(',', $str);
}

/** Detect JavaScript object serialization artifacts, not the ordinary word Object. */
function is_serialized_creator_placeholder(string $name): bool {
    $name = mb_trim(html_entity_decode($name, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8'));
    return preg_match('~\A(?:\[object\s+(?:object|undefined|null)\]|\[object|(?:object|undefined|null)\]|(?:object|undefined|null)\]\s*,?\s*\[object)\z~iu', $name) === 1;
}

/** Sometimes zotero lists the last name as "published" and puts the whole name in the first place or other silliness */
function is_bad_author(string $aut): bool {
    if ($aut === '|') {
        return true;
    }
    $aut = mb_strtolower($aut);
    if ($aut === 'published') {
        return true;
    }
    return false;
}
