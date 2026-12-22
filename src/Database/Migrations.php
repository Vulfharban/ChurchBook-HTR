<?php

declare(strict_types=1);

namespace Genea\ChurchBookHtr\Database;

use Illuminate\Database\Capsule\Manager as DB;
use Illuminate\Database\Schema\Blueprint;

/**
 * Creates and updates all htr_* tables inside the Webtrees database.
 * Idempotent: safe to call on every module boot.
 */
final class Migrations
{
    public static function run(): void
    {
        // MySQL/MariaDB implicitly commits on DDL (CREATE/ALTER TABLE), which breaks
        // Webtrees' UseTransaction middleware if executed inside an active transaction.
        $conn = DB::connection();
        if ($conn->transactionLevel() > 0) {
            return;
        }

        $schema = DB::schema();

        if (!$schema->hasTable('htr_projects')) {
            $schema->create('htr_projects', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->string('name', 190);
                $table->string('tree_name', 190)->default('');
                $table->string('source_xref', 64)->nullable();
                $table->string('default_language', 32)->default('de_kurrent');
                $table->string('default_entry_type', 32)->default('taufe');
                $table->string('default_layout', 32)->default('auto');
                $table->text('description')->nullable();
                $table->timestamps();
            });
        } elseif (!$schema->hasColumn('htr_projects', 'source_xref')) {
            $schema->table('htr_projects', static function (Blueprint $table): void {
                $table->string('source_xref', 64)->nullable()->after('tree_name');
            });
        }

        if (!$schema->hasTable('htr_pages')) {
            $schema->create('htr_pages', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('project_id')->index();
                $table->string('filename', 255);
                $table->string('storage_path', 512);
                $table->unsignedInteger('width')->default(0);
                $table->unsignedInteger('height')->default(0);
                $table->string('language', 32)->default('de_kurrent');
                $table->string('entry_type', 32)->default('taufe');
                $table->string('layout_type', 32)->default('single');
                $table->float('layout_confidence')->default(0.0);
                $table->boolean('layout_confirmed')->default(false);
                $table->float('split_ratio')->default(0.5);
                $table->string('status', 32)->default('layout_pending');
                $table->string('provider_used', 64)->nullable();
                $table->text('error_message')->nullable();
                $table->timestamps();

                $table->foreign('project_id')
                    ->references('id')
                    ->on('htr_projects')
                    ->onDelete('cascade');
            });
        }

        if (!$schema->hasTable('htr_blocks')) {
            $schema->create('htr_blocks', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('page_id')->index();
                $table->string('side', 16)->default('full');
                $table->unsignedInteger('column_index')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('entry_type', 32)->default('taufe');
                $table->float('x')->default(0.0);
                $table->float('y')->default(0.0);
                $table->float('w')->default(1.0);
                $table->float('h')->default(1.0);
                $table->longText('raw_text')->nullable();
                $table->longText('corrected_text')->nullable();
                $table->string('status', 32)->default('detected');
                $table->float('confidence')->default(0.0);
                $table->timestamps();

                $table->foreign('page_id')
                    ->references('id')
                    ->on('htr_pages')
                    ->onDelete('cascade');
            });
        }

        if (!$schema->hasTable('htr_lines')) {
            $schema->create('htr_lines', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('block_id')->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->float('x')->default(0.0);
                $table->float('y')->default(0.0);
                $table->float('w')->default(1.0);
                $table->float('h')->default(0.05);
                $table->text('baseline_json')->nullable();
                $table->text('text')->nullable();
                $table->float('confidence')->default(0.0);

                $table->foreign('block_id')
                    ->references('id')
                    ->on('htr_blocks')
                    ->onDelete('cascade');
            });
        }

        if (!$schema->hasTable('htr_entities')) {
            $schema->create('htr_entities', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('block_id')->index();
                $table->string('entity_type', 32); // person, date, entry_type, place, occupation, godparent, witness, note
                $table->string('role', 32)->default('');
                $table->string('value', 500);
                $table->string('normalized_value', 255)->nullable();
                $table->unsignedInteger('start_offset')->nullable();
                $table->unsignedInteger('end_offset')->nullable();

                $table->foreign('block_id')
                    ->references('id')
                    ->on('htr_blocks')
                    ->onDelete('cascade');
            });
        }

        if (!$schema->hasTable('htr_imports')) {
            $schema->create('htr_imports', static function (Blueprint $table): void {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('block_id')->index();
                $table->string('target_type', 32); // individual | family
                $table->string('xref', 64);
                $table->string('action', 32); // created | linked | appended
                $table->timestamp('imported_at')->nullable();

                $table->foreign('block_id')
                    ->references('id')
                    ->on('htr_blocks')
                    ->onDelete('cascade');
            });
        }

        if (!$schema->hasTable('htr_settings')) {
            $schema->create('htr_settings', static function (Blueprint $table): void {
                $table->string('key', 128)->primary();
                $table->text('value')->nullable();
                $table->timestamps();
            });
        }
    }
}
