<?php
declare(strict_types=1);

/**
 * Minimal $wpdb-shaped adapter over SQLite3 for the T30 harness and
 * SQL-equivalence tests. It runs the PRODUCTION QuerySqlIndex SQL
 * (prepared %s/%d placeholders translated to quoted literals) against
 * a real SQL engine — SQLite, not MySQL/InnoDB. Query count and every
 * SQL string are recorded for EXPLAIN / budget evidence.
 *
 * Honest limits: SQLite planner/EXPLAIN QUERY PLAN != MySQL EXPLAIN;
 * no WP/Woo/DTO/REST overhead; timings are this VM, in-process.
 */
final class JaamSqliteWpdb
{
    public string $prefix = 'wp_';
    public int $queryCount = 0;
    /** @var list<string> */
    public array $queries = [];
    private SQLite3 $db;

    public function __construct()
    {
        $this->db = new SQLite3(':memory:');
        $this->db->exec('PRAGMA journal_mode=MEMORY');
        // MySQL GREATEST() used by production score SQL; SQLite's
        // scalar max() is the equivalent. Shim only, SQL unchanged.
        $this->db->createFunction('GREATEST',
            static fn (mixed ...$xs): mixed => max($xs), -1);
    }

    public function raw(): SQLite3
    {
        return $this->db;
    }

    /** wpdb::prepare subset: %s %d %f %% in order. */
    public function prepare(string $query, mixed ...$args): string
    {
        $i = 0;
        return (string) preg_replace_callback(
            '/%([sdf%])/',
            function (array $m) use (&$i, $args): string {
                if ('%' === $m[1]) {
                    return '%';
                }
                $v = $args[$i++] ?? null;
                return match ($m[1]) {
                    'd' => (string) (int) $v,
                    'f' => (string) (float) $v,
                    default => "'" . SQLite3::escapeString((string) $v) . "'",
                };
            },
            $query
        );
    }

    /** @return list<array<string,mixed>> */
    public function get_results(string $sql, mixed $output = null): array
    {
        $this->record($sql);
        $res = $this->db->query($sql);
        if (false === $res) {
            throw new RuntimeException('SQL failed: ' . $this->db->lastErrorMsg()
                . ' :: ' . $sql);
        }
        $rows = [];
        while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }
        return $rows;
    }

    public function get_var(string $sql): mixed
    {
        $this->record($sql);
        $v = $this->db->querySingle($sql);
        if (false === $v && '' !== $this->db->lastErrorMsg()
            && 'not an error' !== $this->db->lastErrorMsg()) {
            throw new RuntimeException('SQL failed: '
                . $this->db->lastErrorMsg() . ' :: ' . $sql);
        }
        return $v;
    }

    public function query(string $sql): bool
    {
        $this->record($sql);
        if (!$this->db->exec($sql)) {
            throw new RuntimeException('SQL failed: '
                . $this->db->lastErrorMsg() . ' :: ' . $sql);
        }
        return true;
    }

    private function record(string $sql): void
    {
        $this->queryCount++;
        $this->queries[] = $sql;
    }

    public function resetCount(): void
    {
        $this->queryCount = 0;
        $this->queries = [];
    }
}

/**
 * Create the three production index tables in SQLite: DDL bodies come
 * from IndexSchema::tables() verbatim except ENGINE=InnoDB dropped and
 * MySQL KEY definitions turned into CREATE INDEX statements (same
 * columns/order, incl. DESC). Types are SQLite-affinity compatible.
 */
function jaam_sqlite_create_index_tables(JaamSqliteWpdb $wpdb): void
{
    foreach (\JaamStoreCore\Catalog\IndexSchema::tables() as $suffix => $body) {
        $table = 'wp_' . $suffix;
        $indexes = [];
        $body = (string) preg_replace_callback(
            '/,\s*KEY\s+(\w+)\s*\(([^)]+)\)/',
            static function (array $m) use (&$indexes, $table): string {
                $indexes[] = "CREATE INDEX {$table}_{$m[1]} ON {$table} ({$m[2]})";
                return '';
            },
            $body
        );
        $body = str_replace(' ENGINE=InnoDB', '', $body);
        $wpdb->query("CREATE TABLE {$table} {$body}");
        foreach ($indexes as $sql) {
            $wpdb->query($sql);
        }
    }
}

