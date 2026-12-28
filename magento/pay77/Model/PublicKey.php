<?php
declare(strict_types=1);

namespace Pay77\Payment\Model;

use Magento\Framework\App\Config\Value;
use Magento\Framework\Exception\LocalizedException;

class PublicKey extends Value
{
    public function beforeSave()
    {
        $value = trim((string) $this->getValue());
        if (($value !== '' || $this->getFieldsetDataValue('active')) && !Client::validPublicKey($value)) {
            throw new LocalizedException(__('Paste the complete 77 Pay RSA public key in PEM format.'));
        }
        $this->setValue($value);
        return parent::beforeSave();
    }
}
