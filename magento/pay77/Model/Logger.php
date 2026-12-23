<?php

declare(strict_types=1);

namespace Pay77\Payment\Model;

use Psr\Log\LoggerInterface;

class Logger
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly Config $config
    ) {
    }

    public function debug(string $message): void
    {
        if ($this->config->isDebug()) {
            $this->logger->info($message);
        }
    }

    public function notice(string $message): void
    {
        $this->logger->notice($message);
    }

    public function error(string $message): void
    {
        $this->logger->error($message);
    }
}
