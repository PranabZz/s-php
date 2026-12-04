<?php

namespace Sphp\Cli;

use PDO;
use Sphp\Core\Database;
use Throwable;

class DevDashboard
{
    private const MAX_LINES = 200;

    private const RESET = "\033[0m";
    private const BOLD = "\033[1m";
    private const DIM = "\033[2m";
    private const RED = "\033[31m";
    private const GREEN = "\033[32m";
    private const YELLOW = "\033[33m";
    private const BLUE = "\033[34m";
    private const MAGENTA = "\033[35m";
    private const CYAN = "\033[36m";
    private const WHITE = "\033[97m";
    private const BG_DARK = "\033[48;5;236m";
    private const BG_ACTIVE = "\033[44;97;1m";

    private string $rootDir;
    private ?Database $db;
    private string $host;
    private int $port;
    private string $queue;
    private int $tries;
    private int $sleep;
    private bool $plain;

    private bool $running = false;
    private bool $isTty = false;
    private bool $terminalRestored = false;
    private string $savedStty = '';
    private int $activeView = 1; // 1=All, 2=Server, 3=Queue, 4=Logs, 5=Usage
    private float $startedAt = 0.0;

    /** @var array<string, array{proc: resource, pipes: array<int, resource>, pid: int, running: bool, exitCode: ?int, startedAt: float}> */
    private array $procs = [];

    /** @var array<string, string> */
    private array $partialBuffers = [];

    /** @var array<string, list<array{text: string, color: string}>> */
    private array $buffers = [
        'server' => [],
        'queue' => [],
        'logs' => [],
    ];

    /** @var array<string, array{label: string, path: string, offset: int}> */
    private array $logFiles = [];

    private array $queueStats = ['pending' => 0, 'reserved' => 0, 'failed' => 0, 'ok' => true];
    private array $procUsage = []; // pid => ['cpu' => float, 'rss_mb' => float]
    private int $httpRequests = 0;
    private int $jobsDone = 0;
    private int $logCount = 0;

    public function __construct(
        string $rootDir,
        ?Database $db = null,
        string $host = '127.0.0.1',
        int $port = 8000,
        string $queue = 'default',
        int $tries = 3,
        int $sleep = 2,
        bool $plain = false,
    ) {
        $this->rootDir = rtrim($rootDir, '/');
        $this->db = $db;
        $this->host = $host;
        $this->port = $port;
        $this->queue = $queue;
        $this->tries = max(1, $tries);
        $this->sleep = max(1, $sleep);
        $this->plain = $plain;
        $this->startedAt = microtime(true);

        $this->initLogFiles();
    }

    public function run(): void
    {
        $this->startedAt = microtime(true);
        $this->running = true;
        $this->isTty = !$this->plain
            && function_exists('stream_isatty')
            && @stream_isatty(STDIN)
            && @stream_isatty(STDOUT);

        $this->registerSignals();
        register_shutdown_function(fn () => $this->shutdown());

        if ($this->isTty) {
            $this->enterTty();
        } else {
            $this->writePlain('dev', self::CYAN, "Starting S-PHP dev on http://{$this->host}:{$this->port} (queue={$this->queue})");
        }

        try {
            $this->startProcesses();
            $this->pollQueueStats();
            $this->pollProcessUsage();

            $lastMetricsAt = microtime(true);
            $dirty = true;

            while ($this->running) {
                $changed = $this->pollStreams();
                if ($this->pollLogFiles()) {
                    $changed = true;
                }

                $now = microtime(true);
                if (($now - $lastMetricsAt) >= 1.0) {
                    $this->refreshProcessStates();
                    $this->pollQueueStats();
                    $this->pollProcessUsage();
                    $lastMetricsAt = $now;
                    $changed = true;
                }

                if ($this->isTty && ($dirty || $changed)) {
                    [$cols, $rows] = $this->getTerminalSize();
                    fwrite(STDOUT, $this->renderFrame($cols, $rows));
                    $dirty = false;
                }
            }
        } finally {
            $this->shutdown();
        }
    }

    public function setActiveView(int $view): void
    {
        if ($view >= 1 && $view <= 5) {
            $this->activeView = $view;
        }
    }

