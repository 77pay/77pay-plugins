<?php

defined('JPATH_BASE') or die();

JFormHelper::loadFieldClass('list');

if (!class_exists('Pay77VmClient')) {
    require JPATH_ROOT . '/plugins/vmpayment/pay77/pay77/helpers/client.php';
}

class JFormFieldPay77Crypto extends JFormFieldList
{
    protected $type = 'Pay77Crypto';

    protected function getOptions()
    {
        $options = parent::getOptions();
        $baseUrl = (string) $this->form->getValue('api_base_url', 'params', $this->form->getValue('api_base_url', null, ''));
        $codes = array();

        try {
            $client = new Pay77VmClient($baseUrl, '');
            $result = $client->getCryptoCurrencies();
            $codes = $result['ok'] ? Pay77VmClient::cryptoOptions($result) : array();
        } catch (Exception $e) {
            $codes = array();
        }
        if (!$codes) {
            $codes = array_combine(Pay77VmClient::FALLBACK_CRYPTO, Pay77VmClient::FALLBACK_CRYPTO);
        }

        foreach ((array) $this->value as $selected) {
            $selected = strtoupper(trim((string) $selected));
            if ($selected !== '' && !isset($codes[$selected])) {
                $codes[$selected] = $selected;
            }
        }

        foreach ($codes as $code => $label) {
            $options[] = JHtml::_('select.option', $code, $label);
        }

        return $options;
    }
}
