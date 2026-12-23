<?php

declare(strict_types=1);

namespace Pay77\Payment\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Pay77\Payment\Model\Config;

class MismatchAction implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => Config::ACTION_HOLD, 'label' => __('Put the order on hold')],
            ['value' => Config::ACTION_NONE, 'label' => __('Leave the order as is, add a comment')],
        ];
    }
}