    public function pushLine(string $panel, string $text, string $color = ''): void
    {
        if (!isset($this->buffers[$panel])) {
            return;
        }

        $clean = preg_replace('/[\x00-\x1F\x7F]/', '', $text) ?? $text;
        $this->buffers[$panel][] = ['text' => $clean, 'color' => $color];

        if (count($this->buffers[$panel]) > self::MAX_LINES) {
            array_shift($this->buffers[$panel]);
        }

        if (!$this->isTty && $this->running) {
            $this->writePlain($panel, $color, $clean);
        }
    }

    public function pollLogFiles(): bool
    {
        $changed = false;

        foreach ($this->logFiles as &$file) {
            $path = $file['path'];
            clearstatcache(true, $path);
            if (!is_file($path)) {
                continue;
            }

            $size = (int) (@filesize($path) ?: 0);
            if ($size < $file['offset']) {
                $file['offset'] = 0;
            }
            if ($size === $file['offset']) {
                continue;
            }

            $fh = @fopen($path, 'rb');
            if (!$fh) {
                continue;
            }

            fseek($fh, $file['offset']);
            $chunk = fread($fh, $size - $file['offset']);
            fclose($fh);
            $file['offset'] = $size;

            if ($chunk === false || $chunk === '') {
                continue;
            }

            foreach (preg_split('/\r\n|\r|\n/', rtrim($chunk, "\r\n")) as $line) {
                if ($line === '') {
                    continue;
                }
                $this->logCount++;
                $color = $file['label'] === 'error' ? self::RED : self::CYAN;
                $this->pushLine('logs', "[{$file['label']}] {$line}", $color);
                $changed = true;
            }
        }
        unset($file);

        return $changed;
    }

    public function pollQueueStats(): void
    {
        if (!$this->db) {
            $this->queueStats['ok'] = false;
            return;
        }

        try {
            $pdo = $this->db->connection;
            $pending = (int) $pdo->query('SELECT COUNT(*) FROM jobs WHERE reserved_at IS NULL')->fetchColumn();
            $reserved = (int) $pdo->query('SELECT COUNT(*) FROM jobs WHERE reserved_at IS NOT NULL')->fetchColumn();
            $failed = (int) $pdo->query('SELECT COUNT(*) FROM failed_jobs')->fetchColumn();
            $this->queueStats = [
                'pending' => $pending,
                'reserved' => $reserved,
                'failed' => $failed,
                'ok' => true,
            ];
        } catch (Throwable) {
            $this->queueStats['ok'] = false;
        }
    }

    public function renderFrame(int $cols, int $rows): string
    {
        $cols = max(60, $cols);
        $rows = max(16, $rows);

        $lines = [];
        $lines[] = $this->renderHeaderBar($cols);
        $lines[] = $this->renderTabBar($cols);

        $bodyHeight = max(8, $rows - 3); // header + tabs + footer

        if ($this->activeView === 1) {
            $topH = intdiv($bodyHeight, 2);
            $botH = $bodyHeight - $topH;
            $leftW = intdiv($cols, 2);
            $rightW = $cols - $leftW;

            $serverBox = $this->renderBox(
                $this->serverTitle(),
                $this->buffers['server'],
                $leftW,
                $topH,
                self::CYAN,
                'Waiting for HTTP requests...'
            );
            $queueBox = $this->renderBox(
                $this->queueTitle(),
                $this->buffers['queue'],
                $rightW,
                $topH,
                self::MAGENTA,
                'Waiting for worker output...'
            );
            for ($i = 0; $i < $topH; $i++) {
                $lines[] = $serverBox[$i] . $queueBox[$i];
            }

            $logsBox = $this->renderBox(
                $this->logsTitle(),
                $this->buffers['logs'],
                $leftW,
                $botH,
                self::YELLOW,
                'No log entries yet (public/storage/logs/*.log)'
            );
            $usageBox = $this->renderBox(
                $this->usageTitle(),
                $this->buildUsageLines($rightW - 4),
                $rightW,
                $botH,
                self::GREEN,
                ''
            );
            for ($i = 0; $i < $botH; $i++) {
                $lines[] = $logsBox[$i] . $usageBox[$i];
            }
        } else {
            $single = match ($this->activeView) {
                2 => $this->renderBox($this->serverTitle(), $this->buffers['server'], $cols, $bodyHeight, self::CYAN, 'Waiting for HTTP requests...'),
                3 => $this->renderBox($this->queueTitle(), $this->buffers['queue'], $cols, $bodyHeight, self::MAGENTA, 'Waiting for worker output...'),
                4 => $this->renderBox($this->logsTitle(), $this->buffers['logs'], $cols, $bodyHeight, self::YELLOW, 'No log entries yet (public/storage/logs/*.log)'),
                default => $this->renderBox($this->usageTitle(), $this->buildUsageLines($cols - 4), $cols, $bodyHeight, self::GREEN, ''),
            };
            foreach ($single as $line) {
                $lines[] = $line;
            }
        }

        $lines[] = $this->renderFooterBar($cols);

        $out = "\033[H";
        foreach ($lines as $idx => $line) {
            $out .= $line . "\033[K" . ($idx < count($lines) - 1 ? "\n" : '');
        }
        return $out . "\033[J";
    }

