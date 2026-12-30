<?php

declare(strict_types=1);

use Genea\ChurchBookHtr\Services\CitationFormatter;

return [
    'findUncertainTokens extracts unique uncertain markers' => static function (): void {
        $tokens = CitationFormatter::findUncertainTokens('Hans [?] Sophir?, [?] ...');
        Assert::same(['[?]', 'Sophir?', '...'], $tokens);
    },

    'build formats citation, transcription and _TODO line' => static function (): void {
        $ctx = CitationFormatter::build(
            'taufe',
            "d. 18. Junij Peter [??]brecht\ngetauft d. 22. dito.",
            'KB Plate',
            'S1',
            [
                'book_page'  => '71',
                'year'       => '1679',
                'entry_no'   => '9',
                'quality'    => 'mäßig lesbar',
                'image_name' => '0069412-00023.jpg',
                'side'       => 'right',
            ]
        );

        Assert::same('@S1@', $ctx['sour_value']);
        Assert::same('Seite 71 / 1679 Nr. 9', $ctx['page_citation']);
        Assert::same('1679', $ctx['year']);
        Assert::true($ctx['todo_line'] !== null, 'Expected _TODO line for uncertain token');
        Assert::contains('[??]brecht', (string) $ctx['todo_line']);
        Assert::true(in_array('=== TRANSKRIPTION ===', $ctx['text_lines'], true));
    },
];
