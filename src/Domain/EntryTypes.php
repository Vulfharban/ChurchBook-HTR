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
            'gedcom_tag'  => 'CHR',
            'mvp_ready'   => true,
            'target_mode' => 'individual_or_family_child',
            'fields' => [
                ['key' => 'child',      'entity_type' => 'person',     'role' => 'child',      'label' => 'Täufling'],
                ['key' => 'birth_date', 'entity_type' => 'date',       'role' => 'birth',      'label' => 'Geburtsdatum'],
                ['key' => 'bapt_date',  'entity_type' => 'date',       'role' => 'baptism',    'label' => 'Taufdatum'],
                ['key' => 'father',     'entity_type' => 'person',     'role' => 'father',     'label' => 'Vater'],
                ['key' => 'mother',     'entity_type' => 'person',     'role' => 'mother',     'label' => 'Mutter'],
                ['key' => 'place',      'entity_type' => 'place',      'role' => 'event',      'label' => 'Ort'],
                ['key' => 'occupation', 'entity_type' => 'occupation', 'role' => 'father',     'label' => 'Beruf'],
                ['key' => 'godparents', 'entity_type' => 'godparent',  'role' => 'godparent',  'label' => 'Paten / Zeugen'],
            ],
        ],
        'allegata' => [
            'label'       => 'Allegata (Ehe-Beilagen)',
            'gedcom_tag'  => 'NOTE',
            'mvp_ready'   => false,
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
            'mvp_ready'   => false,
            'target_mode' => 'family',
            'fields' => [
                ['key' => 'groom',      'entity_type' => 'person',     'role' => 'groom',   'label' => 'Bräutigam'],
                ['key' => 'bride',      'entity_type' => 'person',     'role' => 'bride',   'label' => 'Braut'],
                ['key' => 'marr_date',  'entity_type' => 'date',       'role' => 'marriage','label' => 'Heiratsdatum'],
                ['key' => 'place',      'entity_type' => 'place',      'role' => 'event',   'label' => 'Ort'],
                ['key' => 'occupation', 'entity_type' => 'occupation', 'role' => 'groom',   'label' => 'Beruf'],
                ['key' => 'witnesses',  'entity_type' => 'witness',    'role' => 'witness', 'label' => 'Trauzeugen'],
            ],
        ],
        'beerdigung' => [
            'label'       => 'Beerdigung',
            'gedcom_tag'  => 'DEAT',
            'mvp_ready'   => false,
            'target_mode' => 'individual',
            'fields' => [
                ['key' => 'deceased',   'entity_type' => 'person',     'role' => 'deceased', 'label' => 'Verstorbene/r'],
                ['key' => 'death_date', 'entity_type' => 'date',       'role' => 'death',    'label' => 'Sterbedatum'],
                ['key' => 'bur_date',   'entity_type' => 'date',       'role' => 'burial',   'label' => 'Beerdigungsdatum'],
                ['key' => 'place',      'entity_type' => 'place',      'role' => 'event',    'label' => 'Ort'],
                ['key' => 'occupation', 'entity_type' => 'occupation', 'role' => 'deceased', 'label' => 'Beruf / Stand'],
            ],
        ],
        'konfirmation' => [
            'label'       => 'Konfirmation',
            'gedcom_tag'  => 'CONF',
            'mvp_ready'   => false,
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
