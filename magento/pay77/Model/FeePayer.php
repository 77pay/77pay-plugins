<?php
declare(strict_types=1);
namespace Pay77\Payment\Model;
final class FeePayer implements \Magento\Framework\Data\OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [['value'=>'merchant','label'=>__('Merchant')],['value'=>'user','label'=>__('Customer')]];
    }
}
