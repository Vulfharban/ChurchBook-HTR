<?php

declare(strict_types=1);

use Genea\ChurchBookHtr\Services\EntityExtractor;

return [
    'normalizeDate handles German month and historical ij/ÿ' => static function (): void {
        $r1 = EntityExtractor::normalizeDate('18. Junij', '1679', '');
        Assert::same('18 JUN 1679', $r1['gedcom']);

        $r2 = EntityExtractor::normalizeDate('29. dito', '1679', 'JUN');
        Assert::same('29 JUN 1679', $r2['gedcom']);

        $r3 = EntityExtractor::normalizeDate('4. Maÿ 1681', '', '');
        Assert::same('4 MAY 1681', $r3['gedcom']);
    },

    'applyYearRollover rolls DEC birth to JAN baptism' => static function (): void {
        $rolled = EntityExtractor::applyYearRollover('DEC', '1679', '2. Jan.', 'JAN', '1679');
        Assert::same('1680', $rolled);

        $unchanged = EntityExtractor::applyYearRollover('JUN', '1679', '22. dito', 'JUN', '1679');
        Assert::same('1679', $unchanged);
    },

    'extract returns birth and baptism dates for taufe entry' => static function (): void {
        $ext = new EntityExtractor();
        $ents = $ext->extract('d. 18. Junij zu Bantzkau Peter Albrecht, getauft d. 22. dito.', 'taufe', '1679');
        $roles = array_map(static fn(array $e): string => (string) ($e['role'] ?? ''), $ents);
        Assert::true(in_array('birth', $roles, true) || in_array('baptism', $roles, true), 'Expected date role in extracted entities');
    },

    'extract recognizes get: with colon and resolves dito baptism date' => static function (): void {
        $ext = new EntityExtractor();
        $ents = $ext->extract('d 6. Juli zu Plate Joham Mißfeldt, get: d 11. dito.', 'taufe', '1683');
        $dates = [];
        foreach ($ents as $e) {
            if (($e['entity_type'] ?? '') === 'date') {
                $dates[$e['role']] = $e['normalized_value'] ?? '';
            }
        }
        Assert::same('6 JUL 1683', $dates['birth'] ?? '');
        Assert::same('11 JUL 1683', $dates['baptism'] ?? '');
    },

    'detectSex identifies German and Latin kinship/occupation terms safely' => static function (): void {
        // Baptism: child keywords win; godparent/parent descriptors do NOT leak into child sex
        Assert::same('F', EntityExtractor::detectSex('ein Töchterlein des Pächters Peter Müller', 'taufe'));
        Assert::same('M', EntityExtractor::detectSex('Sohn der Gretjen Meiers, Tochter des Hans', 'taufe'));
        Assert::same('F', EntityExtractor::detectSex('Enkelin des Kolonisten Hans Schmidt', 'taufe'));
        Assert::same('M', EntityExtractor::detectSex('Enkel des Kolonisten Hans Schmidt', 'taufe'));
        Assert::same('', EntityExtractor::detectSex('d. 12. Mai ein Kind zu Plate, Paten: Hans, Sohn des Müllers', 'taufe'));
        Assert::same('', EntityExtractor::detectSex('d 6. Juli zu Plate Joham Mißfeldt, get: d 11. dito.', 'taufe'));

        // Non-baptism single-person entries: titles & occupations apply too
        Assert::same('F', EntityExtractor::detectSex('gestorben Frau Anna, Pächterin zu Plate', 'beerdigung'));
        Assert::same('M', EntityExtractor::detectSex('begraben Herr Johann, Kolonist aus Banzkow', 'beerdigung'));
    },
];
