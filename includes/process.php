<?php

/** Run a local command without a shell, with bounded logs and a hard timeout. */
function echo_run_process(array $command, string $cwd, int $timeoutSeconds = 120, int $maxOutputBytes = 1048576): array
{
    if (!$command || !is_dir($cwd) || $timeoutSeconds < 1 || $maxOutputBytes < 1) {
        throw new InvalidArgumentException('Invalid local process configuration.');
    }

    $stdoutPath = @tempnam($cwd, '.echo-out-');
    $stderrPath = @tempnam($cwd, '.echo-err-');
    if ($stdoutPath === false || $stderrPath === false) {
        if (is_string($stdoutPath)) @unlink($stdoutPath);
        if (is_string($stderrPath)) @unlink($stderrPath);
        throw new RuntimeException('A private log file could not be created for local processing.');
    }
    @chmod($stdoutPath, 0600);
    @chmod($stderrPath, 0600);

    $process = null;
    $stdin = null;
    try {
        $process = @proc_open(
            $command,
            [0 => ['pipe', 'r'], 1 => ['file', $stdoutPath, 'w'], 2 => ['file', $stderrPath, 'w']],
            $pipes,
            $cwd,
            null,
            ['bypass_shell' => true]
        );
        if (!is_resource($process)) {
            throw new RuntimeException('A required local processing program could not be started.');
        }
        $stdin = $pipes[0] ?? null;
        if (is_resource($stdin)) {
            fclose($stdin);
            $stdin = null;
        }

        $deadline = microtime(true) + $timeoutSeconds;
        $status = proc_get_status($process);
        while (!empty($status['running']) && microtime(true) < $deadline) {
            usleep(50000);
            $status = proc_get_status($process);
        }
        $timedOut = !empty($status['running']);
        if ($timedOut) {
            @proc_terminate($process, 9);
            $killDeadline = microtime(true) + 2;
            do {
                usleep(50000);
                $status = proc_get_status($process);
            } while (!empty($status['running']) && microtime(true) < $killDeadline);
        }
        $exitCode = isset($status['exitcode']) ? (int)$status['exitcode'] : -1;
        $closeCode = proc_close($process);
        $process = null;

        if ($timedOut) {
            throw new RuntimeException('Local document processing timed out. Try a smaller file or fewer pages.');
        }
        if ($exitCode < 0 && $closeCode >= 0) {
            $exitCode = $closeCode;
        }

        $readBounded = static function (string $path) use ($maxOutputBytes): string {
            $handle = @fopen($path, 'rb');
            if ($handle === false) return '';
            try {
                $text = stream_get_contents($handle, $maxOutputBytes + 1);
                if (!is_string($text)) return '';
                if (strlen($text) > $maxOutputBytes) {
                    return substr($text, 0, $maxOutputBytes) . "\n[Output truncated.]";
                }
                return $text;
            } finally {
                fclose($handle);
            }
        };

        return ['code' => $exitCode, 'stdout' => $readBounded($stdoutPath), 'stderr' => $readBounded($stderrPath)];
    } finally {
        if (is_resource($stdin)) fclose($stdin);
        if (is_resource($process)) {
            @proc_terminate($process, 9);
            @proc_close($process);
        }
        @unlink($stdoutPath);
        @unlink($stderrPath);
    }
}
