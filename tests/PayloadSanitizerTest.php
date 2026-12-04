<?php

namespace Vigil\Relay\Tests;

use PHPUnit\Framework\TestCase;
use Vigil\Relay\Services\PayloadSanitizer;

class PayloadSanitizerTest extends TestCase
{
    public function test_it_redacts_secrets_from_messages(): void
    {
        $sanitizer = new PayloadSanitizer(['password', 'api_key'], 30, '/app');

        $message = $sanitizer->sanitizeMessage(
            'Login failed password=secret123 api_key: abc123 Bearer xyz789 for user@example.com'
        );

        $this->assertStringNotContainsString('secret123', $message);
        $this->assertStringNotContainsString('abc123', $message);
        $this->assertStringNotContainsString('xyz789', $message);
        $this->assertStringNotContainsString('user@example.com', $message);
    }

    public function test_it_returns_relative_paths_and_bounded_trace_frames(): void
    {
        $sanitizer = new PayloadSanitizer([], 2, '/app');

        $this->assertSame('src/Http/Controller.php', $sanitizer->relativePath('/app/src/Http/Controller.php'));

        $trace = $sanitizer->sanitizeTrace([
            ['file' => '/app/a.php', 'line' => 1, 'function' => 'one'],
            ['file' => '/app/b.php', 'line' => 2, 'function' => 'two'],
            ['file' => '/app/c.php', 'line' => 3, 'function' => 'three'],
        ]);

        $this->assertCount(2, $trace);
        $this->assertSame('a.php', $trace[0]['file']);
    }
}
