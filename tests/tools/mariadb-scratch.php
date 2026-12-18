<?php
declare(strict_types=1);

/**
 * Scratch MariaDB bootstrap for perf/stampede evidence tools
 * (fix round 2, builder B). Starts a throwaway mariadbd from
 * the pinned portable runtime (wordpress-test) with its own
 * datadir/socket under /tmp, creates one scratch database,
 * and stops + deletes everything on shutdown. It never
 * touches the live test WordPress database or its data.
 *
 * Env: JAAM_MARIADB_DIR overrides the runtime location
 * (default ~/workspace/wordpress-test/runtime/mariadb).
 * Returns null when the runtime is unavailable (CI without
 * MariaDB): callers must report the skip, never fake numbers.
 */

/** @return null|array{socket:string,db:string,dir:string,pid:int,version:string} */
function jaam_mariadb_scratch_start(string $dbName): ?array
{
    mysqli_report(MYSQLI_REPORT_OFF);
    $base = getenv('JAAM_MARIADB_DIR')
        ?: (getenv('HOME') . '/workspace/wordpress-test/runtime/mariadb');
    $install = $base . '/scripts/mariadb-install-db';
    $server = $base . '/bin/mariadbd';
    if (!is_executable($install) || !is_executable($server)) {
        return null;
    }
    $dir = sys_get_temp_dir() . '/jaam-mariadb-' . getmypid()
        . '-' . bin2hex(random_bytes(4));
    mkdir($dir . '/data', 0777, true);
    $socket = $dir . '/mysql.sock';
    $run = static function (string $cmd): int {
        $out = [];
        $code = 0;
        exec($cmd . ' 2>&1', $out, $code);
        return $code;
    };
    $code = $run(escapeshellarg($install)
        . ' --basedir=' . escapeshellarg($base)
        . ' --datadir=' . escapeshellarg($dir . '/data')
        . ' --auth-root-authentication-method=normal'
        . ' --skip-test-db --user=' . escapeshellarg(
            (string) (getenv('USER') ?: 'root')));
    if (0 !== $code) {
        return null;
    }
    $log = $dir . '/server.log';
    $cmd = escapeshellarg($server)
        . ' --basedir=' . escapeshellarg($base)
        . ' --datadir=' . escapeshellarg($dir . '/data')
        . ' --socket=' . escapeshellarg($socket)
        . ' --pid-file=' . escapeshellarg($dir . '/mysql.pid')
        . ' --skip-networking --tmpdir=' . escapeshellarg($dir)
        . ' --max-connections=300 --thread-cache-size=100'
        . ' --back-log=200 --innodb-buffer-pool-size=256M'
        . ' --user=' . escapeshellarg((string) (getenv('USER') ?: 'root'))
        . ' > ' . escapeshellarg($log) . ' 2>&1 & echo $!';
    $pid = (int) trim((string) shell_exec($cmd));
    if ($pid <= 0) {
        return null;
    }
    $deadline = microtime(true) + 30;
    $version = '';
    while (microtime(true) < $deadline) {
        $mysqli = @new mysqli('localhost', 'root', '', null, 0, $socket);
        if (!$mysqli->connect_errno) {
            $version = (string) $mysqli->server_info;
            $mysqli->query(
                'CREATE DATABASE `' . $dbName
                . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $mysqli->close();
            return ['socket' => $socket, 'db' => $dbName,
                'dir' => $dir, 'pid' => $pid, 'version' => $version];
        }
        usleep(200000);
    }
    jaam_mariadb_scratch_stop(['socket' => $socket, 'db' => $dbName,
        'dir' => $dir, 'pid' => $pid, 'version' => $version]);
    return null;
}

/** @param array{socket:string,db:string,dir:string,pid:int,version:string} $scratch */
function jaam_mariadb_scratch_stop(array $scratch): void
{
    $mysqli = @new mysqli(
        'localhost', 'root', '', null, 0, $scratch['socket']);
    if (!$mysqli->connect_errno) {
        $mysqli->query('SHUTDOWN');
        $mysqli->close();
    }
    // Wait briefly for exit, then force-kill the scratch pid.
    for ($i = 0; $i < 25; $i++) {
        if (!file_exists('/proc/' . $scratch['pid'])) {
            break;
        }
        usleep(200000);
    }
    if (file_exists('/proc/' . $scratch['pid'])
        && function_exists('posix_kill')) {
        posix_kill($scratch['pid'], 9);
    }
    $dir = $scratch['dir'];
    if (str_starts_with($dir, sys_get_temp_dir() . '/jaam-mariadb-')) {
        exec('rm -rf ' . escapeshellarg($dir));
    }
}

function jaam_mariadb_connect(array $scratch): mysqli
{
    $mysqli = new mysqli(
        'localhost', 'root', '', $scratch['db'], 0, $scratch['socket']);
    if ($mysqli->connect_errno) {
        throw new RuntimeException(
            'scratch MariaDB connect failed: ' . $mysqli->connect_error);
    }
    $mysqli->set_charset('utf8mb4');
    return $mysqli;
}

/**
 * Minimal $wpdb-shaped adapter over mysqli for production
 * catalog SQL: prefix + options + prepare(%s/%d/%f) +
 * get_results/get_var/get_row/get_col/query with query
 * recording for EXPLAIN artifacts. query() returns affected
 * rows (wpdb semantics) or false on error.
 */
final class JaamMysqliWpdb
{
    public string $prefix = 'wp_';
    public string $options = 'wp_options';
    public int $queryCount = 0;
    /** @var list<string> */
    public array $queries = [];

    public function __construct(private mysqli $db)
    {
    }

    public function raw(): mysqli
    {
        return $this->db;
    }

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
                    default => "'" . $this->db->real_escape_string(
                        (string) $v) . "'",
                };
            },
            $query
        );
    }

    public function esc_like(string $text): string
    {
        return addcslashes($text, '_%\\');
    }

    /** @return list<array<string,mixed>> */
    public function get_results(string $sql, mixed $output = null): array
    {
        $this->record($sql);
        $res = $this->db->query($sql);
        if (false === $res) {
            throw new RuntimeException(
                'SQL failed: ' . $this->db->error . ' :: ' . $sql);
        }
        $rows = $res->fetch_all(MYSQLI_ASSOC);
        $res->free();
        return $rows;
    }

    public function get_row(string $sql, mixed $output = null): mixed
    {
        $rows = $this->get_results($sql);
        if ([] === $rows) {
            return null;
        }
        return 'ARRAY_A' === $output ? $rows[0] : (object) $rows[0];
    }

    /** @return list<mixed> */
    public function get_col(string $sql): array
    {
        return array_map(
            static fn (array $r): mixed => array_values($r)[0] ?? null,
            $this->get_results($sql));
    }

    public function get_var(string $sql): mixed
    {
        $this->record($sql);
        $res = $this->db->query($sql);
        if (false === $res) {
            throw new RuntimeException(
                'SQL failed: ' . $this->db->error . ' :: ' . $sql);
        }
        $row = $res->fetch_row();
        $res->free();
        return null === $row ? null : $row[0];
    }

    public function query(string $sql): int|false
    {
        $this->record($sql);
        if (!$this->db->query($sql)) {
            return false;
        }
        return $this->db->affected_rows;
    }

    public function get_charset_collate(): string
    {
        return 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';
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
