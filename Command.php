<?php

/**
 * Command Line Interface Handler
 *  Given by GPT and modified by Pranab
 *
 * Handles CLI commands for creating files and running server processes
 */
class Command
{
    /**
     * Available system commands
     * 
     * @var array<string, string>
     */
    private array $commands = [
        'migrate' => 'php ' . __DIR__ . '/app/Database/init.php',
        'migrate:fresh' => 'php ' . __DIR__ . '/app/Database/init.php --fresh',
        'fresh' => 'php ' . __DIR__ . '/app/Database/init.php --fresh'
    ];


    /**
     * Available file creation commands
     * 
     * @var array<string, array>
     */
    private array $fileCommands = [
        'views' => [
            'path' => 'app/views/{name}.php',
            'template' => '<!-- View File: {basename} -->',
            'type' => null,
            'namespace' => null
        ],
        'migration' => [
            'path' => 'app/Database/{date}_{name}.sql',
            'template' => '--Your sql code',
            'type' => null,
            'namespace' => null
        ],
        'controller' => [
            'path' => 'app/Controllers/{name}.php',
            'type' => 'Controller',
            'namespace' => 'App\\Controllers',
            'baseClass' => 'Sphp\\Core\\Controller'
        ],
        'middleware' => [
            'path' => 'app/Middleware/{name}.php',
            'type' => 'Middleware',
            'namespace' => 'App\\Middleware',
            'baseClass' => null
        ],
        'model' => [
            'path' => 'app/Models/{name}.php',
            'type' => 'Model',
            'namespace' => 'App\\Models',
            'baseClass' => 'Sphp\\Core\\Models'
        ],
        'job' => [
            'path' => 'app/Jobs/{name}.php',
            'type' => 'Job',
            'namespace' => 'App\\Jobs',
            'baseClass' => 'Sphp\\Queue\\JobInterface'
        ]
    ];

    /**
     * Execute the requested command
     * 
     * @param string $input Command string from CLI
     * @return void
     */
    public function execute(string $input): void
    {
        $parts = explode(' ', trim($input));
        $type = $parts[0] ?? null;
        $name = $parts[1] ?? null;

        if (empty($type)) {
            $this->showError("Invalid command! Use: php do [command] [name]");
            return;
        }

        if ($type === 'help') {
            $this->showHelp();
            return;
        }

        if ($type === 'up') {
            $this->runDevDashboard(array_slice($parts, 1));
            return;
        }

        if ($type === 'work') {
            $this->runWorker(array_slice($parts, 1));
            return;
        }

        if ($type === 'queue:failed') {
            $this->listFailedJobs();
            return;
        }

        if ($type === 'queue:retry') {
            $this->retryFailedJobs($name);
            return;
        }

        if ($type === 'queue:flush') {
            $this->flushFailedJobs();
            return;
        }

        if ($type === 'migrate' && $name === 'fresh') {
            $this->runCommand('migrate:fresh');
            return;
        }

        if (isset($this->commands[$type])) {
            $this->runCommand($type);
            return;
        }

        if (isset($this->fileCommands[$type])) {
            $this->createFile($type, $name);
            return;
        }

        $this->showError("Command not found. Type 'php do help' to see available commands.");
    }

    private function parseOptions(array $args, array $defaults): array
    {
        foreach ($args as $arg) {
            if (!str_starts_with($arg, '--')) {
                continue;
            }
            $raw = substr($arg, 2);
            if (str_contains($raw, '=')) {
                [$key, $val] = explode('=', $raw, 2);
                if (array_key_exists($key, $defaults) && !is_bool($defaults[$key])) {
                    $defaults[$key] = is_int($defaults[$key]) ? (int) $val : $val;
                }
            } elseif (array_key_exists($raw, $defaults) && is_bool($defaults[$raw])) {
                $defaults[$raw] = true;
            }
        }
        return $defaults;
    }

    private function runDevDashboard(array $args): void
    {
        $options = $this->parseOptions($args, [
            'host' => '127.0.0.1',
            'port' => (int) env('APP_PORT', 8000),
            'queue' => 'default',
            'tries' => 3,
            'sleep' => 2,
            'plain' => false,
        ]);

        $db = null;
        try {
            $db = app('db');
        } catch (\Throwable) {
        }

        $dashboard = new \Sphp\Cli\DevDashboard(
            rootDir: __DIR__,
            db: $db,
            host: $options['host'],
            port: $options['port'] > 0 ? $options['port'] : 8000,
            queue: $options['queue'],
            tries: $options['tries'],
            sleep: $options['sleep'],
            plain: $options['plain'],
        );
        $dashboard->run();
    }

