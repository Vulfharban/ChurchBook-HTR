<?php

declare(strict_types=1);

use Genea\ChurchBookHtr\Services\TextMerge;

return [
    'isUncertainToken detects standard placeholders' => static function (): void {
        Assert::true(TextMerge::isUncertainToken('[?]'));
        Assert::true(TextMerge::isUncertainToken('[??]'));
        Assert::true(TextMerge::isUncertainToken('...'));
        Assert::true(TextMerge::isUncertainToken('Sophir?'));
        Assert::true(TextMerge::isUncertainToken('M[??]ler'));
        Assert::false(TextMerge::isUncertainToken('Peter'));
        Assert::false(TextMerge::isUncertainToken('Albrecht,'));
    },

    'mergeUncertainWords keeps confirmed user words untouched' => static function (): void {
        $user = 'd. 18. Junij Peter Sophir?, getauft';
        $ai   = 'd. 18. Junij Paul Sophia, getauft';
        $res = TextMerge::mergeUncertainWords($user, $ai);

        Assert::same('d. 18. Junij Peter Sophia, getauft', $res['merged']);
        Assert::same(1, count($res['replaced']));
        Assert::same('Sophir?,', $res['replaced'][0]['from']);
        Assert::same('Sophia,', $res['replaced'][0]['to']);
    },

    'mergeUncertainWords leaves text unchanged when nothing uncertain' => static function (): void {
        $user = 'Peter Albrecht, getauft';
        $ai   = 'Paul Müller, getauft';
        $res = TextMerge::mergeUncertainWords($user, $ai);
        Assert::same($user, $res['merged']);
        Assert::same(0, count($res['replaced']));
    },
];
