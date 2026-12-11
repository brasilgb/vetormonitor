<?php

namespace App\Services\Probes;

/**
 * Leitura do servidor a partir do /proc. Num container sem lxcfs, loadavg/meminfo/uptime são os do host;
 * o disco é o do sistema de arquivos onde o Docker guarda as camadas (a raiz da VPS).
 */
class HostProbe
{
    /** @return array{load1: ?float, cpu_count: ?int, mem_used_pct: ?float, mem_total_mb: ?int, swap_used_pct: ?float, disk_used_pct: ?float, disk_total_gb: ?float, uptime_seconds: ?int} */
    public function read(): array
    {
        $proc = rtrim((string) config('monitor.collector.proc_path'), '/');
        $disk = (string) config('monitor.collector.disk_path');

        $load = $this->file($proc.'/loadavg');
        $load1 = $load !== null && preg_match('/^([\d.]+)/', $load, $m) ? (float) $m[1] : null;

        $stat = $this->file($proc.'/stat');
        $cpuCount = $stat !== null ? preg_match_all('/^cpu\d+\s/m', $stat) : 0;

        $memory = [];
        foreach (explode("\n", (string) $this->file($proc.'/meminfo')) as $line) {
            if (preg_match('/^(\w+):\s+(\d+)/', $line, $m)) {
                $memory[$m[1]] = (int) $m[2];
            }
        }
        $memTotal = $memory['MemTotal'] ?? 0;
        $memAvailable = $memory['MemAvailable'] ?? null;
        $swapTotal = $memory['SwapTotal'] ?? 0;

        $uptime = $this->file($proc.'/uptime');

        $diskTotal = @disk_total_space($disk) ?: null;
        $diskFree = @disk_free_space($disk);

        return [
            'load1' => $load1,
            'cpu_count' => $cpuCount > 0 ? $cpuCount : null,
            'mem_used_pct' => $memTotal > 0 && $memAvailable !== null ? round(100 * ($memTotal - $memAvailable) / $memTotal, 1) : null,
            'mem_total_mb' => $memTotal > 0 ? intdiv($memTotal, 1024) : null,
            'swap_used_pct' => $swapTotal > 0 ? round(100 * ($swapTotal - ($memory['SwapFree'] ?? $swapTotal)) / $swapTotal, 1) : null,
            'disk_used_pct' => $diskTotal && $diskFree !== false ? round(100 * ($diskTotal - $diskFree) / $diskTotal, 1) : null,
            'disk_total_gb' => $diskTotal ? round($diskTotal / 1024 ** 3, 1) : null,
            'uptime_seconds' => $uptime !== null && preg_match('/^([\d.]+)/', $uptime, $m) ? (int) $m[1] : null,
        ];
    }

    private function file(string $path): ?string
    {
        $content = @file_get_contents($path);

        return $content === false ? null : $content;
    }
}
