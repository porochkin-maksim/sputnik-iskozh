<?php declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    protected function setUp(): void
    {
        parent::setUp();

        // Тесты не пишут в файлы логов: именованные каналы глушатся так же, как канал по умолчанию
        foreach (['app', 'errors', 'queue', 'integrations'] as $channel) {
            config(["logging.channels.{$channel}" => config('logging.channels.null')]);
        }
    }
}
