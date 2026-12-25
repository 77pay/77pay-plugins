# 77 Pay 1.1.0 · phpshop-utf8

Покупатель выбирает монету и сеть на странице оплаты [77 Pay](https://77.me). Продавец может включить автоматическую конвертацию платежей в стейблкоины, чтобы снизить влияние колебаний курса.

- **Комиссия за платёж — 0,3–1%**. Минимальная сумма — эквивалент 1 доллара США.
- **Монеты и токены** — Bitcoin (BTC), Ethereum (ETH), Tether (USDT), USD Coin (USDC), Solana (SOL), Toncoin (TON), Litecoin (LTC), Monero (XMR), BNB, TRON (TRX), DAI и другие.
- **Сети** — Bitcoin, Ethereum (ERC-20), TRON (TRC-20), BNB Smart Chain (BEP-20), Solana, Polygon, Arbitrum и TON. Выбор сетей зависит от монеты и настроек магазина.

## Установка

PHPShop 6.7.0. Кодировка магазина должна совпадать с кодировкой пакета. Скопируйте phpshop/ и UserFiles/ в корень магазина. Установите и включите модуль 77 Pay. Укажите API-ключ и публичный PEM одного магазина. При обновлении сохраните таблицы и настройки, не запускайте uninstall.
Адрес вебхука — /phpshop/modules/pay77/payment/result.php с учётом пути магазина. Раз в минуту вызывайте URL cron из настроек модуля через HTTPS. Храните URL с токеном в закрытом файле конфигурации curl с правами 0600. Отключите запись query string в журналы.
    * * * * * curl --fail --silent --show-error --config /private/pay77-cron.conf
Проверьте название товара «Чай чёрный» после сохранения заказа. Этот README в UTF-8.


## Webhook and recovery
Use a dedicated merchant and HTTPS. Configure its public PEM key. Keep API keys outside the archive. Send POST requests directly to the configured callback without login, redirects or a browser challenge. Preserve the raw request body and the header HTTP_PAYLOAD_SIGNATURE. PHP normally exposes it as HTTP_HTTP_PAYLOAD_SIGNATURE. A header named Payload-Signature appears as HTTP_PAYLOAD_SIGNATURE. Check header names only. Do not log signature values, tokens, private URLs or request bodies. For Caddy versions supporting expected_underscore_headers, allow HTTP_PAYLOAD_SIGNATURE in the servers configuration. Verify delivery through the public proxy.

Browser checks use the server API. The background task must run even when the customer closes the tab. Run PHP and cron as the same account on a single node. Set PAY77_LOCK_DIR to a private writable directory outside the web root, shared by those processes. The default local read budget is 45 per minute. A 429 pauses reads for at least 10 seconds, longer when Retry-After requires it. Reconcile any ambiguous posting against both systems before taking action. Never ask a customer to pay a second time to fix delivery.

## Upgrade and verification
Back up code, database, configuration and private state. Replace only this module and preserve existing invoice records. First test on an isolated copy. Confirm the on-screen amount and currency, then verify one local posting, delivery of the signed paid notification, duplicate handling, and background recovery with the browser closed. Check logs for rate limits. Restore the previous code and reconcile changes if rollback is needed. Do not restore an old payment database over live postings.

When the webhook signature is missing or invalid the notification can trigger an API lookup. Its contents cannot authorize a payment.
