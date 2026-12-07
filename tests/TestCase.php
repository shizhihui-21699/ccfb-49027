<?php

declare(strict_types=1);

namespace App\Tests;

/**
 * 零依赖迷你测试框架:每个 test* 方法为一个用例,
 * 失败抛 AssertionFailed,最后汇总通过/失败数。
 */
class TestCase
{
    private int $passed = 0;
    private int $failed = 0;
    /** @var array<int, string> */
    private array $failures = [];

    public function run(): void
    {
        $methods = array_filter(
            get_class_methods($this),
            static fn (string $m): bool => str_starts_with($m, 'test'),
        );
        sort($methods);

        foreach ($methods as $method) {
            try {
                $this->setUp();
                $this->{$method}();
                ++$this->passed;
                echo sprintf("  ✓ %s\n", $method);
            } catch (\Throwable $e) {
                ++$this->failed;
                $this->failures[] = sprintf('%s: %s', $method, $e->getMessage());
                echo sprintf("  ✗ %s — %s\n", $method, $e->getMessage());
            }
        }
    }

    protected function setUp(): void
    {
    }

    public function summary(): string
    {
        $lines = ['', sprintf('结果: %d 通过, %d 失败', $this->passed, $this->failed)];
        foreach ($this->failures as $failure) {
            $lines[] = '  - ' . $failure;
        }

        return implode("\n", $lines) . "\n";
    }

    public function hasFailures(): bool
    {
        return $this->failed > 0;
    }

    protected function assertTrue(bool $condition, string $message = '应为 true'): void
    {
        if (!$condition) {
            throw new AssertionFailed($message);
        }
    }

    protected function assertFalse(bool $condition, string $message = '应为 false'): void
    {
        if ($condition) {
            throw new AssertionFailed($message);
        }
    }

    protected function assertEquals(mixed $expected, mixed $actual, string $label = ''): void
    {
        if ($expected !== $actual) {
            throw new AssertionFailed(sprintf(
                '%s 期望 %s,实际 %s',
                $label,
                $this->export($expected),
                $this->export($actual),
            ));
        }
    }

    protected function assertAlmostEquals(float $expected, float $actual, float $epsilon = 0.001, string $label = ''): void
    {
        if (abs($expected - $actual) > $epsilon) {
            throw new AssertionFailed(sprintf('%s 期望 %.4f,实际 %.4f', $label, $expected, $actual));
        }
    }

    protected function expectException(string $exceptionClass, callable $fn, string $label = ''): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            if (!$e instanceof $exceptionClass) {
                throw new AssertionFailed(sprintf(
                    '%s 期望异常 %s,实际抛出 %s: %s',
                    $label,
                    $exceptionClass,
                    $e::class,
                    $e->getMessage(),
                ));
            }
            return;
        }
        throw new AssertionFailed(sprintf('%s 期望抛出 %s 但未抛出', $label, $exceptionClass));
    }

    private function export(mixed $value): string
    {
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE) ?: 'array';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if ($value === null) {
            return 'null';
        }

        return (string) $value;
    }
}
