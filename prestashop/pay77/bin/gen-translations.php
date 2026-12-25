<?php

$root = dirname(__DIR__);
$module = basename(current(array_filter(glob($root . '/*.php'), fn ($f) => basename($f) !== 'index.php')), '.php');

$russian = [
    '77 Pay' => '77 Pay',
    'Accept BTC, ETH, USDT and USDC with 77 Pay. Network options include Ethereum, TRON and Solana. Enable automatic conversion to stablecoins. Fees range from 0.3% to 1%.' => 'Принимайте BTC, ETH, USDT и USDC через 77 Pay. Среди доступных сетей — Ethereum, TRON и Solana. Есть автоконвертация в стейблкоины. Комиссия — 0,3–1%.',
    'Uninstall 77 Pay? The invoice mapping table will be removed.' => 'Удалить 77 Pay? Таблица соответствия счетов будет удалена.',
    'Settings updated.' => 'Настройки сохранены.',
    'API key is required.' => 'Укажите API-ключ.',
    'API base URL must be an absolute http(s) URL.' => 'Базовый URL API должен быть абсолютным http(s) URL.',
    'Invoice lifetime must be between 5 and 1440 minutes.' => 'Время жизни счёта должно быть от 5 до 1440 минут.',
    'the API base URL does not answer on /v1/invoices/public (HTTP 404), check the URL' => 'базовый URL API не отвечает на /v1/invoices/public (HTTP 404), проверьте адрес',
    '77 Pay connection check failed: %s' => 'Проверка соединения с 77 Pay не пройдена: %s',
    '77 Pay settings' => 'Настройки 77 Pay',
    'Open your merchant account in the 77 Pay dashboard, generate an API key and paste it below. Set the merchant account webhook URL to %s. To re-check pending orders when a webhook is lost, call %s from a cron job every 5 to 15 minutes.' => 'Откройте мерчант-аккаунт в кабинете 77 Pay, сгенерируйте API-ключ и вставьте его ниже. Укажите URL вебхука мерчант-аккаунта: %s. Чтобы перепроверять ожидающие заказы при потере вебхука, вызывайте %s из cron каждые 5–15 минут.',
    'API base URL' => 'Базовый URL API',
    'Change only if 77 Pay support asked you to use another endpoint, for example a staging environment.' => 'Меняйте только по просьбе поддержки 77 Pay, например для тестового окружения.',
    'API key' => 'API-ключ',
    'Merchant account API key. It starts with "mck_" and is shown only once when generated.' => 'API-ключ мерчант-аккаунта. Начинается с «mck_» и показывается один раз при генерации.',
    'Webhook public key (PEM)' => 'Публичный ключ вебхука (PEM)',
    'Optional. Download the public key of the merchant account and paste it here to verify webhook signatures. Order status is always confirmed through the API, so the store stays safe even without the key.' => 'Необязательно. Скачайте публичный ключ мерчант-аккаунта и вставьте сюда для проверки подписи вебхуков. Статус заказа всегда подтверждается через API, поэтому магазин защищён и без ключа.',
    'Accepted cryptocurrencies' => 'Принимаемые криптовалюты',
    'Leave everything unchecked to accept every cryptocurrency available in 77 Pay.' => 'Оставьте все галочки снятыми, чтобы принимать все доступные в 77 Pay криптовалюты.',
    'Invoice lifetime (minutes)' => 'Время жизни счёта (минуты)',
    'How long the customer has to pay after opening the payment page, 5 to 1440 minutes.' => 'Сколько времени есть у покупателя на оплату после открытия страницы оплаты, от 5 до 1440 минут.',
    'Order status: paid' => 'Статус заказа: оплачен',
    'Order status: invoice expired' => 'Статус заказа: счёт истёк',
    'Order status: payment failed' => 'Статус заказа: оплата не прошла',
    'Order status: amount mismatch' => 'Статус заказа: сумма не совпала',
    'Status for a paid invoice whose amount or currency differs from the order. Review such orders manually.' => 'Статус для оплаченного счёта, сумма или валюта которого не совпали с заказом. Такие заказы нужно проверить вручную.',
    'Debug log' => 'Отладочный лог',
    'Yes' => 'Да',
    'No' => 'Нет',
    'Writes API requests and webhooks to Advanced Parameters > Logs.' => 'Записывать запросы к API и вебхуки в Расширенные параметры > Логи.',
    'Save' => 'Сохранить',
    'Pay with cryptocurrency (77 Pay)' => 'Оплатить криптовалютой (77 Pay)',
    'This payment method is not available.' => 'Этот способ оплаты недоступен.',
    'Pay with USDT, BTC, TON and other cryptocurrencies. You will be redirected to the 77 Pay payment page.' => 'Оплата USDT, BTC, TON и другими криптовалютами. Вы будете перенаправлены на страницу оплаты 77 Pay.',
    'Your 77 Pay payment has been received. Thank you!' => 'Ваша оплата через 77 Pay получена. Спасибо!',
    'Your 77 Pay payment is being confirmed. The order will be updated automatically once the payment is received.' => 'Ваша оплата через 77 Pay подтверждается. Заказ обновится автоматически, как только платёж будет получен.',
    'Open the payment page' => 'Открыть страницу оплаты',
    'The 77 Pay payment was not completed. Please contact us if you have already paid.' => 'Оплата через 77 Pay не завершена. Свяжитесь с нами, если вы уже заплатили.',
    'Invoice' => 'Счёт',
    'Expected amount' => 'Ожидаемая сумма',
    'Last known status' => 'Последний известный статус',
    'Payment was not completed' => 'Оплата не завершена',
    'Order %reference% has not been paid through 77 Pay (invoice status: %status%).' => 'Заказ %reference% не оплачен через 77 Pay (статус счёта: %status%).',
    'You can place the order again or contact us if you believe the payment went through.' => 'Вы можете оформить заказ заново или связаться с нами, если считаете, что платёж прошёл.',
    'My orders' => 'Мои заказы',
    'Back to the shop' => 'Вернуться в магазин',
];