    private function runWorker(array $args): void
    {
        $options = $this->parseOptions($args, [
            'queue' => 'default',
            'tries' => 3,
            'sleep' => 2,
            'backoff' => 5,
            'retry-after' => 90,
            'once' => false,
            'stop-when-empty' => false,
        ]);

        $worker = new \Sphp\Queue\Worker(app('db'));
        $worker->run(
            queue: $options['queue'],
            maxTries: $options['tries'],
            sleep: $options['sleep'],
            backoff: $options['backoff'],
            retryAfter: $options['retry-after'],
            once: $options['once'],
            stopWhenEmpty: $options['stop-when-empty'],
        );
    }

    private function listFailedJobs(): void
    {
        $jobs = (new \Sphp\Queue\JobModel(app('db')))->listFailed();
        if (empty($jobs)) {
            $this->showInfo('No failed jobs found.');
            return;
        }

        foreach ($jobs as $row) {
            $decoded = json_decode((string) ($row['payload'] ?? ''), true);
            $jobClass = is_array($decoded) ? ($decoded['job'] ?? 'Unknown') : 'Invalid JSON';
            $firstErr = strtok((string) ($row['exception'] ?? ''), "\n") ?: '';
            echo sprintf(
                "#%-4s [%s] %s (%s)\n      %s\n",
                $row['id'],
                $row['queue'] ?? 'default',
                $jobClass,
                $row['failed_at'] ?? '',
                $firstErr
            );
        }
    }

    private function retryFailedJobs(?string $target): void
    {
        if ($target === null || $target === '') {
            $this->showError('Usage: php do queue:retry [id|all]');
            return;
        }

        $model = new \Sphp\Queue\JobModel(app('db'));
        $id = strtolower($target) === 'all' ? null : (int) $target;
        if ($id !== null && $id <= 0) {
            $this->showError('Provide a valid numeric job ID or "all".');
            return;
        }

        $count = $model->retryFailed($id);
        if ($count === 0) {
            $this->showInfo('No matching failed jobs to retry.');
            return;
        }

        $this->showSuccess("Re-queued {$count} failed job(s).");
    }

    private function flushFailedJobs(): void
    {
        $count = (new \Sphp\Queue\JobModel(app('db')))->flushFailed();
        $this->showSuccess("Cleared {$count} failed job(s).");
    }

    /**
     * Run system command
     * 
     * @param string $cmd Command key
     * @return void
     */
    private function runCommand(string $cmd): void
    {
        $this->showSuccess("Running: " . $this->commands[$cmd]);
        // Use passthru to show command output in real-time
        passthru($this->commands[$cmd]);
    }

    /**
     * Create file based on command type
     * 
     * @param string $type File type to create
     * @param string|null $name Name/path for the file
     * @return void
     */
    private function createFile(string $type, ?string $name): void
    {
        if (empty($name)) {
            $this->showError("Missing name parameter! Use: php do {$type} [name]");
            return;
        }

        $config = $this->fileCommands[$type];
        $date = date('YmdHis');
        $filePath = str_replace('{date}', $date, $config['path']);

        $filePath = str_replace('{name}', $name, $filePath);
        $fullPath = $this->getFullPath($filePath);
        $dirPath = dirname($fullPath);

        // Create directory structure if needed
        if (!is_dir($dirPath)) {
            if (!mkdir($dirPath, 0777, true)) {
                $this->showError("Failed to create directory: {$dirPath}");
                return;
            }
            $this->showInfo("Created directory: {$dirPath}");
        }

        // Check if file already exists
        if (file_exists($fullPath)) {
            $this->showInfo("File already exists: {$fullPath}");
            return;
        }

        // Generate content based on type
        if ($type === 'views' || $type === 'migration') {
            $basename = basename($name);
            $content = str_replace('{basename}', $basename, $config['template']);
        } else {
            list($namespace, $className, $baseClassName, $baseClassFullName) = $this->resolveNamespace($name, $config);
            $content = $this->generateClassContent($namespace, $className, $baseClassName, $baseClassFullName, $config['type']);
        }

        // Write file
        if (file_put_contents($fullPath, $content) === false) {
            $this->showError("Failed to write file: {$fullPath}");
            return;
        }

        $this->showSuccess("Created {$type} file: {$fullPath}");
    }

