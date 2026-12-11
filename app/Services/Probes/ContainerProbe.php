<?php

namespace App\Services\Probes;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Lê os containers pelo a1-docker-proxy (só GET de lista e inspect). Agrupa por projeto/serviço do
 * compose: um container recriado no deploy muda de ID e às vezes de nome, mas não de serviço.
 */
class ContainerProbe
{
    /** @return array{ok: bool, error: ?string, items: array<int, array<string, mixed>>} */
    public function read(): array
    {
        $url = rtrim((string) config('monitor.containers.docker_url'), '/');
        $projects = (array) config('monitor.containers.projects');

        if ($url === '') {
            return ['ok' => false, 'error' => 'not_configured', 'items' => []];
        }

        try {
            $list = Http::timeout(5)->connectTimeout(3)
                ->get($url.'/containers/json', ['all' => 1, 'filters' => json_encode(['label' => ['com.docker.compose.project']])])
                ->throw()->json();
            if (! is_array($list)) {
                throw new \RuntimeException('Resposta inválida do Docker.');
            }

            $items = [];
            foreach ($list as $container) {
                $labels = (array) ($container['Labels'] ?? []);
                $project = (string) ($labels['com.docker.compose.project'] ?? '');
                if (! in_array($project, $projects, true) || ($labels['com.docker.compose.oneoff'] ?? 'False') === 'True') {
                    continue;
                }
                $inspect = Http::timeout(5)->connectTimeout(3)->get($url.'/containers/'.$container['Id'].'/json')->throw()->json();
                $state = (array) ($inspect['State'] ?? []);
                $image = (string) ($container['Image'] ?? '');

                $items[] = [
                    'id' => substr((string) $container['Id'], 0, 12),
                    'name' => ltrim((string) ($container['Names'][0] ?? ''), '/'),
                    'project' => $project,
                    'service' => (string) ($labels['com.docker.compose.service'] ?? '?'),
                    'state' => (string) ($state['Status'] ?? $container['State'] ?? 'unknown'),
                    'health' => (string) ($state['Health']['Status'] ?? 'none'),
                    'restart_count' => (int) ($inspect['RestartCount'] ?? 0),
                    'oom_killed' => (bool) ($state['OOMKilled'] ?? false),
                    'exit_code' => (int) ($state['ExitCode'] ?? 0),
                    'started_at' => $this->time($state['StartedAt'] ?? null),
                    'finished_at' => $this->time($state['FinishedAt'] ?? null),
                    'image' => str_contains($image, 'sha256:') ? substr($image, 0, 19) : $image,
                ];
            }

            usort($items, fn (array $a, array $b): int => [$a['project'], $a['service'], $a['name']] <=> [$b['project'], $b['service'], $b['name']]);

            return ['ok' => true, 'error' => null, 'items' => $items];
        } catch (Throwable $exception) {
            return ['ok' => false, 'error' => 'Sem acesso ao Docker: '.class_basename($exception), 'items' => []];
        }
    }

    private function time(mixed $value): ?string
    {
        return is_string($value) && $value !== '' && ! str_starts_with($value, '0001') ? $value : null;
    }
}
