<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $connection = DB::connection($this->getConnection());
        $prefix = $connection->getTablePrefix();

        $connection->getSchemaBuilder()->create('reading_plans', function (Blueprint $table) use ($prefix) {
            $table->id();
            $table->foreignId('user_id');
            $table->foreignId('book_id');
            $table->date('target_date');
            $table->string('status', 32)->default('in_progress');
            $table->dateTime('completed_at', 0)->nullable();
            $table->dateTime('expired_at', 0)->nullable();
            $table->timestamps();
            $table->unsignedTinyInteger('active_slot')
                ->nullable()
                ->virtualAs("CASE WHEN status = 'in_progress' THEN 1 ELSE NULL END");

            // 外部キーを追加する前に、通常索引を定義する。
            $table->index(['user_id', 'target_date'], 'reading_plans_user_target_index');
            $table->index(['user_id', 'status', 'target_date'], 'reading_plans_user_status_target_index');
            $table->index(['status', 'target_date'], 'reading_plans_status_target_index');
            $table->index('book_id', 'reading_plans_book_id_index');
            $table->unique(['user_id', 'book_id', 'active_slot'], 'reading_plans_active_unique');

            $table->foreign('user_id', $prefix.'reading_plans_user_id_foreign')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
            $table->foreign('book_id', $prefix.'reading_plans_book_id_foreign')
                ->references('id')
                ->on('books')
                ->cascadeOnDelete();
        });

        $grammar = $connection->getQueryGrammar();
        $table = $grammar->wrapTable('reading_plans');
        $constraint = $grammar->wrap($prefix.'reading_plans_status_check');

        $connection->statement(
            'ALTER TABLE '.$table.' ADD CONSTRAINT '.$constraint
            ." CHECK (CAST(`status` AS BINARY) IN ('in_progress', 'completed', 'expired'))"
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::connection($this->getConnection())->getSchemaBuilder()->dropIfExists('reading_plans');
    }
};
