<?php

declare(strict_types=1);

/** Return NFC UTF-8, or null rather than allowing invalid output to escape. */
function wiki_output_nfc(string $text): ?string {
    if (!mb_check_encoding($text, 'UTF-8') || !class_exists(Normalizer::class)) {
        return null;
    }
    $normalized = Normalizer::normalize($text, Normalizer::FORM_C);
    return is_string($normalized) ? $normalized : null;
}

/**
 * Normalize human-readable MediaWiki request parameters before signing or encoding.
 * Do not alter opaque tokens, continuation values, checksums, or other identifiers.
 * Edit text is handled separately by edit_safety_parameters() before hashing.
 *
 * @param array<string, string> $params
 * @return array<string, string>|null
 */
function wiki_nfc_request_parameters(array $params): ?array {
    foreach (['title', 'titles', 'page', 'cmtitle', 'ucuser', 'ususers', 'summary'] as $key) {
        if (!isset($params[$key])) {
            continue;
        }
        $normalized = wiki_output_nfc($params[$key]);
        if ($normalized === null) {
            return null;
        }
        $params[$key] = $normalized;
    }
    return $params;
}
