<?php

declare(strict_types=1);

use Genea\ChurchBookHtr\Services\BaptismImporter;

return [
    'normalizeSex maps German, English and Latin codes to GEDCOM SEX' => static function (): void {
        Assert::same('M', BaptismImporter::normalizeSex('m'));
        Assert::same('M', BaptismImporter::normalizeSex('Männlich'));
        Assert::same('M', BaptismImporter::normalizeSex('Sohn'));
        Assert::same('M', BaptismImporter::normalizeSex('filius'));
        Assert::same('F', BaptismImporter::normalizeSex('w'));
        Assert::same('F', BaptismImporter::normalizeSex('F'));
        Assert::same('F', BaptismImporter::normalizeSex('weiblich'));
        Assert::same('F', BaptismImporter::normalizeSex('Tochter'));
        Assert::same('F', BaptismImporter::normalizeSex('filia'));
        Assert::same('U', BaptismImporter::normalizeSex('unbekannt'));
        Assert::same('', BaptismImporter::normalizeSex(''));
        Assert::same('', BaptismImporter::normalizeSex('invalid'));
    },
];
