<?php

namespace Tests\Unit\Shared;

use App\Shared\Logging\RedactSensitiveContextProcessor;
use PHPUnit\Framework\TestCase;

class RedactSensitiveContextProcessorTest extends TestCase
{
    public function test_sensitive_keys_are_redacted_from_log_context(): void
    {
        $processor = new RedactSensitiveContextProcessor;

        $redacted = $processor->redact([
            'user_id' => 12,
            'password' => 'secret',
            'nested' => [
                'token' => 'abc',
                'trip_id' => 44,
            ],
        ]);

        $this->assertSame(12, $redacted['user_id']);
        $this->assertSame('[redacted]', $redacted['password']);
        $this->assertSame('[redacted]', $redacted['nested']['token']);
        $this->assertSame(44, $redacted['nested']['trip_id']);
    }
}
