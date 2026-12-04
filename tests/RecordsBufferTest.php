<?php

namespace Vigil\Relay\Tests;

use PHPUnit\Framework\TestCase;
use Vigil\Relay\RecordsBuffer;

class RecordsBufferTest extends TestCase
{
    public function test_it_accepts_a_fingerprint_once_and_deduplicates_repeats(): void
    {
        $buffer = new RecordsBuffer(10);

        $this->assertTrue($buffer->write('a'));
        $this->assertFalse($buffer->write('a'));
        $this->assertTrue($buffer->write('b'));
        $this->assertCount(2, $buffer);
    }

    public function test_it_is_bounded_and_can_be_flushed(): void
    {
        $buffer = new RecordsBuffer(2);

        $buffer->write('a');
        $buffer->write('b');
        $buffer->write('c');

        $this->assertCount(2, $buffer);
        $this->assertTrue($buffer->write('a'));

        $buffer->flush();
        $this->assertCount(0, $buffer);
    }
}
