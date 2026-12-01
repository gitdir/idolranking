<?php

declare(strict_types=1);

// Run from the Laravel checkout. The backup action can also be streamed over SSH.
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function databaseClient(string $program, array $options, $input): void
{
    $connection = DB::connection()->getConfig();
    if (!in_array($connection['driver'], ['mysql', 'mariadb'], true) || !is_string($connection['host'])) {
        throw new RuntimeException('Expected the existing MariaDB connection.');
    }
    $command = [
        $program, '--no-defaults', '--default-character-set=utf8mb4',
        '--host='.$connection['host'], '--port='.$connection['port'],
        '--user='.$connection['username'], ...$options, '--', $connection['database'],
    ];
    if (!empty($connection['unix_socket'])) {
        array_splice($command, 2, 0, ['--socket='.$connection['unix_socket']]);
    }
    $sslCa = $connection['options'][PDO::MYSQL_ATTR_SSL_CA] ?? null;
    if (is_string($sslCa) && $sslCa !== '') {
        array_splice($command, 2, 0, ['--ssl-ca='.$sslCa, '--ssl-verify-server-cert']);
    }
    $process = proc_open($command, [$input, STDOUT, STDERR], $pipes, null, [
        'PATH' => '/usr/bin:/bin',
        'MYSQL_PWD' => (string) $connection['password'],
    ]);
    if (!is_resource($process) || proc_close($process) !== 0) {
        throw new RuntimeException('MariaDB client failed.');
    }
}

try {
    $action = $argv[1] ?? '';
    if ($action === 'drain') {
        if (!$app->isDownForMaintenance() || config('queue.default') !== 'sync'
            || config('app.maintenance.driver') !== 'file') {
            throw new RuntimeException('Coordinated releases require file maintenance mode and the synchronous queue.');
        }
        $events = $app->make(Illuminate\Console\Scheduling\Schedule::class)->events();
        foreach ($events as $event) {
            if ($event->evenInMaintenanceMode || $event->runInBackground) {
                throw new RuntimeException('The active scheduler has events that cannot be drained safely.');
            }
        }
        for ($attempt = 0; $attempt < 120; $attempt++) {
            $processes = [];
            exec('ps -u '.(int) getmyuid().' -o args=', $processes, $status);
            if ($status !== 0) {
                throw new RuntimeException('Could not inspect scheduled processes.');
            }
            if (!preg_grep('/\bartisan\s+(?:schedule:(?:run|work)|queue:(?:work|listen))\b/', $processes)) {
                fwrite(STDOUT, "Existing scheduler and queue processes drained.\n");
                exit(0);
            }
            sleep(2);
        }
        throw new RuntimeException('A scheduler or queue process did not drain.');
    }

    if ($action === 'backup') {
        databaseClient('/usr/bin/mariadb-dump', [
            '--single-transaction', '--quick', '--routines', '--triggers', '--events',
            '--hex-blob', '--no-tablespaces',
        ], ['file', '/dev/null', 'r']);
        exit(0);
    }

    if (!in_array($action, ['check', 'apply'], true) || count($argv) !== 4) {
        throw new RuntimeException('Invalid database release arguments.');
    }
    [, , $path, $checksum] = $argv;
    $name = basename($path);
    if (!preg_match('/^\d{8}_\d{3}_[a-z0-9_]+\.sql$/D', $name)
        || !preg_match('/^[a-f0-9]{64}$/D', $checksum)
        || !is_file($path) || is_link($path) || hash_file('sha256', $path) !== $checksum) {
        throw new RuntimeException('Release SQL filename or checksum is invalid.');
    }
    if (DB::table('schema_patch_history')->where('patch_name', $name)->exists()) {
        throw new RuntimeException('The release patch is already recorded.');
    }
    if ($action === 'apply') {
        databaseClient('/usr/bin/mariadb', ['--batch', '--binary-mode'], ['file', $path, 'r']);
        DB::table('schema_patch_history')->insert([
            'patch_name' => $name,
            'applied_by' => 'codex-deploy',
            'notes' => 'Coordinated release SHA-256 '.$checksum,
        ]);
        fwrite(STDOUT, "Applied and recorded $name ($checksum).\n");
    }
} catch (Throwable) {
    fwrite(STDERR, "Database release action failed. Inspect the schema and patch ledger before retrying.\n");
    exit(1);
}