/** Insert index-shape rows (loader shape) into the three tables. */
function jaam_sqlite_insert_rows(JaamSqliteWpdb $wpdb, array $rows): void
{
    $db = $wpdb->raw();
    $db->exec('BEGIN');
    $cat = $db->prepare('INSERT INTO wp_jaam_catalog_index
        (product_id, sku_norm, title_norm, brand_key, price_min, price_max,
         can_order, visibility, has_image, total_sales, date_created_gmt,
         source_hash, index_version)
        VALUES (:id,:sku,:title,:brand,:price,:price,:can,:vis,:img,:sales,:date,:hash,1)');
    $tok = $db->prepare('INSERT OR IGNORE INTO wp_jaam_catalog_tokens
        (product_id, token, token_type, weight) VALUES (:id,:token,:type,:w)');
    $fac = $db->prepare('INSERT OR IGNORE INTO wp_jaam_catalog_facets
        (product_id, facet_key, facet_value, facet_label, numeric_value)
        VALUES (:id,:k,:v,:label,:num)');
    $weights = ['title' => 100, 'brand' => 80, 'alias' => 60,
                'attribute' => 30, 'category' => 20, 'sku' => 400];
    foreach ($rows as $r) {
        $cat->bindValue(':id', $r['product_id'], SQLITE3_INTEGER);
        $cat->bindValue(':sku', $r['sku_norm'], SQLITE3_TEXT);
        $cat->bindValue(':title', $r['title_norm'], SQLITE3_TEXT);
        $cat->bindValue(':brand', $r['brand_key'],
            null === $r['brand_key'] ? SQLITE3_NULL : SQLITE3_TEXT);
        $cat->bindValue(':price', $r['price_min'],
            null === $r['price_min'] ? SQLITE3_NULL : SQLITE3_INTEGER);
        $cat->bindValue(':can', $r['can_order'], SQLITE3_INTEGER);
        $cat->bindValue(':vis', $r['visibility'], SQLITE3_TEXT);
        $cat->bindValue(':img', $r['has_image'], SQLITE3_INTEGER);
        $cat->bindValue(':sales', $r['total_sales'], SQLITE3_INTEGER);
        $cat->bindValue(':date', $r['date_created_gmt'], SQLITE3_TEXT);
        $cat->bindValue(':hash', hash('sha256', (string) $r['product_id']),
            SQLITE3_TEXT);
        $cat->execute();
        $cat->reset();
        foreach ((array) $r['tokens'] as $type => $list) {
            foreach ((array) $list as $token) {
                $tok->bindValue(':id', $r['product_id'], SQLITE3_INTEGER);
                $tok->bindValue(':token', (string) $token, SQLITE3_TEXT);
                $tok->bindValue(':type', (string) $type, SQLITE3_TEXT);
                $tok->bindValue(':w', $weights[$type] ?? 0, SQLITE3_INTEGER);
                $tok->execute();
                $tok->reset();
            }
        }
        foreach ((array) $r['facets'] as $f) {
            $fac->bindValue(':id', $r['product_id'], SQLITE3_INTEGER);
            $fac->bindValue(':k', $f['key'], SQLITE3_TEXT);
            $fac->bindValue(':v', (string) $f['value'], SQLITE3_TEXT);
            $fac->bindValue(':label', (string) $f['label'], SQLITE3_TEXT);
            $fac->bindValue(':num', $f['numeric'],
                null === $f['numeric'] ? SQLITE3_NULL : SQLITE3_INTEGER);
            $fac->execute();
            $fac->reset();
        }
    }
    $db->exec('COMMIT');
    $db->exec('ANALYZE');
}
