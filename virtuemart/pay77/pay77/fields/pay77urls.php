<?php

defined('JPATH_BASE') or die();

class JFormFieldPay77Urls extends JFormField
{
    protected $type = 'Pay77Urls';

    protected function getInput()
    {
        $root = JUri::root();
        $token = (string) $this->form->getValue('cron_token', 'params', $this->form->getValue('cron_token', null, ''));
        $token = trim($token) !== '' ? trim($token) : '<' . JText::_('VMPAYMENT_PAY77_CRON_TOKEN') . '>';
        $webhook = $root . 'index.php?option=com_virtuemart&view=pluginresponse&task=pluginnotification&tmpl=component';
        $cron = $webhook . '&pay77=cron&token=' . $token;

        return '<div class="pay77-endpoints">'
            . '<div><strong>' . JText::_('VMPAYMENT_PAY77_WEBHOOK_URL') . '</strong><br /><code>' . htmlspecialchars($webhook) . '</code></div>'
            . '<div style="margin-top:6px"><strong>' . JText::_('VMPAYMENT_PAY77_CRON_URL') . '</strong><br /><code>' . htmlspecialchars($cron) . '</code></div>'
            . '</div>';
    }

    protected function getLabel()
    {
        return parent::getLabel();
    }
}
