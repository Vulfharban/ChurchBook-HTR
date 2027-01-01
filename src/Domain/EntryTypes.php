<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Domain;

/**
 * Supported church book entry types and their structured entity schemas.
 * MVP focus: 'taufe' is fully implemented end-to-end; all others are modeled cleanly.
 */
final class EntryTypes
{
    public const ALL = [
        'taufe' => [
            'label'       => 'Taufe',
            'gedcom_tag'  => 'BAPM',
            'mvp_ready'   => true,
            'target_mode' => 'individual_or_family_child',
            'fields' => [
                ['key' => 'child',      'entity_type' => 'person',     'role' => 'child',      'label' => 'Täufling'],
                ['key' => 'sex',        'entity_type' => 'sex',        'role' => 'child',      'label' => 'Geschlecht *', 'required' => true],
                ['key' => 'birth_date', 'entity_type' => 'date',       'role' => 'birth',      'label' => 'Geburtsdatum'],
                ['key' => 'bapt_date',  'entity_type' => 'date',       'role' => 'baptism',    'label' => 'Taufdatum'],
                ['key' => 'father',     'entity_type' => 'person',     'role' => 'father',     'label' => 'Vater'],
                ['key' => 'mother',     'entity_type' => 'person',     'role' => 'mother',     'label' => 'Mutter'],
                ['key' => 'place',      'entity_type' => 'place',      'role' => 'event',      'label' => 'Geburtsort'],
                ['key' => 'bapt_place', 'entity_type' => 'place',      'role' => 'baptism',    'label' => 'Taufort (bleibt gemerkt)'],
                ['key' => 'occupation', 'entity_type' => 'occupation', 'role' => 'father',     'label' => 'Beruf'],
                ['key' => 'godparents', 'entity_type' => 'godparent',  'role' => 'godparent',  'label' => 'Paten / Zeugen'],
            ],
        ],
        'allegata' => [
            'label'       => 'Allegata (Ehe-Beilagen)',
            'gedcom_tag'  => 'NOTE',
            'mvp_ready'   => true,
            'target_mode' => 'family_note',
            'fields' => [
                ['key' => 'groom',     'entity_type' => 'person', 'role' => 'groom',    'label' => 'Bräutigam'],
                ['key' => 'bride',     'entity_type' => 'person', 'role' => 'bride',    'label' => 'Braut'],
                ['key' => 'date',      'entity_type' => 'date',   'role' => 'document', 'label' => 'Datum'],
                ['key' => 'place',     'entity_type' => 'place',  'role' => 'event',    'label' => 'Ort'],
                ['key' => 'witnesses', 'entity_type' => 'witness','role' => 'witness',  'label' => 'Zeugen'],
            ],
        ],
        'heirat' => [
            'label'       => 'Heirat',
            'gedcom_tag'  => 'MARR',
            'mvp_ready'   => true,
            'target_mode' => 'family',
            'fields' => [
                ['key' => 'groom',         'entity_type' => 'person',     'role' => 'groom',         'label' => 'Bräutigam'],
                ['key' => 'groom_birth',   'entity_type' => 'date',       'role' => 'groom_birth',   'label' => 'Geburt / Ort Bräutigam (optional)'],
                ['key' => 'groom_parents', 'entity_type' => 'person',     'role' => 'groom_parents', 'label' => 'Eltern Bräutigam (Herkunft/Alter/Datum)'],
                ['key' => 'bride',         'entity_type' => 'person',     'role' => 'bride',         'label' => 'Braut'],
                ['key' => 'bride_birth',   'entity_type' => 'date',       'role' => 'bride_birth',   'label' => 'Geburt / Ort Braut (optional)'],
                ['key' => 'bride_parents', 'entity_type' => 'person',     'role' => 'bride_parents', 'label' => 'Eltern Braut (Herkunft/Alter/Datum)'],
                ['key' => 'marr_date',     'entity_type' => 'date',       'role' => 'marriage',      'label' => 'Heiratsdatum'],
                ['key' => 'place',         'entity_type' => 'place',      'role' => 'event',         'label' => 'Heiratsort'],
                ['key' => 'occupation',    'entity_type' => 'occupation', 'role' => 'groom',         'label' => 'Beruf / Stand'],
                ['key' => 'witnesses',     'entity_type' => 'witness',    'role' => 'witness',       'label' => 'Trauzeugen (Alter, Beruf, Herkunft)'],
            ],
        ],
        'beerdigung' => [
            'label'       => 'Beerdigung',
            'gedcom_tag'  => 'DEAT',
            'mvp_ready'   => true,
            'target_mode' => 'individual',
            'fields' => [
                ['key' => 'deceased',   'entity_type' => 'person',     'role' => 'deceased', 'label' => 'Verstorbene/r'],
                ['key' => 'age',        'entity_type' => 'age',        'role' => 'deceased', 'label' => 'Alter (z. B. 88 Jahre → CAL)'],
                ['key' => 'death_date', 'entity_type' => 'date',       'role' => 'death',    'label' => 'Sterbedatum'],
                ['key' => 'bur_date',   'entity_type' => 'date',       'role' => 'burial',   'label' => 'Beerdigungsdatum'],
                ['key' => 'place',      'entity_type' => 'place',      'role' => 'event',    'label' => 'Sterbe-/Beerdigungsort'],
                ['key' => 'origin',     'entity_type' => 'place',      'role' => 'origin',   'label' => 'Herkunft / Geburtsort (optional)'],
                ['key' => 'occupation', 'entity_type' => 'occupation', 'role' => 'deceased', 'label' => 'Beruf / Stand'],
                ['key' => 'parents',    'entity_type' => 'person',     'role' => 'parents',  'label' => 'Eltern mit Herkunft (optional)'],
                ['key' => 'spouse',     'entity_type' => 'person',     'role' => 'spouse',   'label' => 'Ehepartner / Witwe(r) (optional)'],
                ['key' => 'witnesses',  'entity_type' => 'witness',    'role' => 'witness',  'label' => 'Zeugen (Alter, Beruf, Herkunft)'],
            ],
        ],
        'konfirmation' => [
            'label'       => 'Konfirmation',
            'gedcom_tag'  => 'CONF',
            'mvp_ready'   => true,
            'target_mode' => 'individual',
            'fields' => [
                ['key' => 'confirmand', 'entity_type' => 'person', 'role' => 'confirmand',   'label' => 'Konfirmand/in'],
                ['key' => 'conf_date',  'entity_type' => 'date',   'role' => 'confirmation', 'label' => 'Konfirmationsdatum'],
                ['key' => 'father',     'entity_type' => 'person', 'role' => 'father',       'label' => 'Vater'],
                ['key' => 'place',      'entity_type' => 'place',  'role' => 'event',        'label' => 'Ort'],
            ],
        ],
    ];

    /**
     * Only these 3 entity types are highlighted inline in the editor text.
     * All other recognized types (place, occupation, godparent, witness) are stored & shown as structured fields.
     */
    public const HIGHLIGHT_TYPES = ['person', 'date', 'entry_type'];

    public static function isValid(string $code): bool
    {
        return array_key_exists($code, self::ALL);
    }

    public static function label(string $code): string
    {
        return self::ALL[$code]['label'] ?? $code;
    }

    /**
     * @return array<int, array<string, string>>
     */
    public static function fieldsFor(string $code): array
    {
        return self::ALL[$code]['fields'] ?? [];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $out = [];
        foreach (self::ALL as $code => $meta) {
            $out[$code] = $meta['label'] . ($meta['mvp_ready'] ? '' : ' (geplant)');
        }
        return $out;
    }
}
