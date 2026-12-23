<?php

declare(strict_types=1);

namespace Pay77\Payment\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Pay77\Payment\Model\Client;

class Crypto implements OptionSourceInterface
{
    private ?array $options = null;

    public function __construct(private readonly Client $client)
    {
    }

    public function toOptionArray(): array
    {
        if ($this->options === null) {
            $this->options = [];
            foreach ($this->codes() as $code => $label) {
                $this->options[] = ['value' => $code, 'label' => $label];
            }
        }

        return $this->options;
    }

    private function codes(): array
    {
        try {
            $result = $this->client->getCryptoCurrencies();
            $options = $result['ok'] ? Client::cryptoOptions($result) : [];
        } catch (\Throwable $e) {
            $options = [];
        }

        if ($options) {
            return $options;
        }

        return array_combine(Client::FALLBACK_CRYPTO, Client::FALLBACK_CRYPTO);
    }
}
