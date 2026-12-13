<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/testBaseClass.php';

final class EditorGroupingTest extends testBaseClass {
    public function testDoiEditorsArePairedInSourceOrder(): void {
        $doi = '10.1007/978-1-349-56307-4_12';
        $template = $this->make_citation('{{cite book|last1=Khavandkar|first1=Ehsan|pages=213–231|doi=' . $doi . '}}');
        process_doi_json($template, $doi, [
            'DOI' => $doi, 'type' => 'book-chapter',
            'editor' => [
                ['family' => 'Shipton', 'given' => 'Helen'],
                ['family' => 'Budhwar', 'given' => 'Pawan'],
                ['family' => 'Sparrow', 'given' => 'Paul'],
                ['family' => 'Brown', 'given' => 'Alan'],
            ],
        ]);
        $this->assertSame(
            '{{cite book|last1=Khavandkar|first1=Ehsan|editor-last1=Shipton |editor-first1=Helen ' .
            '|editor-last2=Budhwar |editor-first2=Pawan |editor-last3=Sparrow |editor-first3=Paul ' .
            '|editor-last4=Brown |editor-first4=Alan |pages=213–231|doi=' . $doi . '}}',
            $template->parsed_text()
        );
    }

    public function testAtomicEditorImportHandlesGivenNamesFirst(): void {
        $template = $this->make_citation('{{cite book|title=Example}}');
        $this->assertTrue($template->add_editor_fields_atomically([
            'editor-first1' => 'Helen', 'editor-first2' => 'Pawan',
            'editor-last1' => 'Shipton', 'editor-last2' => 'Budhwar',
        ]));
        $this->assertSame(
            '{{cite book|editor-last1=Shipton |editor-first1=Helen |editor-last2=Budhwar |editor-first2=Pawan |title=Example}}',
            $template->parsed_text()
        );
    }

    public function testNumberingStylesAndAliases(): void {
        foreach (['editor#-last', 'editor-last#', 'editor#-surname', 'editor-surname#'] as $surname) {
            $given = str_replace(['last', 'surname'], ['first', 'given'], $surname);
            $last1 = str_replace('#', '1', $surname);
            $first1 = str_replace('#', '1', $given);
            $last2 = str_replace('#', '2', $surname);
            $first2 = str_replace('#', '2', $given);
            $template = $this->make_citation('{{cite book|title=Book}}');
            foreach ([$last1 => 'Shipton', $first1 => 'Helen', $last2 => 'Budhwar', $first2 => 'Pawan'] as $field => $value) {
                $this->assertTrue($template->set($field, $value));
            }
            $this->assertSame(
                '{{cite book|' . $last1 . '=Shipton |' . $first1 . '=Helen |' . $last2 . '=Budhwar |' . $first2 . '=Pawan |title=Book}}',
                $template->parsed_text()
            );
        }
    }

    public function testMixedAliasesAndSparseNumbersPreserveExistingFields(): void {
        $template = $this->make_citation('{{cite book|editor-surname=Shipton|editor-link=Helen Shipton|last=Author|title=Example}}');
        $template->set('editor10-first', 'Paul');
        $template->set('editor-last10', 'Sparrow');
        $template->set('editor2', 'Editorial Board');
        $template->set('editor1-given', 'Helen');
        $this->assertSame(
            '{{cite book|editor-surname=Shipton|editor1-given=Helen |editor-link=Helen Shipton' .
            '|editor2=Editorial Board |editor-last10=Sparrow |editor10-first=Paul |last=Author|title=Example}}',
            $template->parsed_text()
        );
    }

    public function testEditorLinksAndMasksFollowTheName(): void {
        $template = $this->make_citation('{{cite book|editor-last1=Shipton|editor-first1=Helen|editor2=Board|title=Example}}');
        foreach (['editor1-link' => 'Helen Shipton', 'editor-mask1' => '2'] as $field => $value) {
            $this->assertTrue($template->set($field, $value));
        }
        $this->assertSame(
            '{{cite book|editor-last1=Shipton|editor-first1=Helen|editor1-link=Helen Shipton ' .
            '|editor-mask1=2 |editor2=Board|title=Example}}',
            $template->parsed_text()
        );
    }

    public function testUpdatingAnExistingFieldDoesNotReorderTheCitation(): void {
        $template = $this->make_citation('{{cite book|editor-first1=H.|title=Example|editor-last1=Shipton}}');
        $this->assertTrue($template->set('editor-first1', 'Helen'));
        $this->assertSame('{{cite book|editor-first1=Helen|title=Example|editor-last1=Shipton}}', $template->parsed_text());
    }
}
