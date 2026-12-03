<?php

namespace Tests\Feature;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReadingPlanMigrationTest extends TestCase
{
    /**
     * RefreshDatabaseを使用せず、testing内の隔離テーブルだけでDDLを検証する。
     * 新規データを入れたdownも隔離テーブルに限定し、Migration履歴には触れない。
     */
    public function test_隔離した二組のテーブルで適用と復旧と再適用を確認する(): void
    {
        $source = DB::connection();
        $this->assertTestingConnection($source);
        $this->assertSame(0, $source->transactionLevel(), 'DDL検証を既存トランザクション内で実行しません。');
        $originalName = DB::getDefaultConnection();
        $originalSchema = Schema::getFacadeRoot();
        $originalConnections = config('database.connections');
        $contexts = [];
        $names = [];

        try {
            foreach (['a', 'b'] as $suffix) {
                $name = 'issue91_migration_'.$suffix;
                $this->assertFalse(config()->has('database.connections.'.$name));
                // 標準notifications索引名にも接頭辞が付くため、全体を64文字以内にする。
                $prefix = 'i91_'.bin2hex(random_bytes(4)).'_';
                config(['database.connections.'.$name => array_replace($source->getConfig(), [
                    'name' => $name, 'prefix' => $prefix, 'prefix_indexes' => true,
                ])]);
                $names[] = $name;
                $connection = DB::connection($name);
                $contexts[$name] = ['connection' => $connection, 'prefix' => $prefix, 'ready' => false];
                $this->assertTestingConnection($connection);
                $this->assertSame($prefix, $connection->getTablePrefix());
                $this->assertMatchesRegularExpression('/\Ai91_[a-f0-9]{8}_\z/', $prefix);

                foreach (['users', 'books', 'reading_plans', 'notifications'] as $table) {
                    $this->assertFalse($connection->getSchemaBuilder()->hasTable($table));
                }
                $contexts[$name]['ready'] = true;
                $this->activate($name, $connection);
                [$userId, $bookId] = $this->createParents($connection);
                $before = $this->parentSnapshot($connection);
                $contexts[$name]['parents'] = $before;

                $this->applyMigrations();
                $this->assertSame($before, $this->parentSnapshot($connection));
                $this->assertDefinitions($connection);

                $planId = $connection->table('reading_plans')->insertGetId([
                    'user_id' => $userId, 'book_id' => $bookId, 'target_date' => '2030-06-15',
                ]);
                $this->assertSame('in_progress', $connection->table('reading_plans')->where('id', $planId)->value('status'));
                $connection->table('notifications')->insert([
                    'id' => '00000000-0000-4000-8000-000000000091',
                    'type' => 'Tests\\Fixtures\\ReadingPlanReminder',
                    'notifiable_type' => 'App\\Models\\User', 'notifiable_id' => $userId,
                    'data' => json_encode(['reading_plan_id' => $planId, 'title' => '隔離通知'], JSON_THROW_ON_ERROR),
                ]);
            }

            // 二組を同時に保持し、同一schema内でCHECK・FK名が衝突しないことも確認する。
            $first = $contexts['issue91_migration_a']['connection'];
            $second = $contexts['issue91_migration_b']['connection'];
            $this->assertNotSame($first->getTablePrefix(), $second->getTablePrefix());
            $secondBefore = $this->tableRows($second, ['users', 'books', 'reading_plans', 'notifications']);
            $this->activate('issue91_migration_a', $first);
            (require database_path('migrations/2026_12_03_000001_create_notifications_table.php'))->down();
            (require database_path('migrations/2026_12_03_000000_create_reading_plans_table.php'))->down();

            $this->assertFalse($first->getSchemaBuilder()->hasTable('reading_plans'));
            $this->assertFalse($first->getSchemaBuilder()->hasTable('notifications'));
            $this->assertSame($contexts['issue91_migration_a']['parents'], $this->parentSnapshot($first));
            $this->assertSame($secondBefore, $this->tableRows($second, ['users', 'books', 'reading_plans', 'notifications']));
            $this->applyMigrations();
            $this->assertDefinitions($first);
            $this->assertSame(0, $first->table('reading_plans')->count());
            $this->assertSame(0, $first->table('notifications')->count());
            $this->assertSame($contexts['issue91_migration_a']['parents'], $this->parentSnapshot($first));
        } finally {
            try {
                foreach ($contexts as $context) {
                    if (! $context['ready']) {
                        continue;
                    }
                    $connection = $context['connection'];
                    $this->assertTestingConnection($connection);
                    $this->assertSame($context['prefix'], $connection->getTablePrefix());
                    $this->assertMatchesRegularExpression('/\Ai91_[a-f0-9]{8}_\z/', $connection->getTablePrefix());
                    foreach (['notifications', 'reading_plans', 'books', 'users'] as $table) {
                        $connection->getSchemaBuilder()->dropIfExists($table);
                    }
                }
            } finally {
                Schema::swap($originalSchema);
                DB::setDefaultConnection($originalName);
                foreach ($names as $name) {
                    DB::purge($name);
                }
                // 接続設定は復元するが、秘密情報を含み得る設定配列をアサーションで出力しない。
                config(['database.connections' => $originalConnections]);
            }
        }

        $this->assertSame($originalName, DB::getDefaultConnection());
        $this->assertTrue($originalSchema === Schema::getFacadeRoot(), 'Schemaの接続を元に戻す必要があります。');
        foreach ($names as $name) {
            $this->assertFalse(config()->has('database.connections.'.$name));
        }
        foreach ($contexts as $context) {
            foreach (['users', 'books', 'reading_plans', 'notifications'] as $table) {
                $remaining = $source->selectOne(
                    'SELECT COUNT(*) AS total FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
                    [$context['prefix'].$table]
                );
                $this->assertSame(0, (int) $remaining->total);
            }
        }
    }

