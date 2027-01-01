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
        Assert::same('F', EntityExtractor::detectSex('obiit Anna, relicta vidua', 'beerdigung'));
        Assert::same('M', EntityExtractor::detectSex('defunctus Georg, edituus', 'beerdigung'));
    },

    'extract resolves eodem die, ejusd. and historical German months' => static function (): void {
        $ext = new EntityExtractor();
        $ents = $ext->extract('d 1. Febr. zu Bantzkau Maria Iden, getaufft eodem die.', 'taufe', '1684');
        $dates = [];
        foreach ($ents as $e) {
            if (($e['entity_type'] ?? '') === 'date') {
                $dates[$e['role']] = $e['normalized_value'] ?? '';
            }
        }
        Assert::same('1 FEB 1684', $dates['birth'] ?? '');
        Assert::same('1 FEB 1684', $dates['baptism'] ?? '');

        $rEj = EntityExtractor::normalizeDate('17. ejusd.', '1684', 'MAR');
        Assert::same('17 MAR 1684', $rEj['gedcom']);

        $rDe = EntityExtractor::normalizeDate('5. Hornung 1684', '', '');
        Assert::same('5 FEB 1684', $rDe['gedcom']);

        // Hyphenated line break + comma after day number
        $ents2 = $ext->extract("d 21 Aug. zu Bantzkau Jochim Christian Harbart, ge-\ntauft d 30, dito.", 'taufe', '1684');
        $dates2 = [];
        foreach ($ents2 as $e) {
            if (($e['entity_type'] ?? '') === 'date') {
                $dates2[$e['role']] = $e['normalized_value'] ?? '';
            }
        }
        Assert::same('21 AUG 1684', $dates2['birth'] ?? '');
        Assert::same('30 AUG 1684', $dates2['baptism'] ?? '');
    },
];
