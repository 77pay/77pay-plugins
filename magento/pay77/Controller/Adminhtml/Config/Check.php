<?php
declare(strict_types=1);

namespace Pay77\Payment\Controller\Adminhtml\Config;

use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Store\Model\StoreManagerInterface;
use Pay77\Payment\Model\Connection;

class Check extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Payment::payment';

    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly StoreManagerInterface $stores,
        private readonly Connection $connection
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $result = $this->jsonFactory->create();
        $request = $this->getRequest();
        if (!$this->_authorization->isAllowed('Magento_Sales::create')
            || (string) $request->getPost('create_test') !== '1') {
            return $result->setData(['message' => (string) __('Order creation permission is required.')]);
        }
        try {
            $website = (int) $request->getPost('website');
            $store = $website ? $this->stores->getWebsite($website)->getDefaultStore()
                : $this->stores->getDefaultStoreView();
            if (!$store || !$store->getId()) {
                return $result->setData(['message' => (string) __('Select a website with a default store.')]);
            }
            $info = $this->connection->check($store, (int) $request->getPost('seen'));
            return $result->setData($info + $this->connection->status((int) $store->getId()));
        } catch (\Throwable $e) {
            return $result->setData(['message' => (string) __(
                'Check interrupted. Refresh this page and check Magento and 77 Pay before retrying.'
            )]);
        }
    }
}
