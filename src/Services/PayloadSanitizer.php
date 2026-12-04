<?php

namespace Vigil\Relay\Services;

class PayloadSanitizer
{
    /**
     * @param  array<int, string>  $sensitiveKeys
     */
    public function __construct(
        private readonly array $sensitiveKeys = [],
        private readonly int $maxTraceFrames = 30,
        private readonly string $basePath = ''
    ) {}

    public function sanitizeMessage(string $message): string
    {
        $patterns = [
            '/(password|passwd|pwd|secret|token|api_key|authorization|bearer)\s*[:=]\s*[^\s,;]+/i' => '$1=[REDACTED]',
            '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i' => 'Bearer [REDACTED]',
            '/([a-z0-9+.-]+:\/\/[^:\s\/]+:)([^@\s\/]+)(@)/i' => '$1[REDACTED]$3',
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i' => '[REDACTED_EMAIL]',
        ];

        foreach ($this->sensitiveKeys as $key) {
            $quoted = preg_quote($key, '/');
            $patterns["/({$quoted})\s*[:=]\s*[^\s,;]+/i"] = '$1=[REDACTED]';
        }

        $sanitized = $message;

        foreach ($patterns as $pattern => $replacement) {
            $sanitized = (string) preg_replace($pattern, $replacement, $sanitized);
        }

        return mb_substr(trim($sanitized), 0, 2000);
    }

    public function relativePath(string $path): string
    {
        $normalized = str_replace('\\', '/', $path);
        $base = rtrim(str_replace('\\', '/', $this->basePath), '/');

        if ($base !== '' && str_starts_with($normalized, $base.'/')) {
            return substr($normalized, strlen($base) + 1);
        }

        return mb_substr($normalized, 0, 255);
    }

    /**
     * @param  array<int, array<string, mixed>>  $trace
     * @return array<int, array<string, mixed>>
     */
    public function sanitizeTrace(array $trace): array
    {
        $frames = array_slice($trace, 0, $this->maxTraceFrames);

        return array_map(function (array $frame): array {
            return [
                'file' => isset($frame['file']) ? $this->relativePath((string) $frame['file']) : null,
                'line' => isset($frame['line']) ? (int) $frame['line'] : null,
                'class' => $frame['class'] ?? null,
                'function' => $frame['function'] ?? null,
            ];
        }, $frames);
    }
}
