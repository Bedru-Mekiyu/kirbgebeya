<?php

namespace App\Database\Connectors;

use Illuminate\Database\Connectors\MySqlConnector;
use PDO;
use PDOException;
use Throwable;

class ResilientMySqlConnector extends MySqlConnector
{
    protected int $maxAttempts;
    protected int $baseDelayMs;
    /** @var callable|null */
    protected $sleepCallback;

    public function __construct(int $maxAttempts = 5, int $baseDelayMs = 50, ?callable $sleepCallback = null)
    {
        $this->maxAttempts = max(1, $maxAttempts);
        $this->baseDelayMs = max(1, $baseDelayMs);
        $this->sleepCallback = $sleepCallback;
        $this->options[PDO::ATTR_TIMEOUT] = 3;
    }

    public function connect(array $config)
    {
        return $this->connectWithRetry(function () use ($config) {
            return parent::connect($config);
        });
    }

    public function connectWithRetry(callable $connectFn)
    {
        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                return $connectFn();
            } catch (Throwable $e) {
                if ($attempt >= $this->maxAttempts || !$this->isTransientConnectionLimitError($e)) {
                    throw $e;
                }

                $delayMs = ($this->baseDelayMs * (1 << ($attempt - 1))) + random_int(5, 45);
                $this->sleepMs($delayMs);
            }
        }
    }

    public function isTransientConnectionLimitError(Throwable $e): bool
    {
        $transientCodes = [1040, 1203, 1226, 2002];

        if ($e instanceof PDOException && isset($e->errorInfo[1]) && in_array((int) $e->errorInfo[1], $transientCodes, true)) {
            return true;
        }

        if (in_array((int) $e->getCode(), $transientCodes, true)) {
            return true;
        }

        $message = $e->getMessage();
        return (bool) preg_match('/max_user_connections|too many connections|SQLSTATE\[HY000\] \[(1040|1203|1226|2002)\]/i', $message);
    }

    protected function sleepMs(int $delayMs): void
    {
        if ($this->sleepCallback !== null) {
            ($this->sleepCallback)($delayMs);
            return;
        }

        usleep($delayMs * 1000);
    }
}
