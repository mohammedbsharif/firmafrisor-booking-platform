<?php

namespace App\Services\Performance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Database optimization service for analyzing and improving
 * database performance, indexes, and query optimization
 */
class DatabaseOptimizer
{
    // Query analysis thresholds
    const SLOW_QUERY_THRESHOLD = 100; // milliseconds
    const LARGE_TABLE_THRESHOLD = 100000; // rows
    const INDEX_SELECTIVITY_THRESHOLD = 0.1; // 10%

    /**
     * Analyze slow queries and suggest optimizations
     */
    public function analyzeSlowQueries(): array
    {
        $slowQueries = [];

        try {
            // Get slow queries from performance_schema if available
            $queries = $this->getSlowQueriesFromPerformanceSchema();

            foreach ($queries as $query) {
                $analysis = $this->analyzeQuery($query);
                if ($analysis['is_slow']) {
                    $slowQueries[] = [
                        'query' => $query['sql_text'],
                        'avg_execution_time' => $query['avg_timer_wait'] / 1000000, // Convert to ms
                        'exec_count' => $query['count_star'],
                        'recommendations' => $analysis['recommendations']
                    ];
                }
            }

            Log::info('Slow query analysis completed', [
                'slow_queries_found' => count($slowQueries)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to analyze slow queries', [
                'error' => $e->getMessage()
            ]);
        }

        return $slowQueries;
    }