    private function assertTestingConnection(Connection $connection): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('mysql', $connection->getDriverName());
        $this->assertSame('testing', $connection->getDatabaseName());
        $this->assertSame('testing', $connection->selectOne('SELECT DATABASE() AS db')->db);
    }

    private function activate(string $name, Connection $connection): void
    {
        DB::setDefaultConnection($name);
        Schema::swap($connection->getSchemaBuilder());
    }

    private function createParents(Connection $connection): array
    {
        (require database_path('migrations/2014_10_12_000000_create_users_table.php'))->up();
        (require database_path('migrations/2026_11_06_043038_create_books_table.php'))->up();
        $userId = $connection->table('users')->insertGetId([
            'name' => '保持する会員', 'email' => 'isolated@example.com', 'password' => 'fixture-hash',
        ]);
        $bookId = $connection->table('books')->insertGetId([
            'user_id' => $userId, 'title' => '保持する書籍', 'author' => '保持する著者',
            'isbn' => '9781234567890', 'published_date' => '2024-02-29',
            'description' => '既存の説明', 'image_url' => null,
            'created_at' => '2026-12-01 00:00:00', 'updated_at' => '2026-12-01 00:00:00',
        ]);

        return [$userId, $bookId];
    }

    private function applyMigrations(): void
    {
        (require database_path('migrations/2026_12_03_000000_create_reading_plans_table.php'))->up();
        (require database_path('migrations/2026_12_03_000001_create_notifications_table.php'))->up();
    }

    private function assertDefinitions(Connection $connection): void
    {
        $columns = $this->columns($connection, 'reading_plans');
        $this->assertColumns($columns, [
            'id' => ['bigint unsigned', 'NO', null, 'auto_increment'],
            'user_id' => ['bigint unsigned', 'NO', null, ''],
            'book_id' => ['bigint unsigned', 'NO', null, ''],
            'target_date' => ['date', 'NO', null, ''],
            'status' => ['varchar(32)', 'NO', 'in_progress', ''],
            'completed_at' => ['datetime', 'YES', null, ''],
            'expired_at' => ['datetime', 'YES', null, ''],
            'created_at' => ['timestamp', 'YES', null, ''],
            'updated_at' => ['timestamp', 'YES', null, ''],
            'active_slot' => ['tinyint unsigned', 'YES', null, 'VIRTUAL GENERATED'],
        ]);
        foreach (['completed_at', 'expired_at', 'created_at', 'updated_at'] as $column) {
            $this->assertSame(0, (int) $columns[$column]['DATETIME_PRECISION']);
        }
        $expression = strtolower($columns['active_slot']['GENERATION_EXPRESSION']);
        $this->assertStringContainsString('case', $expression);
        $this->assertStringContainsString('in_progress', $expression);
        $this->assertStringContainsString('null', $expression);
        $this->assertStringContainsString('1', $expression);

        $expectedIndexes = [
            'PRIMARY' => [true, ['id']],
            'reading_plans_user_target_index' => [false, ['user_id', 'target_date']],
            'reading_plans_user_status_target_index' => [false, ['user_id', 'status', 'target_date']],
            'reading_plans_status_target_index' => [false, ['status', 'target_date']],
            'reading_plans_book_id_index' => [false, ['book_id']],
            'reading_plans_active_unique' => [true, ['user_id', 'book_id', 'active_slot']],
        ];
        ksort($expectedIndexes);
        $this->assertSame($expectedIndexes, $this->indexes($connection, 'reading_plans'));
        $references = $this->references($connection, 'reading_plans');
        $prefix = $connection->getTablePrefix();
        $this->assertSame(2, count($references));
        foreach (['user_id' => ['users', 'RESTRICT'], 'book_id' => ['books', 'CASCADE']] as $column => [$parent, $delete]) {
            $reference = $references[$prefix.'reading_plans_'.$column.'_foreign'];
            $this->assertSame($column, $reference['COLUMN_NAME']);
            $this->assertSame($prefix.$parent, $reference['REFERENCED_TABLE_NAME']);
            $this->assertSame('id', $reference['REFERENCED_COLUMN_NAME']);
            $this->assertSame($delete, $reference['DELETE_RULE']);
            $this->assertNotSame('CASCADE', $reference['UPDATE_RULE']);
        }

        $checks = $connection->select(
            'SELECT t.CONSTRAINT_NAME, t.ENFORCED, c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA = t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME = t.CONSTRAINT_NAME WHERE t.CONSTRAINT_SCHEMA = DATABASE() AND t.TABLE_NAME = ? AND t.CONSTRAINT_TYPE = ?',
            [$prefix.'reading_plans', 'CHECK']
        );
        $this->assertCount(1, $checks);
        $this->assertSame($prefix.'reading_plans_status_check', $checks[0]->CONSTRAINT_NAME);
        $this->assertSame('YES', $checks[0]->ENFORCED);
        foreach (['cast', 'binary', 'in_progress', 'completed', 'expired'] as $part) {
            $this->assertStringContainsString($part, strtolower($checks[0]->CHECK_CLAUSE));
        }

        $notifications = $this->columns($connection, 'notifications');
        $this->assertColumns($notifications, [
            'id' => ['char(36)', 'NO', null, ''],
            'type' => ['varchar(255)', 'NO', null, ''],
            'notifiable_type' => ['varchar(255)', 'NO', null, ''],
            'notifiable_id' => ['bigint unsigned', 'NO', null, ''],
            'data' => ['text', 'NO', null, ''],
            'read_at' => ['timestamp', 'YES', null, ''],
            'created_at' => ['timestamp', 'YES', null, ''],
            'updated_at' => ['timestamp', 'YES', null, ''],
        ]);
        $notificationIndexes = [
            'PRIMARY' => [true, ['id']],
            $prefix.'notifications_notifiable_type_notifiable_id_index' => [false, ['notifiable_type', 'notifiable_id']],
        ];
        ksort($notificationIndexes);
        $this->assertSame($notificationIndexes, $this->indexes($connection, 'notifications'));
        $this->assertSame([], $this->references($connection, 'notifications'));
    }

    private function assertColumns(array $actual, array $expected): void
    {
        $this->assertSame(array_keys($expected), array_keys($actual));
        foreach ($expected as $name => $definition) {
            $column = $actual[$name];
            $this->assertSame($definition, [
                $column['COLUMN_TYPE'], $column['IS_NULLABLE'], $column['COLUMN_DEFAULT'], $column['EXTRA'],
            ], $name);
        }
    }

    private function columns(Connection $connection, string $table): array
    {
        return collect($connection->select(
            'SELECT COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, GENERATION_EXPRESSION, DATETIME_PRECISION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION',
            [$connection->getTablePrefix().$table]
        ))->mapWithKeys(fn (object $row): array => [$row->COLUMN_NAME => (array) $row])->all();
    }

    private function indexes(Connection $connection, string $table): array
    {
        $result = [];
        foreach ($connection->select(
            'SELECT INDEX_NAME, NON_UNIQUE, COLUMN_NAME, INDEX_TYPE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY INDEX_NAME, SEQ_IN_INDEX',
            [$connection->getTablePrefix().$table]
        ) as $row) {
            $this->assertSame('BTREE', $row->INDEX_TYPE);
            $this->assertLessThanOrEqual(64, strlen($row->INDEX_NAME));
            $result[$row->INDEX_NAME] ??= [(int) $row->NON_UNIQUE === 0, []];
            $result[$row->INDEX_NAME][1][] = $row->COLUMN_NAME;
        }
        ksort($result);

        return $result;
    }

    private function references(Connection $connection, string $table): array
    {
        return collect($connection->select(
            'SELECT r.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.DELETE_RULE, r.UPDATE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS r JOIN information_schema.KEY_COLUMN_USAGE k ON k.CONSTRAINT_SCHEMA = r.CONSTRAINT_SCHEMA AND k.CONSTRAINT_NAME = r.CONSTRAINT_NAME AND k.TABLE_NAME = r.TABLE_NAME WHERE r.CONSTRAINT_SCHEMA = DATABASE() AND r.TABLE_NAME = ? ORDER BY r.CONSTRAINT_NAME, k.ORDINAL_POSITION',
            [$connection->getTablePrefix().$table]
        ))->mapWithKeys(fn (object $row): array => [$row->CONSTRAINT_NAME => (array) $row])->all();
    }

    private function parentSnapshot(Connection $connection): array
    {
        $result = ['rows' => $this->tableRows($connection, ['users', 'books'])];
        foreach (['users', 'books'] as $table) {
            $result[$table] = [
                'columns' => $this->columns($connection, $table),
                'indexes' => $this->indexes($connection, $table),
                'references' => $this->references($connection, $table),
            ];
        }

        return $result;
    }

    private function tableRows(Connection $connection, array $tables): array
    {
        $result = [];
        foreach ($tables as $table) {
            $result[$table] = $connection->table($table)->orderBy('id')->get()
                ->map(fn (object $row): array => (array) $row)->all();
        }

        return $result;
    }
}
