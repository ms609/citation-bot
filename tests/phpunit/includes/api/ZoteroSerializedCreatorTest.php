<?php
declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/testBaseClass.php';

final class ZoteroSerializedCreatorTest extends testBaseClass {
    public function testPlaceholderRecognition(): void {
        foreach (['[object Object]', '[Object Object]', '[object', 'Object]', 'Object], [Object',
                  '[object Undefined]', '[object Null]', '&#91;object Object&#93;', ' [OBJECT OBJECT] '] as $bad) {
            $this->assertTrue(is_serialized_creator_placeholder($bad), $bad);
        }
        foreach (['Object', 'Robert Object', 'Object Research Group', 'Object-oriented research', ''] as $good) {
            $this->assertFalse(is_serialized_creator_placeholder($good), $good);
        }
    }

    public function testMalformedAuthorEntriesDoNotConsumeSlots(): void {
        $url = 'https://example.test/article';
        $citation = $this->make_citation('{{cite web|url=' . $url . '}}');
        Zotero::process_zotero_response(json_encode([[
            'itemType' => 'webpage', 'title' => 'Example article', 'author' => [
                ['[object', 'Object]'], ['Jane', 'Smith'], ['', '[object Object]'], ['John', 'Jones'],
            ],
        ]], JSON_THROW_ON_ERROR), $citation, $url, 0, false, true, true);
        $this->assertSame('Smith', $citation->get('last1'));
        $this->assertSame('Jones', $citation->get('last2'));
        $this->assertSame('', $citation->get('last3'));
        $this->assertSame('Example article', $citation->get('title'));
    }

    public function testBadStructuredCreatorsDoNotConsumeSlots(): void {
        $url = 'https://example.test/article';
        $citation = $this->make_citation('{{cite journal|url=' . $url . '}}');
        Zotero::process_zotero_response(json_encode([[
            'itemType' => 'journalArticle', 'title' => 'Example article', 'creators' => [
                ['creatorType' => 'author', 'firstName' => '[object', 'lastName' => 'Object]'],
                ['creatorType' => 'editor', 'name' => '[object Object]'],
                ['creatorType' => 'translator', 'name' => '[object Object]'],
                ['creatorType' => 'author', 'firstName' => 'Jane', 'lastName' => 'Smith'],
            ],
        ]], JSON_THROW_ON_ERROR), $citation, $url, 0, false, true, true);
        $this->assertSame('Smith', $citation->get('last1'));
        $this->assertSame('', $citation->get('editor1'));
        $this->assertSame('', $citation->get('translator1'));
        $this->assertSame('Example article', $citation->get('title'));
    }

    public function testExistingArtifactsAndLegitimateNames(): void {
        $citation = $this->make_citation('{{cite web|author=Object], [Object|editor=Robert Object|title=Example}}');
        $citation->tidy_parameter('author');
        $this->assertSame('', $citation->get('author'));
        $this->assertSame('Robert Object', $citation->get('editor'));
        $citation->tidy_parameter('author');
        $this->assertSame('', $citation->get('author'));
    }

    public function testDirectNameValidationRejectsPlaceholder(): void {
        $citation = $this->make_citation('{{cite journal|title=Example}}');
        $citation->validate_and_add('author1', 'Object]', '[object', '', true);
        $this->assertSame('', $citation->get('author1'));
        $this->assertSame('', $citation->get('last1'));
    }
}
