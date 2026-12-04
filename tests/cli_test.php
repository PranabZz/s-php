<?php

require_once __DIR__ . '/../Command.php';

$root = realpath(__DIR__ . '/..');
$name = 'CliTmpItems';
$table = 'cli_tmp_items';

$modelPath = "{$root}/app/Models/{$name}.php";
$controllerPath = "{$root}/app/Controllers/{$name}Controller.php";
$viewDir = "{$root}/app/views/{$table}";
$viewPath = "{$viewDir}/index.php";

$beforeMigrations = glob("{$root}/app/Database/*_create_{$table}.sql") ?: [];

try {
    $cmd = new Command();
    ob_start();
    $cmd->execute("resource {$name}");
    $output = (string) ob_get_clean();

    $afterMigrations = glob("{$root}/app/Database/*_create_{$table}.sql") ?: [];
    $newMigrations = array_values(array_diff($afterMigrations, $beforeMigrations));

    assert(count($newMigrations) === 1, 'Expected 1 generated SQL migration');
    assert(file_exists($modelPath), 'Expected generated model file');
    assert(file_exists($controllerPath), 'Expected generated controller file');
    assert(file_exists($viewPath), 'Expected generated view file');

    $modelCode = (string) file_get_contents($modelPath);
    assert(str_contains($modelCode, "protected \$table = '{$table}';"), 'Model must declare snake_case $table');
    assert(str_contains($modelCode, 'protected $fillables = [];'), 'Model must declare $fillables');

    $viewCode = (string) file_get_contents($viewPath);
    assert(str_contains($viewCode, "@layout('main', ['title' => 'Cli Tmp Items'])"), 'View must include @layout with title');
    assert(str_contains($viewCode, "@component('toaster')"), 'View must include toaster component');

    foreach ([$modelPath, $controllerPath] as $phpFile) {
        exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($phpFile) . ' 2>&1', $lintOut, $lintCode);
        assert($lintCode === 0, "PHP lint failed for {$phpFile}: " . implode("\n", $lintOut));
    }

    assert(str_contains($output, 'php do migrate'), 'Resource output should include next-step hint');
    echo "OK: CLI resource scaffolding checks passed.\n";
} finally {
    foreach (glob("{$root}/app/Database/*_create_{$table}.sql") ?: [] as $m) {
        if (!in_array($m, $beforeMigrations, true)) {
            @unlink($m);
        }
    }
    @unlink($modelPath);
    @unlink($controllerPath);
    @unlink($viewPath);
    if (is_dir($viewDir)) {
        @rmdir($viewDir);
    }
}