    /**
     * Resolve namespace and class information based on path
     * 
     * @param string $path Path containing class name and potential subnamespace
     * @param array $config Configuration for the file type
     * @return array Array containing [namespace, className, baseClassName, baseClassFullName]
     */
    private function resolveNamespace(string $path, array $config): array
    {
        // Extract class name from path
        $className = basename($path);

        // Check if path contains directories (indicating a sub-namespace)
        $pathParts = explode('/', $path);
        $className = array_pop($pathParts); // Remove and get the last part (class name)

        // Default namespace is the base one from config
        $namespace = $config['namespace'];

        // If we have subdirectories, extend the namespace
        if (!empty($pathParts)) {
            $subNamespace = implode('\\', array_map('ucfirst', $pathParts));
            $namespace .= '\\' . $subNamespace;
        }
        // Get base class information
        $baseClassFullName = $config['baseClass'] ?? null;
        $baseClassName = null;
        if ($baseClassFullName) {
            $baseClassParts = explode('\\', $baseClassFullName);
            $baseClassName = end($baseClassParts);
        }
        return [$namespace, $className, $baseClassName, $baseClassFullName];
    }

    /**
     * Generate class content with namespace and use statements
     * 
     * @param string $namespace Namespace for the class
     * @param string $className Class name
     * @param string|null $baseClassName Parent class name (short)
     * @param string|null $baseClassFullName Parent class full name with namespace
     * @param string $type Class type
     * @return string Generated class content
     */
    private function generateClassContent(string $namespace, string $className, ?string $baseClassName, ?string $baseClassFullName, string $type): string
    {
        if ($type === 'Job') {
            $content = "<?php\n\nnamespace {$namespace};\n\n";
            $content .= "use {$baseClassFullName};\n\n";
            $content .= "class {$className} implements {$baseClassName}\n{\n    public function __construct()\n    {\n    }\n\n    public function handle(): void\n    {\n        // TODO: Implement job logic\n    }\n}\n";
            return $content;
        }

        if ($type === 'Middleware') {
            return "<?php\n\nnamespace {$namespace};\n\nclass {$className}\n{\n    public function handle(): mixed\n    {\n        return true;\n    }\n}\n";
        }

        $content = "<?php\n\nnamespace {$namespace};\n\n";
        $content .= "use {$baseClassFullName};\n\n";
        $content .= "/**\n * {$className} {$type}\n */\nclass {$className} extends {$baseClassName}\n{\n    // TODO: Implement {$type} functionality\n}\n";
        return $content;
    }

    /**
     * Get full file path
     * 
     * @param string $path Relative path
     * @return string Absolute path
     */
    private function getFullPath(string $path): string
    {
        return rtrim(__DIR__, '/') . '/' . ltrim($path, '/');
    }

    /**
     * Show help information
     * 
     * @return void
     */
    private function showHelp(): void
    {
        echo "📌 Available Commands:\n";
        echo "🔹 php do up               → Start dev dashboard: server, queue, logs, usage (--port=8000 --queue=default --plain)\n";
        echo "🔹 php do work             → Run job worker (--queue=default --tries=3 --sleep=2 --backoff=5 --once --stop-when-empty)\n";
        echo "🔹 php do queue:failed     → List failed jobs\n";
        echo "🔹 php do queue:retry id   → Retry a failed job (or 'all')\n";
        echo "🔹 php do queue:flush      → Delete all failed jobs\n";
        echo "🔹 php do migrate          → Run database migrations\n";
        echo "🔹 php do migrate:fresh    → Drop all tables and re-run all migrations\n";
        echo "🔹 php do views path       → Create a view file (e.g., 'do views home/index')\n";
        echo "🔹 php do controller Name  → Create a controller (e.g., 'do controller User' or 'do controller Admin/User')\n";
        echo "🔹 php do middleware Name  → Create a middleware\n";
        echo "🔹 php do model Name       → Create a model\n";
        echo "🔹 php do job Name         → Create a job class (e.g., 'do job SendWelcomeMail')\n";
        echo "🔹 php do help             → Show this help menu\n";
        echo "🔹 php do migration Name   → Create a migration file\n";
    }

    /**
     * Show success message
     * 
     * @param string $message Message to display
     * @return void
     */
    private function showSuccess(string $message): void
    {
        echo "🚀 {$message}\n";
    }

    /**
     * Show information message
     * 
     * @param string $message Message to display
     * @return void
     */
    private function showInfo(string $message): void
    {
        echo "ℹ️ {$message}\n";
    }

    /**
     * Show error message
     * 
     * @param string $message Message to display
     * @return void
     */
    private function showError(string $message): void
    {
        echo "❌ {$message}\n";
    }
}