    private function initLogFiles(): void
    {
        $logDir = $this->rootDir . '/public/storage/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0775, true);
        }

        $targets = [
            'error' => $logDir . '/error.log',
            'debug' => $logDir . '/debug.log',
        ];

        foreach ($targets as $label => $path) {
            if (!file_exists($path)) {
                @touch($path);
            }
            $size = is_file($path) ? (int) (@filesize($path) ?: 0) : 0;
            $offset = max(0, $size - 4096);
            $this->logFiles[$label] = [
                'label' => $label,
                'path' => $path,
                'offset' => $offset,
            ];
        }

        // Seed recent lines (if any) without double-counting tail offset
        $this->pollLogFiles();
    }

    private function startProcesses(): void
    {
        $errorLog = $this->rootDir . '/public/storage/logs/error.log';

        $this->spawnProcess('server', [
            PHP_BINARY,
            '-d', 'log_errors=1',
            '-d', 'error_log=' . $errorLog,
            '-S', "{$this->host}:{$this->port}",
            '-t', $this->rootDir . '/public',
        ], $this->rootDir . '/public');

        $this->spawnProcess('queue', [
            PHP_BINARY,
            '-d', 'log_errors=1',
            '-d', 'error_log=' . $errorLog,
            $this->rootDir . '/do',
            'work',
            '--queue=' . $this->queue,
            '--tries=' . $this->tries,
            '--sleep=' . $this->sleep,
        ], $this->rootDir);
    }

    private function spawnProcess(string $name, array $cmd, string $cwd): void
    {
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $descriptors = [
            0 => ['file', $null, 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $proc = @proc_open($cmd, $descriptors, $pipes, $cwd);
        if (!is_resource($proc)) {
            $this->pushLine($name, "Failed to start {$name} process.", self::RED);
            return;
        }

        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $status = proc_get_status($proc);
        $this->procs[$name] = [
            'proc' => $proc,
            'pipes' => [1 => $pipes[1], 2 => $pipes[2]],
            'pid' => (int) ($status['pid'] ?? 0),
            'running' => (bool) ($status['running'] ?? true),
            'exitCode' => null,
            'startedAt' => microtime(true),
        ];
    }

    private function stopProcesses(): void
    {
        foreach ($this->procs as $name => $info) {
            if (is_resource($info['proc'])) {
                @proc_terminate($info['proc'], defined('SIGTERM') ? SIGTERM : 15);
            }
        }

        // Wait up to 400ms for graceful exit before SIGKILL
        $deadline = microtime(true) + 0.4;
        while (microtime(true) < $deadline) {
            $anyRunning = false;
            foreach ($this->procs as $info) {
                if (is_resource($info['proc'])) {
                    $st = proc_get_status($info['proc']);
                    if ($st['running']) {
                        $anyRunning = true;
                    }
                }
            }
            if (!$anyRunning) {
                break;
            }
            usleep(25000);
        }

        foreach ($this->procs as $name => $info) {
            foreach ($info['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    @fclose($pipe);
                }
            }
            if (is_resource($info['proc'])) {
                $st = proc_get_status($info['proc']);
                if ($st['running']) {
                    @proc_terminate($info['proc'], defined('SIGKILL') ? SIGKILL : 9);
                }
                @proc_close($info['proc']);
            }
        }

        $this->procs = [];
        $this->partialBuffers = [];
    }

    private function restartProcesses(): void
    {
        $this->pushLine('server', 'Restarting server...', self::YELLOW);
        $this->pushLine('queue', 'Restarting worker...', self::YELLOW);
        $this->stopProcesses();
        $this->startProcesses();
    }

    private function pollStreams(): bool
    {
        $read = [];
        $map = [];

        if ($this->isTty && is_resource(STDIN)) {
            $read[] = STDIN;
        }

        foreach ($this->procs as $name => $info) {
            foreach ($info['pipes'] as $fd => $pipe) {
                if (is_resource($pipe) && !feof($pipe)) {
                    $read[] = $pipe;
                    $map[(int) $pipe] = [$name, $fd];
                }
            }
        }

        if (empty($read)) {
            usleep(100000);
            return false;
        }

        $write = null;
        $except = null;
        $ready = @stream_select($read, $write, $except, 0, 100000);
        if ($ready === false || $ready === 0) {
            return false;
        }

        $changed = false;
        foreach ($read as $stream) {
            if ($stream === STDIN) {
                $input = @fread(STDIN, 16);
                if ($input !== false && $input !== '') {
                    if ($this->handleInput($input)) {
                        $changed = true;
                    }
                }
                continue;
            }

            $key = (int) $stream;
            if (!isset($map[$key])) {
                continue;
            }

            [$name, $fd] = $map[$key];
            $chunk = @fread($stream, 8192);
            if ($chunk === false || $chunk === '') {
                continue;
            }

            $bufKey = "{$name}:{$fd}";
            $data = ($this->partialBuffers[$bufKey] ?? '') . $chunk;
            $parts = preg_split('/\r\n|\r|\n/', $data);
            $this->partialBuffers[$bufKey] = (string) array_pop($parts);

            foreach ($parts as $line) {
                if ($line === '') {
                    continue;
                }
                $this->ingestProcessLine($name, $line);
                $changed = true;
            }
        }

        return $changed;
    }

    private function ingestProcessLine(string $name, string $line): void
    {
        if ($name === 'server') {
            if (preg_match('/\s(Accepted|Closing)$/', $line)) {
                return;
            }

            $color = self::DIM;
            if (preg_match('/\[(\d{3})\]:\s*(.+)$/', $line, $m)) {
                $this->httpRequests++;
                $code = (int) $m[1];
                $color = match (true) {
                    $code >= 500 => self::RED,
                    $code >= 400 => self::YELLOW,
                    $code >= 300 => self::CYAN,
                    default => self::GREEN,
                };
                $line = date('H:i:s') . " [{$code}] {$m[2]}";
            } elseif (str_contains($line, 'Development Server')) {
                $color = self::GREEN;
            } elseif (stripos($line, 'error') !== false || stripos($line, 'fatal') !== false) {
                $color = self::RED;
            }

            $this->pushLine('server', $line, $color);
            return;
        }

        if ($name === 'queue') {
            $color = '';
            if (str_contains($line, 'Done job #')) {
                $this->jobsDone++;
                $color = self::GREEN;
            } elseif (str_contains($line, 'Retrying job #')) {
                $color = self::YELLOW;
            } elseif (str_contains($line, 'Failed job #')) {
                $color = self::RED;
            } elseif (str_contains($line, 'Listening on queue')) {
                $color = self::CYAN;
            }

            $this->pushLine('queue', $line, $color);
        }
    }

    private function handleInput(string $input): bool
    {
        $changed = false;
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $ch = $input[$i];
            if ($ch === 'q' || $ch === 'Q' || $ch === "\x03") {
                $this->running = false;
                return true;
            }
            if ($ch >= '1' && $ch <= '5') {
                $this->activeView = (int) $ch;
                $changed = true;
            } elseif ($ch === 'r' || $ch === 'R') {
                $this->restartProcesses();
                $changed = true;
            } elseif ($ch === 'c' || $ch === 'C') {
                if ($this->activeView === 1) {
                    $this->buffers['server'] = [];
                    $this->buffers['queue'] = [];
                    $this->buffers['logs'] = [];
                } elseif ($this->activeView === 2) {
                    $this->buffers['server'] = [];
                } elseif ($this->activeView === 3) {
                    $this->buffers['queue'] = [];
                } elseif ($this->activeView === 4) {
                    $this->buffers['logs'] = [];
                }
                $changed = true;
            }
        }

        return $changed;
    }

    private function refreshProcessStates(): void
    {
        foreach ($this->procs as $name => &$info) {
            if (!is_resource($info['proc'])) {
                $info['running'] = false;
                continue;
            }
            $st = proc_get_status($info['proc']);
            $wasRunning = $info['running'];
            $info['running'] = (bool) $st['running'];
            if (!$st['running'] && $info['exitCode'] === null) {
                $info['exitCode'] = (int) $st['exitcode'];
                if ($wasRunning) {
                    $this->pushLine($name, "Process exited with code {$info['exitCode']}. Press [r] to restart.", self::RED);
                }
            }
        }
        unset($info);
    }

    private function pollProcessUsage(): void
    {
        $pids = [getmypid()];
        foreach ($this->procs as $info) {
            if ($info['running'] && $info['pid'] > 0) {
                $pids[] = $info['pid'];
            }
        }

        $pids = array_values(array_unique(array_filter($pids)));
        $this->procUsage = [];

        if (PHP_OS_FAMILY !== 'Windows' && !empty($pids)) {
            $pidArg = implode(',', array_map('intval', $pids));
            // ponytail: single ps call for cross-platform macOS/Linux CPU+RSS; falls back to PHP memory stats if ps is restricted
            $out = @shell_exec("ps -o pid=,pcpu=,rss= -p {$pidArg} 2>/dev/null");
            if (is_string($out) && trim($out) !== '') {
                foreach (preg_split('/\r\n|\r|\n/', trim($out)) as $line) {
                    if (preg_match('/^\s*(\d+)\s+([0-9.]+)\s+(\d+)/', $line, $m)) {
                        $this->procUsage[(int) $m[1]] = [
                            'cpu' => (float) $m[2],
                            'rss_mb' => round(((int) $m[3]) / 1024, 1),
                        ];
                    }
                }
            }
        }
    }

    /**
     * @return list<array{text: string, color: string}>
     */
    private function buildUsageLines(int $innerWidth): array
    {
        $lines = [];
        $load = function_exists('sys_getloadavg') ? @sys_getloadavg() : false;
        $loadStr = is_array($load)
            ? sprintf('%.2f  %.2f  %.2f', $load[0], $load[1], $load[2])
            : 'n/a';

        $driver = 'n/a';
        if ($this->db) {
            try {
                $driver = (string) $this->db->connection->getAttribute(PDO::ATTR_DRIVER_NAME);
            } catch (Throwable) {
            }
        }

        $barWidth = $innerWidth >= 54 ? 12 : ($innerWidth >= 42 ? 8 : 0);

        $lines[] = ['text' => 'PROCESSES', 'color' => self::BOLD . self::WHITE];
        foreach (['server', 'queue'] as $name) {
            $info = $this->procs[$name] ?? null;
            $up = $info && $info['running'];
            $pid = $info ? $info['pid'] : 0;
            $u = $this->procUsage[$pid] ?? null;

            $status = $up ? 'UP  ' : 'DOWN';
            $cpu = $u ? sprintf('%5.1f%%', $u['cpu']) : '   n/a';
            $ram = $u ? sprintf('%5.1fMB', $u['rss_mb']) : '    n/a';
            $bar = $barWidth > 0 ? ' ' . $this->bar($u ? $u['cpu'] : 0.0, 100.0, $barWidth) : '';

            $lines[] = [
                'text' => sprintf('%-6s %s pid:%-6d CPU %s%s  RAM %s', $name, $status, $pid, $cpu, $bar, $ram),
                'color' => $up ? self::GREEN : self::RED,
            ];
        }

        $myMem = round(memory_get_usage(true) / 1048576, 1);
        $myPeak = round(memory_get_peak_usage(true) / 1048576, 1);
        $lines[] = [
            'text' => sprintf('%-6s UP   pid:%-6d MEM %5.1fMB (peak %.1fMB)', 'dev', getmypid(), $myMem, $myPeak),
            'color' => self::CYAN,
        ];

        $lines[] = ['text' => '', 'color' => ''];
        $lines[] = ['text' => 'SYSTEM & ACTIVITY', 'color' => self::BOLD . self::WHITE];
        $lines[] = [
            'text' => sprintf('PHP %s · DB %s · Uptime %s', PHP_VERSION, $driver, $this->formatUptime()),
            'color' => self::DIM,
        ];
        $lines[] = ['text' => "Load avg (1m 5m 15m): {$loadStr}", 'color' => ''];
        $lines[] = [
            'text' => sprintf(
                'HTTP reqs: %d  ·  Jobs done: %d  ·  Logs: %d',
                $this->httpRequests,
                $this->jobsDone,
                $this->logCount
            ),
            'color' => self::WHITE,
        ];

        $qStatus = $this->queueStats['ok']
            ? sprintf(
                'Queue [%s]: %d pending · %d reserved · %d failed',
                $this->queue,
                $this->queueStats['pending'],
                $this->queueStats['reserved'],
                $this->queueStats['failed']
            )
            : "Queue [{$this->queue}]: unavailable (run php do migrate)";

        $lines[] = [
            'text' => $qStatus,
            'color' => $this->queueStats['failed'] > 0 ? self::RED : self::MAGENTA,
        ];

        return $lines;
    }

    private function renderHeaderBar(int $cols): string
    {
        $srvUp = ($this->procs['server']['running'] ?? false);
        $qUp = ($this->procs['queue']['running'] ?? false);

        $srvDot = ($srvUp ? self::GREEN . '●' : self::RED . '○') . self::RESET . self::BG_DARK;
        $qDot = ($qUp ? self::GREEN . '●' : self::RED . '○') . self::RESET . self::BG_DARK;

        $left = " S-PHP DEV  http://{$this->host}:{$this->port}  ";
        $mid = "{$srvDot} server :{$this->port}  {$qDot} queue [{$this->queue}]  jobs:{$this->queueStats['pending']}  failed:{$this->queueStats['failed']}";
        $right = 'up ' . $this->formatUptime() . ' ';

        $plainLen = mb_strwidth($left, 'UTF-8')
            + mb_strwidth($this->stripAnsi($mid), 'UTF-8')
            + mb_strwidth($right, 'UTF-8');

        $gap = max(1, $cols - $plainLen);
        $line = self::BG_DARK . self::BOLD . self::WHITE . $left . self::RESET . self::BG_DARK . $mid . str_repeat(' ', $gap) . self::DIM . $right . self::RESET;

        return $this->fitVisible($line, $cols);
    }

    private function renderTabBar(int $cols): string
    {
        $tabs = [
            1 => '1 All',
            2 => '2 Server',
            3 => '3 Queue',
            4 => '4 Logs',
            5 => '5 Usage',
        ];

        $out = ' ';
        foreach ($tabs as $num => $label) {
            if ($num === $this->activeView) {
                $out .= self::BG_ACTIVE . " {$label} " . self::RESET . ' ';
            } else {
                $out .= self::DIM . " [{$label}] " . self::RESET . ' ';
            }
        }

        return $this->fitVisible($out, $cols);
    }

    private function renderFooterBar(int $cols): string
    {
        $text = ' [1-5] Switch panel   [r] Restart   [c] Clear   [q / Ctrl+C] Quit';
        $padded = $this->padPlain($text, $cols);
        return self::BG_DARK . self::DIM . $padded . self::RESET;
    }

    /**
     * @param list<array{text: string, color: string}> $entries
     * @return list<string>
     */
    private function renderBox(
        string $title,
        array $entries,
        int $width,
        int $height,
        string $borderColor,
        string $emptyMessage,
    ): array {
        $width = max(10, $width);
        $height = max(3, $height);
        $innerW = $width - 2;
        $innerH = $height - 2;

        $titleText = ' ' . $this->truncatePlain($title, max(1, $innerW - 3)) . ' ';
        $titleLen = mb_strwidth($titleText, 'UTF-8');
        $rightFill = max(0, $innerW - 1 - $titleLen);

        $rows = [];
        $rows[] = $borderColor . '┌─' . self::BOLD . $titleText . self::RESET . $borderColor . str_repeat('─', $rightFill) . '┐' . self::RESET;

        $visible = array_slice($entries, -$innerH);
        if (empty($visible) && $emptyMessage !== '') {
            $visible = [['text' => $emptyMessage, 'color' => self::DIM]];
        }

        for ($i = 0; $i < $innerH; $i++) {
            $entry = $visible[$i] ?? null;
            if ($entry === null) {
                $content = str_repeat(' ', $innerW);
            } else {
                $padded = $this->padPlain(' ' . $entry['text'], $innerW);
                $content = $entry['color'] !== '' ? ($entry['color'] . $padded . self::RESET) : $padded;
            }
            $rows[] = $borderColor . '│' . self::RESET . $content . $borderColor . '│' . self::RESET;
        }

        $rows[] = $borderColor . '└' . str_repeat('─', $innerW) . '┘' . self::RESET;

        return $rows;
    }

    private function serverTitle(): string
    {
        $up = ($this->procs['server']['running'] ?? false);
        $pid = $this->procs['server']['pid'] ?? 0;
        $state = $up ? 'UP' : 'DOWN';
        return "SERVER ({$state} · pid {$pid} · {$this->httpRequests} reqs)";
    }

    private function queueTitle(): string
    {
        $up = ($this->procs['queue']['running'] ?? false);
        $pid = $this->procs['queue']['pid'] ?? 0;
        $state = $up ? 'UP' : 'DOWN';
        return "QUEUE ({$state} · pid {$pid} · {$this->queueStats['pending']} pending · {$this->queueStats['failed']} failed)";
    }

    private function logsTitle(): string
    {
        return "LOGS (error.log · debug.log · {$this->logCount} lines)";
    }

    private function usageTitle(): string
    {
        return 'USAGE (PHP ' . PHP_VERSION . ' · up ' . $this->formatUptime() . ')';
    }

    private function bar(float $value, float $max, int $width): string
    {
        $ratio = $max > 0 ? min(1.0, max(0.0, $value / $max)) : 0.0;
        $filled = (int) round($ratio * $width);
        return str_repeat('█', $filled) . str_repeat('░', max(0, $width - $filled));
    }

    private function formatUptime(): string
    {
        $sec = max(0, (int) floor(microtime(true) - $this->startedAt));
        return sprintf('%02d:%02d:%02d', intdiv($sec, 3600), intdiv($sec % 3600, 60), $sec % 60);
    }

    private function truncatePlain(string $text, int $width): string
    {
        if (mb_strwidth($text, 'UTF-8') <= $width) {
            return $text;
        }
        return $width <= 3
            ? mb_strimwidth($text, 0, $width, '', 'UTF-8')
            : mb_strimwidth($text, 0, $width, '...', 'UTF-8');
    }

    private function padPlain(string $text, int $width): string
    {
        $truncated = $this->truncatePlain($text, $width);
        $pad = max(0, $width - mb_strwidth($truncated, 'UTF-8'));
        return $truncated . str_repeat(' ', $pad);
    }

    private function stripAnsi(string $text): string
    {
        return preg_replace('/\033\[[0-9;]*m/', '', $text) ?? $text;
    }

    private function fitVisible(string $ansiText, int $width): string
    {
        $len = mb_strwidth($this->stripAnsi($ansiText), 'UTF-8');
        if ($len > $width) {
            return $this->padPlain($this->stripAnsi($ansiText), $width);
        }
        return $ansiText . str_repeat(' ', $width - $len);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function getTerminalSize(): array
    {
        $size = trim((string) @shell_exec('stty size 2>/dev/null'));
        if (preg_match('/^(\d+)\s+(\d+)$/', $size, $m)) {
            return [(int) $m[2], (int) $m[1]];
        }

        $cols = (int) (getenv('COLUMNS') ?: trim((string) @shell_exec('tput cols 2>/dev/null')) ?: 100);
        $rows = (int) (getenv('LINES') ?: trim((string) @shell_exec('tput lines 2>/dev/null')) ?: 30);

        return [max(60, $cols), max(16, $rows)];
    }

    private function enterTty(): void
    {
        $this->savedStty = trim((string) @shell_exec('stty -g 2>/dev/null'));
        @shell_exec('stty -icanon -echo min 0 time 0 2>/dev/null');
        if (is_resource(STDIN)) {
            stream_set_blocking(STDIN, false);
        }
        fwrite(STDOUT, "\033[?1049h\033[?25l");
    }

    private function restoreTerminal(): void
    {
        if (!$this->isTty || $this->terminalRestored) {
            return;
        }
        $this->terminalRestored = true;
        fwrite(STDOUT, "\033[?25h\033[?1049l");
        if ($this->savedStty !== '') {
            @shell_exec('stty ' . escapeshellarg($this->savedStty) . ' 2>/dev/null');
        }
    }

    private function shutdown(): void
    {
        $this->running = false;
        $this->stopProcesses();
        $this->restoreTerminal();
    }

    private function registerSignals(): void
    {
        if (!function_exists('pcntl_async_signals') || !function_exists('pcntl_signal')) {
            return;
        }
        pcntl_async_signals(true);
        $stop = function (): void {
            $this->running = false;
        };
        pcntl_signal(SIGINT, $stop);
        pcntl_signal(SIGTERM, $stop);
    }

    private function writePlain(string $panel, string $color, string $message): void
    {
        $tag = strtoupper($panel);
        $prefix = $color !== '' ? "{$color}[{$tag}]" . self::RESET : "[{$tag}]";
        fwrite(STDOUT, "{$prefix} {$message}\n");
    }
}
