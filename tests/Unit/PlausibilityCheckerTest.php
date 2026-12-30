<?php

declare(strict_types=1);

use Genea\ChurchBookHtr\Services\PlausibilityChecker;

return [
    'detects future OCR digit swap year' => static function (): void {
        $checker = new PlausibilityChecker();
        $issues = $checker->check('taufe', ['birth_date' => '12. Mai 2678'], '2678');
        $codes = array_column($issues, 'code');
        Assert::true(in_array('FUTURE_DATE', $codes, true));
    },

    'detects baptism before birth' => static function (): void {
        $checker = new PlausibilityChecker();
        $issues = $checker->check('taufe', [
            'birth_date' => '20. Jun 1679',
            'bapt_date'  => '10. Jun 1679',
        ], '1679');
        $codes = array_column($issues, 'code');
        Assert::true(in_array('BAPTISM_BEFORE_BIRTH', $codes, true));
    },

    'accepts valid baptism entry without issues' => static function (): void {
        $checker = new PlausibilityChecker();
        $issues = $checker->check('taufe', [
            'birth_date' => '18. Jun 1679',
            'bapt_date'  => '22. Jun 1679',
        ], '1679');
        Assert::same([], $issues);
    },
];
