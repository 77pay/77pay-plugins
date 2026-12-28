<?php
declare(strict_types=1);

namespace Pay77\Payment\Controller\Adminhtml\Config;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use Pay77\Payment\Model\Client;
use Pay77\Payment\Model\Config;

class Check extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Payment::payment';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $stores,
        private readonly Config $config,
        private readonly Client $client
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create();
        try {
            $website = (int) $this->getRequest()->getParam('website', 0);
            $store = $website ? $this->stores->getWebsite($website)->getDefaultStore() : null;
            if ($website && !$store) {
                return $result->setData(['message' => (string) __('Select a website with a default store.')]);
            }
            $id = $store ? (int) $store->getId() : null;
            if ($this->config->apiKey($id) === '' || !Client::validPublicKey($this->config->publicKey($id))) {
                return $result->setData(['message' => (string) __('Save the API key and a valid RSA public key first.')]);
            }
            $response = $this->client->listInvoices(1, $id);
            if ($response['ok'] && is_array($response['data']['invoices'] ?? null)) {
                return $result->setData(['message' => (string) __(
                    'API read access confirmed. RSA format is valid. A signed webhook confirms the matching key.'
                )]);
            }
        } catch (\Exception $exception) {
            // Keep transport details and credentials out of the admin response.
        }
        return $result->setData(['message' => (string) __('Could not verify API access. Check the saved key and endpoint.')]);
    }
}
