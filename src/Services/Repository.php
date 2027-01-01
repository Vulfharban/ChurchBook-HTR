<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Services;

use Illuminate\Database\Capsule\Manager as DB;

/**
 * Data access layer for all htr_* tables.
 */
final class Repository
{
    /** @return array<int, object> */
    public function listProjects(): array
    {
        return DB::table('htr_projects')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    public function getProject(int $id): ?object
    {
        return DB::table('htr_projects')->where('id', $id)->first();
    }

    public function createProject(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $srcXref = strtoupper(trim((string) ($data['source_xref'] ?? ''), " @\t\n\r"));
        return (int) DB::table('htr_projects')->insertGetId([
            'name'               => trim((string) ($data['name'] ?? '')),
            'tree_name'          => trim((string) ($data['tree_name'] ?? '')),
            'source_xref'        => $srcXref !== '' ? $srcXref : null,
            'default_language'   => (string) ($data['default_language'] ?? 'de_kurrent'),
            'default_entry_type' => (string) ($data['default_entry_type'] ?? 'taufe'),
            'default_layout'     => (string) ($data['default_layout'] ?? 'auto'),
            'description'        => isset($data['description']) ? trim((string) $data['description']) : null,
            'created_at'         => $now,
            'updated_at'         => $now,
        ]);
    }

    public function updateProjectSource(int $id, string $sourceXref): void
    {
        $clean = strtoupper(trim($sourceXref, " @\t\n\r"));
        DB::table('htr_projects')->where('id', $id)->update([
            'source_xref' => $clean !== '' ? $clean : null,
            'updated_at'  => date('Y-m-d H:i:s'),
        ]);
    }

    public function deleteProject(int $id): void
    {
        DB::table('htr_projects')->where('id', $id)->delete();
    }

    public function countPagesForProject(int $projectId): int
    {
        return (int) DB::table('htr_pages')->where('project_id', $projectId)->count();
    }

    /** @return array<int, object> */
    public function listPages(int $projectId): array
    {
        return DB::table('htr_pages')
            ->where('project_id', $projectId)
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    public function getPage(int $id): ?object
    {
        return DB::table('htr_pages')->where('id', $id)->first();
    }

    public function createPage(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        return (int) DB::table('htr_pages')->insertGetId([
            'project_id'        => (int) $data['project_id'],
            'filename'          => (string) $data['filename'],
            'storage_path'      => (string) $data['storage_path'],
            'width'             => (int) ($data['width'] ?? 0),
            'height'            => (int) ($data['height'] ?? 0),
            'language'          => (string) ($data['language'] ?? 'de_kurrent'),
            'entry_type'        => (string) ($data['entry_type'] ?? 'taufe'),
            'layout_type'       => (string) ($data['layout_type'] ?? 'single'),
            'layout_confidence' => (float) ($data['layout_confidence'] ?? 0.0),
            'layout_confirmed'  => (bool) ($data['layout_confirmed'] ?? false),
            'split_ratio'       => (float) ($data['split_ratio'] ?? 0.5),
            'status'            => (string) ($data['status'] ?? 'layout_pending'),
            'provider_used'     => $data['provider_used'] ?? null,
            'error_message'     => $data['error_message'] ?? null,
            'created_at'        => $now,
            'updated_at'        => $now,
        ]);
    }

    public function updatePage(int $id, array $data): void
    {
        $data['updated_at'] = date('Y-m-d H:i:s');
        DB::table('htr_pages')->where('id', $id)->update($data);
    }

    public function deletePage(int $id): void
    {
        DB::table('htr_pages')->where('id', $id)->delete();
    }

    /** @return array<int, object> */
    public function listBlocks(int $pageId): array
    {
        // Order: left -> right -> full/unassigned (always at the very end, never alphabetically before 'left'!)
        return DB::table('htr_blocks')
            ->where('page_id', $pageId)
            ->orderByRaw("CASE side WHEN 'left' THEN 0 WHEN 'right' THEN 1 ELSE 2 END")
            ->orderBy('column_index')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /** @return array<int, object> */
    public function listLines(int $blockId): array
    {
        return DB::table('htr_lines')
            ->where('block_id', $blockId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /** @return array<int, object> */
    public function listEntities(int $blockId): array
    {
        return DB::table('htr_entities')
            ->where('block_id', $blockId)
            ->orderBy('entity_type')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /** @return array<int, object> */
    public function listImports(int $blockId): array
    {
        return DB::table('htr_imports')
            ->where('block_id', $blockId)
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    /**
     * Fetches up to $limit clean, manually verified blocks from the same project & entry type
     * to guide Vision-LLM prompts (few-shot style/vocabulary adaptation without retraining).
     *
     * @return array<int, array{text:string, entities:array<int, array{entity_type:string, role:string, value:string}>}>
     */
    public function listFewShotExamples(int $projectId, string $entryType, int $excludeBlockId = 0, int $limit = 3): array
    {
        $rows = DB::table('htr_blocks')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId)
            ->where('htr_blocks.entry_type', $entryType)
            ->whereIn('htr_blocks.status', ['imported', 'edited'])
            ->where('htr_blocks.id', '!=', $excludeBlockId)
            ->orderByDesc('htr_blocks.updated_at')
            ->limit(max(1, $limit) * 4)
            ->select(['htr_blocks.id', 'htr_blocks.status', 'htr_blocks.corrected_text'])
            ->get()
            ->all();

        usort($rows, static function (object $a, object $b): int {
            $pa = (string) ($a->status ?? '') === 'imported' ? 0 : 1;
            $pb = (string) ($b->status ?? '') === 'imported' ? 0 : 1;
            return $pa <=> $pb;
        });

        $examples = [];
        foreach ($rows as $row) {
            $txt = trim((string) ($row->corrected_text ?? ''));
            if ($txt === '' || str_contains($txt, '[?]') || str_contains($txt, '[??]') || str_contains($txt, '...')) {
                continue;
            }
            $ents = [];
            foreach ($this->listEntities((int) $row->id) as $e) {
                $ents[] = [
                    'entity_type' => (string) $e->entity_type,
                    'role'        => (string) $e->role,
                    'value'       => (string) $e->value,
                ];
            }
            $examples[] = [
                'text'     => mb_substr($txt, 0, 500),
                'entities' => $ents,
            ];
            if (count($examples) >= $limit) {
                break;
            }
        }
        return $examples;
    }

    public function saveRecognizedBlocks(int $pageId, array $blocks): void
    {
        DB::table('htr_blocks')->where('page_id', $pageId)->delete();
        $now = date('Y-m-d H:i:s');
        foreach ($blocks as $i => $b) {
            $blockId = (int) DB::table('htr_blocks')->insertGetId([
                'page_id'        => $pageId,
                'side'           => (string) ($b['side'] ?? 'full'),
                'column_index'   => (int) ($b['column_index'] ?? 0),
                'sort_order'     => (int) ($b['sort_order'] ?? $i),
                'entry_type'     => (string) ($b['entry_type'] ?? 'taufe'),
                'x'              => (float) ($b['x'] ?? 0.0),
                'y'              => (float) ($b['y'] ?? 0.0),
                'w'              => (float) ($b['w'] ?? 1.0),
                'h'              => (float) ($b['h'] ?? 0.25),
                'raw_text'       => (string) ($b['text'] ?? ''),
                'corrected_text' => (string) ($b['text'] ?? ''),
                'status'         => 'detected',
                'confidence'     => (float) ($b['confidence'] ?? 0.0),
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);

            foreach (($b['lines'] ?? []) as $li => $line) {
                DB::table('htr_lines')->insert([
                    'block_id'      => $blockId,
                    'sort_order'    => (int) ($line['sort_order'] ?? $li),
                    'x'             => (float) ($line['x'] ?? ($b['x'] ?? 0.0)),
                    'y'             => (float) ($line['y'] ?? ($b['y'] ?? 0.0)),
                    'w'             => (float) ($line['w'] ?? ($b['w'] ?? 1.0)),
                    'h'             => (float) ($line['h'] ?? 0.04),
                    'baseline_json' => isset($line['baseline']) ? json_encode($line['baseline']) : null,
                    'text'          => (string) ($line['text'] ?? ''),
                    'confidence'    => (float) ($line['confidence'] ?? 0.0),
                ]);
            }

            foreach (($b['entities'] ?? []) as $ent) {
                if (empty($ent['value'])) {
                    continue;
                }
                DB::table('htr_entities')->insert([
                    'block_id'         => $blockId,
                    'entity_type'      => (string) ($ent['entity_type'] ?? 'note'),
                    'role'             => (string) ($ent['role'] ?? ''),
                    'value'            => mb_substr((string) $ent['value'], 0, 500),
                    'normalized_value' => isset($ent['normalized_value']) ? mb_substr((string) $ent['normalized_value'], 0, 255) : null,
                    'start_offset'     => isset($ent['start_offset']) ? (int) $ent['start_offset'] : null,
                    'end_offset'       => isset($ent['end_offset']) ? (int) $ent['end_offset'] : null,
                ]);
            }
        }
    }

    public function getBlock(int $blockId): ?object
    {
        return DB::table('htr_blocks')->where('id', $blockId)->first();
    }

    public function createBlock(int $pageId, array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $maxOrder = (int) DB::table('htr_blocks')->where('page_id', $pageId)->max('sort_order');
        return (int) DB::table('htr_blocks')->insertGetId([
            'page_id'        => $pageId,
            'side'           => (string) ($data['side'] ?? 'full'),
            'column_index'   => (int) ($data['column_index'] ?? 0),
            'sort_order'     => (int) ($data['sort_order'] ?? ($maxOrder + 1)),
            'entry_type'     => (string) ($data['entry_type'] ?? 'taufe'),
            'x'              => max(0.0, min(1.0, (float) ($data['x'] ?? 0.05))),
            'y'              => max(0.0, min(1.0, (float) ($data['y'] ?? 0.05))),
            'w'              => max(0.02, min(1.0, (float) ($data['w'] ?? 0.40))),
            'h'              => max(0.02, min(1.0, (float) ($data['h'] ?? 0.15))),
            'raw_text'       => (string) ($data['text'] ?? ''),
            'corrected_text' => (string) ($data['text'] ?? ''),
            'status'         => 'edited',
            'confidence'     => 1.0,
            'created_at'     => $now,
            'updated_at'     => $now,
        ]);
    }

    public function deleteBlock(int $blockId): void
    {
        DB::table('htr_blocks')->where('id', $blockId)->delete();
    }

    public function updateBlockGeometryAndText(int $blockId, array $data): void
    {
        $update = ['updated_at' => date('Y-m-d H:i:s')];
        foreach (['side', 'column_index', 'sort_order', 'entry_type', 'x', 'y', 'w', 'h', 'corrected_text', 'status'] as $k) {
            if (array_key_exists($k, $data) && $data[$k] !== null) {
                $update[$k] = $data[$k];
            }
        }
        DB::table('htr_blocks')->where('id', $blockId)->update($update);
    }

    public function replaceBlockLines(int $blockId, array $lines): void
    {
        if ($this->getBlock($blockId) === null) {
            return;
        }
        DB::table('htr_lines')->where('block_id', $blockId)->delete();
        foreach (array_values($lines) as $idx => $ln) {
            if (!is_array($ln)) {
                continue;
            }
            DB::table('htr_lines')->insert([
                'block_id'      => $blockId,
                'sort_order'    => $idx,
                'x'             => max(0.0, min(1.0, (float) ($ln['x'] ?? 0.0))),
                'y'             => max(0.0, min(1.0, (float) ($ln['y'] ?? 0.0))),
                'w'             => max(0.01, min(1.0, (float) ($ln['w'] ?? 0.5))),
                'h'             => max(0.01, min(1.0, (float) ($ln['h'] ?? 0.03))),
                'baseline_json' => isset($ln['baseline']) ? json_encode($ln['baseline']) : null,
                'text'          => (string) ($ln['text'] ?? ''),
                'confidence'    => max(0.0, min(1.0, (float) ($ln['confidence'] ?? 1.0))),
            ]);
        }
    }

    public function updateBlockRecognition(int $blockId, string $text, float $confidence, array $lines, array $entities, bool $keepCorrected = false): void
    {
        $existing = $this->getBlock($blockId);
        if ($existing === null) {
            return;
        }
        $hasManual = $keepCorrected && trim((string) ($existing->corrected_text ?? '')) !== '';

        $update = [
            'raw_text'   => $text,
            'confidence' => max(0.0, min(1.0, $confidence)),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        if (!$hasManual) {
            $update['corrected_text'] = $text;
            $update['status']         = 'detected';
        }
        DB::table('htr_blocks')->where('id', $blockId)->update($update);
        if (!$hasManual) {
            $this->replaceBlockLines($blockId, $lines);
            $this->replaceBlockEntities($blockId, $entities);
        } elseif ($existing !== null && $this->listLines($blockId) === [] && $lines !== []) {
            $this->replaceBlockLines($blockId, $lines);
        }
    }

    public function replaceBlockEntities(int $blockId, array $entities): void
    {
        if ($this->getBlock($blockId) === null) {
            return;
        }
        DB::table('htr_entities')->where('block_id', $blockId)->delete();
        foreach ($entities as $ent) {
            if (empty(trim((string) ($ent['value'] ?? '')))) {
                continue;
            }
            DB::table('htr_entities')->insert([
                'block_id'         => $blockId,
                'entity_type'      => (string) ($ent['entity_type'] ?? 'note'),
                'role'             => (string) ($ent['role'] ?? ''),
                'value'            => mb_substr(trim((string) $ent['value']), 0, 500),
                'normalized_value' => isset($ent['normalized_value']) ? mb_substr((string) $ent['normalized_value'], 0, 255) : null,
                'start_offset'     => isset($ent['start_offset']) ? (int) $ent['start_offset'] : null,
                'end_offset'       => isset($ent['end_offset']) ? (int) $ent['end_offset'] : null,
            ]);
        }
    }

    public function recordImport(
        int $blockId,
        string $targetType,
        string $xref,
        string $action,
        ?int $userId = null,
        ?string $userName = null
    ): void {
        $row = [
            'block_id'    => $blockId,
            'target_type' => $targetType,
            'xref'        => $xref,
            'action'      => $action,
            'imported_at' => date('Y-m-d H:i:s'),
        ];
        if (DB::schema()->hasColumn('htr_imports', 'user_id')) {
            $row['user_id'] = $userId;
            $row['user_name'] = $userName !== null ? mb_substr(trim($userName), 0, 120) : null;
        }
        DB::table('htr_imports')->insert($row);
        DB::table('htr_blocks')->where('id', $blockId)->update([
            'status'     => 'imported',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Aggregated import counts per user for a project (single SQL GROUP BY JOIN query).
     *
     * @return array<int, object>
     */
    public function listImportStatsForProject(int $projectId, ?string $since = null): array
    {
        if (!DB::schema()->hasColumn('htr_imports', 'user_id')) {
            return [];
        }
        $q = DB::table('htr_imports')
            ->join('htr_blocks', 'htr_blocks.id', '=', 'htr_imports.block_id')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId)
            ->whereNotNull('htr_imports.user_id');
        if ($since !== null && $since !== '') {
            $q->where('htr_imports.imported_at', '>=', $since);
        }
        return $q
            ->groupBy('htr_imports.user_id', 'htr_imports.user_name', 'htr_imports.action')
            ->select([
                'htr_imports.user_id',
                'htr_imports.user_name',
                'htr_imports.action',
                DB::raw('COUNT(*) AS cnt'),
            ])
            ->get()
            ->all();
    }

    /**
     * Recent import activity feed for a project (no schema migration required).
     *
     * @return array<int, object>
     */
    public function listRecentActivityForProject(int $projectId, int $limit = 25, ?string $since = null, ?int $userId = null): array
    {
        $hasUser = DB::schema()->hasColumn('htr_imports', 'user_id');
        $q = DB::table('htr_imports')
            ->join('htr_blocks', 'htr_blocks.id', '=', 'htr_imports.block_id')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId);
        if ($since !== null && $since !== '') {
            $q->where('htr_imports.imported_at', '>=', $since);
        }
        if ($hasUser && $userId !== null && $userId > 0) {
            $q->where('htr_imports.user_id', $userId);
        }
        $cols = [
            'htr_imports.id',
            'htr_imports.block_id',
            'htr_imports.target_type',
            'htr_imports.xref',
            'htr_imports.action',
            'htr_imports.imported_at',
            'htr_blocks.page_id',
            'htr_blocks.sort_order',
            'htr_blocks.side',
            'htr_pages.filename',
        ];
        if ($hasUser) {
            $cols[] = 'htr_imports.user_id';
            $cols[] = 'htr_imports.user_name';
        }
        return $q
            ->orderByDesc('htr_imports.imported_at')
            ->orderByDesc('htr_imports.id')
            ->limit(max(1, min(100, $limit)))
            ->select($cols)
            ->get()
            ->all();
    }

    public function getSetting(string $key, string $default = ''): string
    {
        $row = DB::table('htr_settings')->where('key', $key)->first();
        return $row !== null ? (string) $row->value : $default;
    }

    public function setSetting(string $key, string $value): void
    {
        $now = date('Y-m-d H:i:s');
        $exists = DB::table('htr_settings')->where('key', $key)->exists();
        if ($exists) {
            DB::table('htr_settings')->where('key', $key)->update(['value' => $value, 'updated_at' => $now]);
        } else {
            DB::table('htr_settings')->insert(['key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    // -------------------------------------------------------------------------
    // Project Teams & Work-Claiming (who works on which page / block)
    // -------------------------------------------------------------------------

    /**
     * @return array<int, object>
     */
    public function listProjectMembers(int $projectId): array
    {
        if (!DB::schema()->hasTable('htr_project_members')) {
            return [];
        }
        return DB::table('htr_project_members')
            ->where('project_id', $projectId)
            ->orderBy('id')
            ->get()
            ->all();
    }

    public function addProjectMember(int $projectId, int $userId, ?int $addedBy = null): void
    {
        $now = date('Y-m-d H:i:s');
        $exists = DB::table('htr_project_members')
            ->where('project_id', $projectId)
            ->where('user_id', $userId)
            ->exists();
        if (!$exists) {
            DB::table('htr_project_members')->insert([
                'project_id' => $projectId,
                'user_id'    => $userId,
                'added_by'   => $addedBy,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function removeProjectMember(int $projectId, int $userId): void
    {
        DB::table('htr_project_members')
            ->where('project_id', $projectId)
            ->where('user_id', $userId)
            ->delete();
    }

    public function isProjectMember(int $projectId, int $userId): bool
    {
        if ($userId <= 0 || !DB::schema()->hasTable('htr_project_members')) {
            return false;
        }
        return DB::table('htr_project_members')
            ->where('project_id', $projectId)
            ->where('user_id', $userId)
            ->exists();
    }

    public function hasAnyProjectMembers(int $projectId): bool
    {
        if (!DB::schema()->hasTable('htr_project_members')) {
            return false;
        }
        return DB::table('htr_project_members')
            ->where('project_id', $projectId)
            ->exists();
    }

    public function setPageAssignment(int $pageId, ?int $userId, ?string $userName): void
    {
        if (!DB::schema()->hasColumn('htr_pages', 'assigned_user_id')) {
            return;
        }
        DB::table('htr_pages')->where('id', $pageId)->update([
            'assigned_user_id'   => $userId,
            'assigned_user_name' => $userName !== null ? mb_substr(trim($userName), 0, 120) : null,
            'assigned_at'        => $userId !== null ? date('Y-m-d H:i:s') : null,
            'updated_at'         => date('Y-m-d H:i:s'),
        ]);
    }

    public function setBlockAssignment(int $blockId, ?int $userId, ?string $userName): void
    {
        if (!DB::schema()->hasColumn('htr_blocks', 'assigned_user_id')) {
            return;
        }
        DB::table('htr_blocks')->where('id', $blockId)->update([
            'assigned_user_id'   => $userId,
            'assigned_user_name' => $userName !== null ? mb_substr(trim($userName), 0, 120) : null,
            'assigned_at'        => $userId !== null ? date('Y-m-d H:i:s') : null,
            'updated_at'         => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Returns the latest Webtrees import (`xref`, `target_type`) per block_id for a project (single JOIN query).
     *
     * @return array<int, object>
     */
    public function listLatestImportsByProject(int $projectId): array
    {
        $rows = DB::table('htr_imports')
            ->join('htr_blocks', 'htr_blocks.id', '=', 'htr_imports.block_id')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId)
            ->orderBy('htr_imports.id')
            ->select([
                'htr_imports.block_id',
                'htr_imports.xref',
                'htr_imports.target_type',
            ])
            ->get()
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->block_id] = $row;
        }
        return $map;
    }

    /**
     * Fetches all blocks with text for a project in a single JOIN query (used for uncertain-entry review list).
     *
     * @return array<int, object>
     */
    public function listBlocksForProject(int $projectId): array
    {
        return DB::table('htr_blocks')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId)
            ->whereNotNull('htr_blocks.corrected_text')
            ->where('htr_blocks.corrected_text', '!=', '')
            ->orderBy('htr_pages.id')
            ->orderBy('htr_blocks.sort_order')
            ->orderBy('htr_blocks.id')
            ->select([
                'htr_blocks.id',
                'htr_blocks.page_id',
                'htr_blocks.sort_order',
                'htr_blocks.side',
                'htr_blocks.entry_type',
                'htr_blocks.status',
                'htr_blocks.corrected_text',
                'htr_pages.filename',
            ])
            ->get()
            ->all();
    }

    /**
     * Fetches all currently assigned blocks for a project in a single JOIN query (avoids N+1 in getTeamAction).
     *
     * @return array<int, object>
     */
    public function listAssignedBlocksForProject(int $projectId): array
    {
        if (!DB::schema()->hasColumn('htr_blocks', 'assigned_user_id')) {
            return [];
        }
        return DB::table('htr_blocks')
            ->join('htr_pages', 'htr_pages.id', '=', 'htr_blocks.page_id')
            ->where('htr_pages.project_id', $projectId)
            ->whereNotNull('htr_blocks.assigned_user_id')
            ->orderBy('htr_pages.id')
            ->orderBy('htr_blocks.sort_order')
            ->select([
                'htr_blocks.id',
                'htr_blocks.page_id',
                'htr_blocks.sort_order',
                'htr_blocks.side',
                'htr_blocks.assigned_user_id',
                'htr_blocks.assigned_user_name',
                'htr_blocks.assigned_at',
                'htr_pages.filename',
            ])
            ->get()
            ->all();
    }
}
