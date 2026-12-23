<?php

declare(strict_types=1);

namespace Pay77\Payment\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Pay77\Payment\Model\Config;

class FailureAction implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::ACTION_CANCEL, 'label' => __('Cancel the order')],
            ['value' => Config::ACTION_NONE, 'label' => __('Leave the order as is, add a comment')],
        ];
    }
}
