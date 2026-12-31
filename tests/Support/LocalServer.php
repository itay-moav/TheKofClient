<?php

declare(strict_types=1);

namespace TheKof\Tests\Support;

/**
 * Runs a router script in "php -S" on a free port.
 */
final class LocalServer
{
    public readonly string $url;

    /** @var resource */
    private readonly mixed $process;

    public function __construct(string $router)
    {
        $port = self::freePort();
        $this->url = "http://127.0.0.1:{$port}";
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", $router],
            [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
        );
        $this->process = $process === false ? throw new \RuntimeException('Cannot start php -S') : $process;

        for ($try = 0; $try < 250; $try++) {
            $connection = @fsockopen('127.0.0.1', $port);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(20_000);
        }
        $this->stop();

        throw new \RuntimeException("php -S does not answer on port {$port}");
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
    }

    /**
     * Nothing listens on it when this returns.
     */
    public static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $name = $socket === false ? false : stream_socket_get_name($socket, false);
        if ($socket === false || $name === false) {
            throw new \RuntimeException('There is no free port');
        }
        fclose($socket);

        return (int) substr($name, strlen('127.0.0.1:'));
    }
}
