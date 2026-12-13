# Citation Bot metadata fixes v7

## Reports

- The Indus script citation for DOI `10.11588/ejvs.1999.1.828` lost its existing
  `pages=1–67` when the DOI provider returned a German volume and issue
  description as the page field.
  [Replaced page range with extraneous data](https://en.wikipedia.org/wiki/User_talk:Citation_bot#Replaced_page_range_with_extraneous_data)
- A bare reference in Missouri River was converted to a book citation with
  the navigation label `Read` as its title. The reader URL was
  `https://www.nap.edu/read/10277/chapter/6#90`.
  [Bad title “Read”](https://en.wikipedia.org/wiki/User_talk:Citation_bot#Bad_title:_%22Read%22)

## Changes

- The page check examines a copy of incoming metadata before the bot can
  replace a page range that starts at 1. It decodes up to three layers of HTML
  entities, strips tags and removes page prefixes. This catches issue labels
  such as `pp. Bd. 5 Nr. 1 (1999)`, `Bd. 5 – Nr. S1` and `Band 5/1999`.
  Valid locators such as `NR12`, `BD12` and `P10:1–P10:42` still import.
- National Academies Press reader URLs are recognized on `nap.edu`,
  `nap.nationalacademies.org`, and `nationalacademies.org`, including their
  `www` forms, an explicit default HTTP or HTTPS port, and a trailing DNS
  dot. The reader path remains case-sensitive.
- Citoid checks both `title` and `bookTitle` against the requested and returned
  URLs before applying any fields. Validation shares the importer's handling
  of PDF and ProQuest labels, invisible edge characters and encoded pipes.
  Rejected responses leave the citation type, publisher and date unchanged.
- The template also checks titles and chapters against the citation URL and
  chapter URL aliases. This covers DOI imports and recognizes `[6] Read`
  after chapter-number removal. `[6] Reading the River` remains a valid chapter.
- The bare-reference marker preserves the source URL and fragment when a
  response is rejected. Valid book metadata and legitimate titles such as
  `Read` on unrelated sites continue through the usual import path.

## Apply and verify

This cumulative patch replaces v6. Apply it once to a clean checkout of
[`8631b64`](https://github.com/ms609/citation-bot/commit/8631b64dfdb99f1b3ed8cc974280484e43169782).

Run these commands from the repository root with PHP 8.4 and the Composer
dependencies installed.

```sh
git apply --check /path/to/citation-bot-metadata-fixes-v7.patch
git apply /path/to/citation-bot-metadata-fixes-v7.patch
php vendor/bin/phpunit --no-coverage tests/phpunit/reportedMetadataRegressionTest.php
composer run phplint
composer run phpcs
```

The regression tests exercise the negotiated DOI and Citoid importers with
synthetic responses. They check that invalid metadata preserves existing page
ranges and bare references, and that valid page ranges and titles are still
imported.
