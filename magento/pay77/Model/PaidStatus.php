<?php
declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config as OrderConfig;

final class PaidStatus implements OptionSourceInterface
{
    public function __construct(private readonly OrderConfig $config) {}

    public function toOptionArray(): array
    {
        $items = [['value'=>'', 'label'=>__('Store default')]];
        foreach ($this->config->getStateStatuses(Order::STATE_PROCESSING) as $code => $label) {
            $items[] = ['value'=>$code, 'label'=>$label];
        }
        return $items;
    }
}