$sources = [];
foreach (glob($root . '/*.php') as $file) {
    $sources[basename($file, '.php')] = file_get_contents($file);
}
foreach (glob($root . '/controllers/front/*.php') as $file) {
    $sources[basename($file, '.php')] = file_get_contents($file);
}
foreach (array_merge(glob($root . '/views/templates/hook/*.tpl'), glob($root . '/views/templates/front/*.tpl')) as $file) {
    $sources[basename($file, '.tpl')] = file_get_contents($file);
}

$lines = ['<?php', 'global $_MODULE;', '$_MODULE = [];'];
$missing = [];

foreach ($sources as $source => $content) {
    $strings = [];
    if (preg_match_all("/->l\\('((?:[^'\\\\]|\\\\.)*)'/", $content, $m)) {
        $strings = array_merge($strings, $m[1]);
    }
    if (preg_match_all("/\\{l s='((?:[^'\\\\]|\\\\.)*)'/", $content, $m)) {
        $strings = array_merge($strings, $m[1]);
    }
    foreach (array_unique($strings) as $string) {
        $plain = str_replace("\\'", "'", $string);
        if (!isset($russian[$plain])) {
            $missing[] = $plain;
            continue;
        }
        $key = md5(preg_replace("/\\\\*'/", "\\'", $plain));
        $lines[] = sprintf("\$_MODULE['<{%s}prestashop>%s_%s'] = '%s';", $module, strtolower($source), $key, addcslashes($russian[$plain], "'\\"));
    }
}

file_put_contents($root . '/translations/ru.php', implode("\n", $lines) . "\n");
echo count($lines) - 3, " translations written\n";
if ($missing) {
    echo "Missing Russian strings:\n - ", implode("\n - ", array_unique($missing)), "\n";
}
