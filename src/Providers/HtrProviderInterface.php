<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Providers;

/**
 * Contract for swappable HTR & layout-analysis providers (Vision-LLMs or local Rust/Python).
 */
interface HtrProviderInterface
{
    public function id(): string;

    public function label(): string;

    public function isConfigured(): bool;

    /**
     * Analyze page layout archetype.
     *
     * @return array{layout_type:string, confidence:float, split_ratio:float, reasoning?:string}
     */
    public function analyzeLayout(string $imagePath, string $language, string $entryType): array;

    /**
     * Recognize blocks, lines, text, and structured entities on a page.
     *
     * @return array{
     *   blocks: array<int, array{
     *     side:string, column_index:int, sort_order:int, entry_type:string,
     *     x:float, y:float, w:float, h:float, text:string, confidence:float,
     *     lines: array<int, array{sort_order:int, x:float, y:float, w:float, h:float, text:string, confidence:float}>,
     *     entities: array<int, array{entity_type:string, role:string, value:string, normalized_value?:string, start_offset?:int, end_offset?:int}>
     *   }>
     * }
     */
    public function recognizePage(
        string $imagePath,
        string $language,
        string $entryType,
        string $layoutType,
        float $splitRatio = 0.5,
        array $examples = []
    ): array;
}
