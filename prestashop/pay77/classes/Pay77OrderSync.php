<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

class Pay77OrderSync
{
    public static function sync(Pay77 $module, array $row)
    {
        if ($row['uid'] === '') {
            return null;
        }

        $result = $module->client()->getInvoice(Pay77Client::invoiceIdFromUid($row['uid']));
        if (!$result['ok'] || empty($result['data']['invoice']) || !is_array($result['data']['invoice'])) {
            $module->log('Sync failed for order #' . $row['id_order'] . ': ' . ($result['error'] ?: 'unexpected response'), 3);

            return null;
        }

        $invoice = $result['data']['invoice'];
        self::apply($module, $row, $invoice);

        return $invoice;
    }

    public static function apply(Pay77 $module, array $row, array $invoice)
    {
        $status = isset($invoice['status']) ? (string) $invoice['status'] : '';
        $invoiceId = isset($invoice['id']) ? (string) $invoice['id'] : Pay77Client::invoiceIdFromUid($row['uid']);

        if ($status === '') {
            return;
        }

        if (!empty($invoice['merchant_invoice_id']) && (string) $invoice['merchant_invoice_id'] !== (string) $row['id_order']) {
            $module->log(sprintf('Invoice %s belongs to merchant_invoice_id %s, not to order #%d; skipped.', $invoiceId, $invoice['merchant_invoice_id'], $row['id_order']), 3);

            return;
        }

        $order = new Order((int) $row['id_order']);
        if (!Validate::isLoadedObject($order)) {
            return;
        }

        $paidState = (int) Configuration::get('PAY77_OS_PAID');
        $waitingState = (int) Configuration::get('PAY77_OS_WAITING');
        $currentState = (int) $order->getCurrentState();
        $isPaid = $order->hasBeenPaid() || ($paidState && $currentState === $paidState);

        if ($row['last_status'] === $status && ($status !== 'paid' || $isPaid)) {
            return;
        }

        if ($status === 'paid') {
            if (!$isPaid) {
                $mismatch = self::amountMismatch($row, $invoice);
                if ($mismatch !== '') {
                    self::addNote($order, $mismatch);
                    self::changeState($order, (int) Configuration::get('PAY77_OS_MISMATCH'), false);
                } else {
                    $currency = new Currency((int) $order->id_currency);
                    $order->addOrderPayment((float) $order->total_paid, $module->displayName, $invoiceId, $currency);
                    self::addNote($order, sprintf('77 Pay invoice %s paid: %s %s received.', $invoiceId, isset($invoice['amount']) ? $invoice['amount'] : '', isset($invoice['currency_code']) ? $invoice['currency_code'] : ''));
                    self::changeState($order, $paidState, true);
                }
            }
        } elseif (in_array($status, Pay77Client::EXPIRED_STATUSES, true)) {
            if ($currentState === $waitingState) {
                self::addNote($order, sprintf('77 Pay invoice %s expired before it was paid.', $invoiceId));
                self::changeState($order, (int) Configuration::get('PAY77_OS_EXPIRED'), false);
            }
        } elseif (in_array($status, Pay77Client::FAILED_STATUSES, true)) {
            if ($currentState === $waitingState) {
                self::addNote($order, sprintf('77 Pay invoice %s failed with status "%s".', $invoiceId, $status));
                self::changeState($order, (int) Configuration::get('PAY77_OS_FAILED'), false);
            }
        } elseif (in_array($status, Pay77Client::PENDING_STATUSES, true) && $status !== 'created') {
            self::addNote($order, sprintf('77 Pay invoice %s status changed to "%s".', $invoiceId, $status));
        }

        Pay77Invoices::update((int) $row['id_pay77_invoice'], ['last_status' => $status]);
    }

    private static function changeState(Order $order, $stateId, $notify)
    {
        if (!$stateId || (int) $order->getCurrentState() === (int) $stateId) {
            return;
        }

        $history = new OrderHistory();
        $history->id_order = (int) $order->id;
        $history->changeIdOrderState((int) $stateId, $order, true);
        $history->addWithemail($notify);
    }

    private static function addNote(Order $order, $text)
    {
        $message = new Message();
        $message->id_order = (int) $order->id;
        $message->id_cart = (int) $order->id_cart;
        $message->id_customer = (int) $order->id_customer;
        $message->private = 1;
        $message->message = $text;
        $message->add();
    }

    private static function amountMismatch(array $row, array $invoice)
    {
        $expectedAmount = (float) $row['expected_amount'];
        $expectedCurrency = strtoupper((string) $row['expected_currency']);

        if ($expectedCurrency === '') {
            return '';
        }

        $fiatCurrency = strtoupper((string) (isset($invoice['fiat_currency_code']) ? $invoice['fiat_currency_code'] : ''));

        if ($fiatCurrency === $expectedCurrency && isset($invoice['fiat_amount'])) {
            $actualAmount = (float) $invoice['fiat_amount'];
            $actualRaw = (string) $invoice['fiat_amount'];
            $actualCurrency = $fiatCurrency;
            $tolerance = 0.01;
        } else {
            if (!isset($invoice['amount'])) {
                return '';
            }
            $actualAmount = (float) $invoice['amount'];
            $actualRaw = (string) $invoice['amount'];
            $actualCurrency = strtoupper((string) (isset($invoice['currency_code']) ? $invoice['currency_code'] : ''));
            $tolerance = 0.00000001;
        }

        if ($actualCurrency === $expectedCurrency && abs($actualAmount - $expectedAmount) <= $tolerance) {
            return '';
        }

        return sprintf('77 Pay invoice amount does not match the order: expected %s %s, invoice has %s %s. Review the payment manually.', number_format($expectedAmount, 2, '.', ''), $expectedCurrency, $actualRaw, $actualCurrency);
    }
}
