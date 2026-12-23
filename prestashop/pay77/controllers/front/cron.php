<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Pay77CronModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        $expected = (string) Configuration::get('PAY77_CRON_TOKEN');
        $token = (string) Tools::getValue('token');

        header('Content-Type: text/plain; charset=utf-8');

        if ($expected === '' || $token === '' || !hash_equals($expected, $token)) {
            http_response_code(403);
            exit('Forbidden');
        }

        if (!$this->module->active || !Configuration::get('PAY77_API_KEY')) {
            exit('Module inactive');
        }

        $rows = Pay77Invoices::pending();
        foreach ($rows as $row) {
            Pay77OrderSync::sync($this->module, $row);
        }

        exit('Checked ' . count($rows) . ' pending invoice(s)');
    }
}