    /**
     * Optimize database indexes
     */
    public function optimizeIndexes(): array
    {
        $optimizations = [];

        try {
            $tables = $this->getAllTables();

            foreach ($tables as $table) {
                $tableOptimizations = $this->optimizeTableIndexes($table);
                if (!empty($tableOptimizations)) {
                    $optimizations[$table] = $tableOptimizations;
                }
            }

            Log::info('Index optimization completed', [
                'tables_optimized' => count($optimizations)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to optimize indexes', [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizations;
    }

    /**
     * Update table statistics for better query planning
     */
    public function updateTableStatistics(): bool
    {
        try {
            $tables = $this->getAllTables();

            foreach ($tables as $table) {
                // MySQL: ANALYZE TABLE
                DB::statement("ANALYZE TABLE `{$table}`");
            }

            Log::info('Table statistics updated', [
                'tables_count' => count($tables)
            ]);

            return true;

        } catch (\Exception $e) {
            Log::error('Failed to update table statistics', [
                'error' => $e->getMessage()
            ]);
            return false;
        }
    }

    /**
     * Optimize table structure and storage
     */
    public function optimizeTables(): array
    {
        $optimizations = [];

        try {
            $tables = $this->getAllTables();

            foreach ($tables as $table) {
                $tableOptimizations = [];

                // Check table size and fragmentation
                $tableStats = $this->getTableStats($table);

                if ($tableStats['fragmentation'] > 10) { // More than 10% fragmented
                    DB::statement("OPTIMIZE TABLE `{$table}`");
                    $tableOptimizations[] = 'defragmented';
                }

                // Check for unused columns (would require schema analysis)
                $unusedColumns = $this->findUnusedColumns($table);
                if (!empty($unusedColumns)) {
                    $tableOptimizations[] = 'unused_columns_found';
                }

                if (!empty($tableOptimizations)) {
                    $optimizations[$table] = $tableOptimizations;
                }
            }

            Log::info('Table optimization completed', [
                'tables_optimized' => count($optimizations)
            ]);

        } catch (\Exception $e) {
            Log::error('Failed to optimize tables', [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizations;
    }

    /**
     * Get slow queries from the current session or logs
     */
    public function getSlowQueries(): array
    {
        try {
            // This would integrate with query logging
            // For now, return cached slow queries
            return Cache::get('database_slow_queries', []);

        } catch (\Exception $e) {
            Log::error('Failed to get slow queries', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get missing indexes recommendations
     */
    public function getMissingIndexes(): array
    {
        $recommendations = [];

        try {
            $tables = $this->getAllTables();

            foreach ($tables as $table) {
                $missingIndexes = $this->analyzeTableForMissingIndexes($table);
                if (!empty($missingIndexes)) {
                    $recommendations[$table] = $missingIndexes;
                }
            }

        } catch (\Exception $e) {
            Log::error('Failed to get missing indexes', [
                'error' => $e->getMessage()
            ]);
        }

        return $recommendations;
    }

    /**
     * Get slow queries from performance_schema
     */
    protected function getSlowQueriesFromPerformanceSchema(): array
    {
        try {
            // Check if performance_schema is available
            $hasPerformanceSchema = DB::select("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = 'performance_schema'");

            if (empty($hasPerformanceSchema)) {
                return [];
            }

            $queries = DB::select("
                SELECT
                    digest_text as sql_text,
                    avg_timer_wait,
                    count_star,
                    sum_rows_examined,
                    sum_rows_sent
                FROM performance_schema.events_statements_summary_by_digest
                WHERE avg_timer_wait > ?
                ORDER BY avg_timer_wait DESC
                LIMIT 50
            ", [self::SLOW_QUERY_THRESHOLD * 1000000]); // Convert ms to nanoseconds

            return array_map(function($query) {
                return (array) $query;
            }, $queries);

        } catch (\Exception $e) {
            Log::warning('Could not access performance_schema', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Analyze a specific query for optimization opportunities
     */
    protected function analyzeQuery(array $query): array
    {
        $recommendations = [];
        $isSlow = false;

        $avgTime = ($query['avg_timer_wait'] ?? 0) / 1000000; // Convert to ms

        if ($avgTime > self::SLOW_QUERY_THRESHOLD) {
            $isSlow = true;

            // Analyze query patterns
            $sqlText = $query['sql_text'] ?? '';

            if (strpos($sqlText, 'SELECT *') !== false) {
                $recommendations[] = 'Avoid SELECT * - specify only needed columns';
            }

            if (strpos($sqlText, 'WHERE') === false && strpos($sqlText, 'SELECT') !== false) {
                $recommendations[] = 'Consider adding WHERE clause to limit results';
            }

            if (preg_match('/ORDER BY.*LIMIT/i', $sqlText)) {
                $recommendations[] = 'Consider adding index for ORDER BY + LIMIT queries';
            }

            if (preg_match('/LIKE\s+[\'"]%.*%[\'"]/i', $sqlText)) {
                $recommendations[] = 'LIKE with leading wildcard cannot use indexes efficiently';
            }

            $rowsExamined = $query['sum_rows_examined'] ?? 0;
            $rowsSent = $query['sum_rows_sent'] ?? 0;

            if ($rowsExamined > 0 && $rowsSent > 0 && ($rowsExamined / $rowsSent) > 10) {
                $recommendations[] = 'Query examines many more rows than it returns - consider adding indexes';
            }
        }

        return [
            'is_slow' => $isSlow,
            'recommendations' => $recommendations
        ];
    }

    /**
     * Get all tables in the current database
     */
    protected function getAllTables(): array
    {
        try {
            $tables = DB::select('SHOW TABLES');
            $tableColumn = 'Tables_in_' . DB::getDatabaseName();

            return array_map(function($table) use ($tableColumn) {
                return $table->$tableColumn;
            }, $tables);

        } catch (\Exception $e) {
            Log::error('Failed to get table list', [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Optimize indexes for a specific table
     */
    protected function optimizeTableIndexes(string $table): array
    {
        $optimizations = [];

        try {
            // Get current indexes
            $indexes = $this->getTableIndexes($table);

            // Find duplicate indexes
            $duplicates = $this->findDuplicateIndexes($indexes);
            foreach ($duplicates as $duplicate) {
                $optimizations[] = "Remove duplicate index: {$duplicate}";
            }

            // Find unused indexes
            $unused = $this->findUnusedIndexes($table, $indexes);
            foreach ($unused as $index) {
                $optimizations[] = "Consider removing unused index: {$index}";
            }

            // Suggest missing indexes based on query patterns
            $missing = $this->suggestMissingIndexes($table);
            foreach ($missing as $suggestion) {
                $optimizations[] = "Add index: {$suggestion}";
            }

        } catch (\Exception $e) {
            Log::error("Failed to optimize indexes for table {$table}", [
                'error' => $e->getMessage()
            ]);
        }

        return $optimizations;
    }

    /**
     * Get indexes for a table
     */
    protected function getTableIndexes(string $table): array
    {
        try {
            $indexes = DB::select("SHOW INDEX FROM `{$table}`");
            return array_map(function($index) {
                return (array) $index;
            }, $indexes);

        } catch (\Exception $e) {
            Log::error("Failed to get indexes for table {$table}", [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Find duplicate indexes
     */
    protected function findDuplicateIndexes(array $indexes): array
    {
        $duplicates = [];
        $indexGroups = [];

        // Group indexes by columns
        foreach ($indexes as $index) {
            $keyName = $index['Key_name'];
            if ($keyName === 'PRIMARY') continue; // Skip primary key

            if (!isset($indexGroups[$keyName])) {
                $indexGroups[$keyName] = [];
            }

            $indexGroups[$keyName][] = $index['Column_name'];
        }

        // Look for indexes with identical column sets
        $columnSets = [];
        foreach ($indexGroups as $keyName => $columns) {
            $columnSet = implode(',', sort($columns));

            if (isset($columnSets[$columnSet])) {
                $duplicates[] = $keyName;
            } else {
                $columnSets[$columnSet] = $keyName;
            }
        }

        return $duplicates;
    }

    /**
     * Find potentially unused indexes
     */
    protected function findUnusedIndexes(string $table, array $indexes): array
    {
        // This would require query log analysis to determine actual index usage
        // For now, return indexes that might be candidates for removal
        $candidates = [];

        foreach ($indexes as $index) {
            $keyName = $index['Key_name'];

            // Skip primary key and unique indexes
            if ($keyName === 'PRIMARY' || $index['Non_unique'] == 0) {
                continue;
            }

            // Check if index has low cardinality (might not be useful)
            $cardinality = $index['Cardinality'] ?? 0;
            $tableRows = $this->getTableRowCount($table);

            if ($tableRows > 0 && ($cardinality / $tableRows) < self::INDEX_SELECTIVITY_THRESHOLD) {
                $candidates[] = $keyName;
            }
        }

        return $candidates;
    }

    /**
     * Suggest missing indexes based on table structure
     */
    protected function suggestMissingIndexes(string $table): array
    {
        $suggestions = [];

        try {
            $columns = $this->getTableColumns($table);
            $indexes = $this->getTableIndexes($table);
            $indexedColumns = array_unique(array_column($indexes, 'Column_name'));

            foreach ($columns as $column) {
                $columnName = $column['Field'];

                // Skip if already indexed
                if (in_array($columnName, $indexedColumns)) {
                    continue;
                }

                // Suggest indexes for foreign key columns
                if (str_ends_with($columnName, '_id')) {
                    $suggestions[] = "INDEX idx_{$table}_{$columnName} ({$columnName})";
                }

                // Suggest indexes for timestamp columns
                if (in_array($columnName, ['created_at', 'updated_at', 'deleted_at'])) {
                    $suggestions[] = "INDEX idx_{$table}_{$columnName} ({$columnName})";
                }

                // Suggest indexes for status/type columns
                if (str_contains($columnName, 'status') || str_contains($columnName, 'type')) {
                    $suggestions[] = "INDEX idx_{$table}_{$columnName} ({$columnName})";
                }
            }

        } catch (\Exception $e) {
            Log::error("Failed to suggest missing indexes for table {$table}", [
                'error' => $e->getMessage()
            ]);
        }

        return $suggestions;
    }

    /**
     * Get table columns
     */
    protected function getTableColumns(string $table): array
    {
        try {
            $columns = DB::select("SHOW COLUMNS FROM `{$table}`");
            return array_map(function($column) {
                return (array) $column;
            }, $columns);

        } catch (\Exception $e) {
            Log::error("Failed to get columns for table {$table}", [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Get table statistics
     */
    protected function getTableStats(string $table): array
    {
        try {
            $stats = DB::select("
                SELECT
                    table_rows as row_count,
                    data_length as data_size,
                    index_length as index_size,
                    data_free as fragmented_size
                FROM information_schema.tables
                WHERE table_schema = ? AND table_name = ?
            ", [DB::getDatabaseName(), $table]);

            if (empty($stats)) {
                return ['fragmentation' => 0];
            }

            $stat = $stats[0];
            $totalSize = $stat->data_size + $stat->index_size;
            $fragmentation = $totalSize > 0 ? ($stat->fragmented_size / $totalSize) * 100 : 0;

            return [
                'row_count' => $stat->row_count,
                'data_size' => $stat->data_size,
                'index_size' => $stat->index_size,
                'fragmentation' => $fragmentation
            ];

        } catch (\Exception $e) {
            Log::error("Failed to get stats for table {$table}", [
                'error' => $e->getMessage()
            ]);
            return ['fragmentation' => 0];
        }
    }

    /**
     * Get table row count
     */
    protected function getTableRowCount(string $table): int
    {
        try {
            $result = DB::select("SELECT COUNT(*) as count FROM `{$table}`");
            return $result[0]->count ?? 0;

        } catch (\Exception $e) {
            Log::error("Failed to get row count for table {$table}", [
                'error' => $e->getMessage()
            ]);
            return 0;
        }
    }

    /**
     * Find unused columns (placeholder implementation)
     */
    protected function findUnusedColumns(string $table): array
    {
        // This would require analyzing application code to find unused columns
        // For now, return empty array
        return [];
    }

    /**
     * Analyze table for missing indexes
     */
    protected function analyzeTableForMissingIndexes(string $table): array
    {
        $recommendations = [];

        try {
            // Get foreign key relationships
            $foreignKeys = $this->getForeignKeyColumns($table);
            $indexes = $this->getTableIndexes($table);
            $indexedColumns = array_unique(array_column($indexes, 'Column_name'));

            // Check if foreign key columns are indexed
            foreach ($foreignKeys as $fkColumn) {
                if (!in_array($fkColumn, $indexedColumns)) {
                    $recommendations[] = [
                        'type' => 'foreign_key_index',
                        'column' => $fkColumn,
                        'suggestion' => "Add index on foreign key column: {$fkColumn}"
                    ];
                }
            }

            // Check for composite index opportunities
            $compositeIndexes = $this->suggestCompositeIndexes($table);
            $recommendations = array_merge($recommendations, $compositeIndexes);

        } catch (\Exception $e) {
            Log::error("Failed to analyze missing indexes for table {$table}", [
                'error' => $e->getMessage()
            ]);
        }

        return $recommendations;
    }

    /**
     * Get foreign key columns for a table
     */
    protected function getForeignKeyColumns(string $table): array
    {
        try {
            $foreignKeys = DB::select("
                SELECT COLUMN_NAME
                FROM information_schema.KEY_COLUMN_USAGE
                WHERE TABLE_SCHEMA = ?
                AND TABLE_NAME = ?
                AND REFERENCED_TABLE_NAME IS NOT NULL
            ", [DB::getDatabaseName(), $table]);

            return array_column($foreignKeys, 'COLUMN_NAME');

        } catch (\Exception $e) {
            Log::error("Failed to get foreign keys for table {$table}", [
                'error' => $e->getMessage()
            ]);
            return [];
        }
    }

    /**
     * Suggest composite indexes
     */
    protected function suggestCompositeIndexes(string $table): array
    {
        // This would analyze query patterns to suggest multi-column indexes
        // For now, return common patterns
        $suggestions = [];

        // Common composite index patterns
        $commonPatterns = [
            ['tenant_id', 'created_at'],
            ['tenant_id', 'status'],
            ['user_id', 'created_at'],
            ['location_id', 'date'],
            ['service_id', 'status']
        ];

        $columns = $this->getTableColumns($table);
        $columnNames = array_column($columns, 'Field');

        foreach ($commonPatterns as $pattern) {
            $hasAllColumns = true;
            foreach ($pattern as $col) {
                if (!in_array($col, $columnNames)) {
                    $hasAllColumns = false;
                    break;
                }
            }

            if ($hasAllColumns) {
                $suggestions[] = [
                    'type' => 'composite_index',
                    'columns' => $pattern,
                    'suggestion' => 'Add composite index on: ' . implode(', ', $pattern)
                ];
            }
        }

        return $suggestions;
    }
}