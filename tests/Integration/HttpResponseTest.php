<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Checks complete responses over HTTP. The command line has no response headers, so the
 * unit tests cannot show that the plugin respects them.
 */
#[CoversNothing]
#[Group('integration')]
class HttpResponseTest extends TestCase
{
    private const PAGE = '<html><head></head><body><div id="pjax-container"></div></body></html>';

    /** @var resource|null */
    private $server = null;

    protected function tearDown(): void
    {
        if ($this->server !== null) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        parent::tearDown();
    }

    #[Test]
    #[DataProvider('rootPathProvider')]
    public function onlyStaffPagesAreChanged(string $rootPath): void
    {
        $url = $this->startServer($rootPath);

        $this->assertStringContainsString(
            '<style data-plugin="priority-icons">',
            $this->get($url . 'scp/tickets.php')
        );
        $this->assertStringContainsString(
            '<style data-plugin="priority-icons">',
            $this->get($url . 'scp/ajax.php')
        );
        $this->assertSame(self::PAGE, $this->get($url . 'scp/ajax.php?response=json'));
        $this->assertSame(self::PAGE, $this->get($url . 'index.php'));
        $this->assertSame(self::PAGE, $this->get($url . 'scp/tickets.php?response=attachment'));
        $this->assertSame(64 * 1024 * 1024, strlen($this->get($url . 'scp/tickets.php?a=zip&response=large')));
    }

    public static function rootPathProvider(): array
    {
        return [
            'domain root'  => ['/'],
            'subdirectory' => ['/support/'],
        ];
    }

    private function startServer(string $rootPath): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $null = ['file', '/dev/null', 'w'];
        $this->server = proc_open(
            [PHP_BINARY, '-d', 'memory_limit=32M', '-S', $address, dirname(__DIR__) . '/fixtures/server.php'],
            [1 => $null, 2 => $null],
            $pipes,
            null,
            ['TEST_ROOT_PATH' => $rootPath]
        );

        for ($i = 0; $i < 100; $i++) {
            $connection = @fsockopen('tcp://' . $address);
            if ($connection !== false) {
                fclose($connection);
                return 'http://' . $address . $rootPath;
            }
            usleep(50_000);
        }

        $this->fail('The test server did not start');
    }

    private function get(string $url): string
    {
        $body = file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 10]]));
        $this->assertIsString($body);

        return $body;
    }
}
