<?php
// The CMS total stays in the original currency. Only 77 Pay calculates the surcharge.
final class Pay77WhmcsTerms
{
    // Only the path and query may contain the merchant's order reference.
    public static function redirectUrl($template, $number)
    {
        if (!is_string($template) || preg_match('/[\x00-\x1f\x7f]/', $template)) return '';
        $template = str_replace('&amp;', '&', trim($template));
        if (strpos(substr(strstr($template, '#') ?: '', 1), '{order_id}') !== false) return '';
        if (!preg_match('~^https://([a-z0-9.-]+)(?::[0-9]{1,5})?(?:[/?#]|$)~i', $template, $parts)
            || strpos($template, '\\') !== false || strpos($template, ' ') !== false
            || preg_match('/%(?![0-9a-f]{2})|%0[ad]/i', $template)) return '';
        $host = strtolower($parts[1]);
        if (strpos($host, '.') === false || preg_match('/(?:^|\.)(?:localhost|local|internal|test|invalid|[0-9]+)$/', $host)
            || strlen($host)>253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$host)) return '';
        if (strpos($template, '{order_id}') !== false && (string)$number === '') return '';
        $url = str_replace('{order_id}', rawurlencode((string)$number), $template);
        if (strpbrk($url, '{}<>"') !== false || strlen($url) > 500 || !filter_var($url, FILTER_VALIDATE_URL)) return '';
        return $url;
    }

    public static function apply(array $payload, $payer, $title, $description, $number, $store, $success = '', $fail = '')
    {
        $success = self::redirectUrl($success, $number);
        $fail = self::redirectUrl($fail, $number);
        if ($success !== '') {
            $payload['return_success_url'] = $success;
            unset($payload['paid_button_name'], $payload['paid_button_url']);
            if (strlen($success) <= 250) {
                $payload['paid_button_name'] = 'callback';
                $payload['paid_button_url'] = $success;
            }
        }
        if ($fail !== '') $payload['return_fail_url'] = $fail;

        $customer = in_array(strtolower(trim((string) $payer)), ['user','customer','1','yes','on'], true);
        $payload['who_covers_fee'] = $customer ? 'user' : 'merchant';
        $vars = [
            '{order_id}' => (string) $number,
            '{store_name}' => (string) $store,
            '{amount}' => (string) ((isset($payload['fiat_amount']) ? $payload['fiat_amount'] : $payload['amount'])),
            '{currency}' => (string) ((isset($payload['fiat_currency_code']) ? $payload['fiat_currency_code'] : $payload['currency_code'])),
        ];
        foreach (['title'=>$title, 'description'=>$description] as $field=>$pattern) {
            $text = trim(strip_tags(strtr((string) $pattern, $vars)));
            if ($text === '') continue;
            $max = $field === 'title' ? 120 : 500;
            if (preg_match('/^.{0,'.$max.'}/us', $text, $match)) {
                $payload[$field] = ['en'=>$match[0], 'ru'=>$match[0]];
            }
        }
        return $payload;
    }

    private static function decimal($value)
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
        if (!preg_match('/^([0-9]{1,20})(?:[.]([0-9]{1,24}))?$/D', (string) $value, $m)) return null;
        $amount = (ltrim($m[1], '0') ?: '0') . '.' . rtrim((isset($m[2]) ? $m[2] : ''), '0');
        return $amount === '0.' ? null : rtrim($amount, '.');
    }

    private static function atLeast($gross, $base)
    {
        if ($gross === null || $base === null) return false;
        $a = explode('.', $gross);
        $b = explode('.', $base);
        return strlen($a[0]) === strlen($b[0]) ? strcmp($gross, $base) >= 0 : strlen($a[0]) > strlen($b[0]);
    }

    // Snapshot the CREATE response. The buyer's coin can change for a fiat invoice.
    public static function quote(array $payload, array $invoice)
    {
        if (((isset($payload['who_covers_fee']) ? $payload['who_covers_fee'] : 'merchant')) !== 'user') return '';
        $fiat = $payload['invoice_type'] === 'fiat';
        $key = $fiat ? 'fiat_amount' : 'amount';
        $code = $fiat ? 'fiat_currency_code' : 'currency_code';
        $gross = self::decimal((isset($invoice[$key]) ? $invoice[$key] : null));
        if (((isset($invoice['who_covers_fee']) ? $invoice['who_covers_fee'] : '')) !== 'user'
            || ((isset($invoice[$code]) ? $invoice[$code] : '')) !== $payload[$code]
            || (string) ((isset($invoice['merchant_invoice_id']) ? $invoice['merchant_invoice_id'] : '')) !== (string) $payload['merchant_invoice_id']
            || !self::atLeast($gross, self::decimal($payload[$key]))) {
            throw new RuntimeException('Unexpected 77 Pay fee quote. Reconcile this invoice before retrying.');
        }
        return ($fiat ? 'f:' : 'c:') . $gross;
    }

    public static function matches($quote, array $invoice, $base, $currency)
    {
        if (!is_string($quote) || !in_array(substr($quote, 0, 2), ['f:', 'c:'], true)) return false;
        $fiat = $quote[0] === 'f';
        $gross = self::decimal((isset($invoice[$fiat ? 'fiat_amount' : 'amount']) ? $invoice[$fiat ? 'fiat_amount' : 'amount'] : null));
        $net = self::decimal($base);
        if (!$fiat && isset($invoice['merchant_get_amount'])
            && !self::atLeast(self::decimal($invoice['merchant_get_amount']), $net)) return false;
        return ((isset($invoice['who_covers_fee']) ? $invoice['who_covers_fee'] : '')) === 'user'
            && ((isset($invoice[$fiat ? 'fiat_currency_code' : 'currency_code']) ? $invoice[$fiat ? 'fiat_currency_code' : 'currency_code'] : '')) === $currency
            && (!isset($invoice['issued_in']) || $invoice['issued_in'] === ($fiat ? 'fiat' : 'crypto'))
            && self::atLeast($gross, $net) && substr($quote, 2) === $gross;
    }
}
