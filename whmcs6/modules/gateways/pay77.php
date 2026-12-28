<?php
defined('WHMCS') or exit;
require_once __DIR__.'/pay77/Ledger.php';

function pay77_MetaData(){
    return ['DisplayName'=>'77 Pay','APIVersion'=>'1.1'];
}

function pay77_url(){
    // A site behind a private gateway can expose just its callback over HTTPS.
    if (defined('PAY77_PUBLIC_CALLBACK')) return PAY77_PUBLIC_CALLBACK;
    $base = Pay77Legacy::setting('SystemURL');
    return rtrim((string)$base,'/').'/modules/gateways/callback/pay77.php';
}

function pay77_config(){

    $fields = [
        'FriendlyName'=>['Type'=>'System','Value'=>'77 Pay'],
        'apiKey'=>['FriendlyName'=>'API key','Type'=>'password','Size'=>'50',
            'Description'=>'In the 77 Pay dashboard, open your merchant account and generate an API key. Copy it when it appears. Keep it private.'],
        'publicKey'=>['FriendlyName'=>'Webhook public key (PEM)','Type'=>'textarea','Rows'=>'9','Cols'=>'68',
            'Description'=>'Download the public key from the same merchant account in 77 Pay. Paste the entire PEM, including the BEGIN and END lines. Never use a private key.'],
        'feePayer'=>['FriendlyName'=>'Who covers the fee?','Type'=>'dropdown','Options'=>['merchant'=>'Merchant','user'=>'Customer'],'Default'=>'merchant',
            'Description'=>'Choose Merchant to deduct the fee from your proceeds or Customer to add it to the amount due.'],
        'invoiceTitle'=>['FriendlyName'=>'Invoice title template','Type'=>'text','Size'=>'50','Description'=>'Use {order_id}, {store_name}, {amount}, {currency}. Leave blank for the original text.'],
        'invoiceDescription'=>['FriendlyName'=>'Invoice description template','Type'=>'textarea','Rows'=>'3','Cols'=>'60','Description'=>'Use {order_id}, {store_name}, {amount}, {currency}. Leave blank for the original text.'],
        'acceptedCrypto'=>['FriendlyName'=>'Accepted cryptocurrencies','Type'=>'text','Size'=>'50',
            'Description'=>'Choose the currencies for new invoices. Leave empty to accept all available currencies.'],
        'expirationTime'=>['FriendlyName'=>'Invoice lifetime (minutes)','Type'=>'text','Size'=>'6','Default'=>'30',
            'Description'=>'Enter 5 to 1440 minutes. Existing invoices keep their original deadline.'],
        'successUrl'=>['FriendlyName'=>'Success URL','Type'=>'text','Size'=>'60',
            'Description'=>'After payment, send customers to your thank-you page. Leave blank for the WHMCS return page.<br>Example: <code>https://shop.example/thank-you?order={order_id}</code>'],
        'failUrl'=>['FriendlyName'=>'Fail URL','Type'=>'text','Size'=>'60',
            'Description'=>'After a failed payment, send customers to your retry page. Leave blank for the default.<br>Example: <code>https://shop.example/retry?order={order_id}</code>'],
        'debug'=>['FriendlyName'=>'Debug log','Type'=>'yesno',
            'Description'=>'Log API response codes and webhook events in the WHMCS Activity Log.'],
    ];
    foreach ($fields as $key=>$field) {
        if (isset($field['Description'])) $fields[$key]['Description']='<small class="p77help">'.$field['Description'].'</small>';
    }
    return $fields;
}

function pay77_ledger(array $params){
    return (new Pay77Ledger('whmcs', (isset($params['apiKey']) ? $params['apiKey'] : ''), (isset($params['publicKey']) ? $params['publicKey'] : ''), pay77_url(),
        WHMCS\Database\Capsule::connection()->getPdo(), 'pay77_whmcs_'))->paymentOptions((isset($params['acceptedCrypto']) ? $params['acceptedCrypto'] : ''), (isset($params['expirationTime']) ? $params['expirationTime'] : 30), (isset($params['debug']) ? $params['debug'] : false))
        ->invoiceTerms((isset($params['feePayer']) ? $params['feePayer'] : 'merchant'),(isset($params['invoiceTitle']) ? $params['invoiceTitle'] : ''),(isset($params['invoiceDescription']) ? $params['invoiceDescription'] : ''),
            (isset($params['companyname']) ? $params['companyname'] : Pay77Legacy::setting('CompanyName')),
            (isset($params['successUrl']) ? $params['successUrl'] : ''), (isset($params['failUrl']) ? $params['failUrl'] : ''));
}

function pay77_link($p){
    try {
        return pay77_ledger($p)->button($p['invoiceid'],$p['amount'],$p['currency'],$p['returnurl']);
    } catch(Exception $e){
        return '77 Pay unavailable. Please contact support.';
    }
}
