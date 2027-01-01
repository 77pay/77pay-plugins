<?php
namespace Seventyseven;

class Connection {
    public function __construct(private $db, private $config) {}

    public function install(): void {
        $this->db->query("CREATE TABLE IF NOT EXISTS " . DB_PREFIX . "seventyseven_test (
            id int PRIMARY KEY, order_id int DEFAULT 0, order_hash char(64), api_hash char(64),
            checked_at datetime, signed_hash char(64), signed_at datetime, signed_status varchar(40)
        ) ENGINE=InnoDB");
        $this->db->query("INSERT IGNORE INTO " . DB_PREFIX . "seventyseven_test (id) VALUES (1)");
    }

    private function fingerprint(): string {
        return hash('sha256', trim((string)$this->config->get('payment_seventyseven_api_key'))."\n".
            trim((string)$this->config->get('payment_seventyseven_public_key')));
    }

    public function signed(string $status): void {
        $state = preg_match('/^[a-z_]{1,40}$/D', $status) ? $status : '';
        $this->db->query("UPDATE ".DB_PREFIX."seventyseven_test SET signed_hash='".$this->fingerprint()."',
            signed_at=UTC_TIMESTAMP(),signed_status='$state' WHERE id=1");
    }

    public function checked(bool $ok): void {
        $hash = $ok ? $this->fingerprint() : '';
        $this->db->query("UPDATE ".DB_PREFIX."seventyseven_test SET api_hash='$hash',checked_at=UTC_TIMESTAMP() WHERE id=1");
    }

    public function status(): array {
        $t = $this->db->query("SELECT t.*,i.payment_url,i.last_status,o.order_status_id,o.currency_code,o.total,o.currency_value
            FROM ".DB_PREFIX."seventyseven_test t LEFT JOIN ".DB_PREFIX."seventyseven_invoice i ON i.order_id=t.order_id
            LEFT JOIN ".DB_PREFIX."order o ON o.order_id=t.order_id WHERE t.id=1 ORDER BY i.seventyseven_invoice_id DESC LIMIT 1")->row;
        $hash = $this->fingerprint();
        $pem = trim((string)$this->config->get('payment_seventyseven_public_key'));
        $key = Client::validPublicKey($pem) ? openssl_pkey_get_public($pem) : false;
        $s = [
            'bits' => $key ? openssl_pkey_get_details($key)['bits'] : 0,
            'saved' => $key && $this->config->get('payment_seventyseven_api_key') && $this->config->get('payment_seventyseven_status'),
            'checked' => $t['api_hash']===$hash ? $t['checked_at'] : '',
            'signed' => $t['signed_hash']===$hash ? $t['signed_at'].' UTC · '.$t['signed_status'] : '',
            'order' => (int)$t['order_id'],
            'status' => (string)$t['last_status']
        ];
        if (!$s['order']) return $s;
        if ($s['status']==='paid' && (int)$t['order_status_id']===(int)$this->config->get('payment_seventyseven_order_status_id')) {
            $s['complete']=true;
        } elseif (in_array($s['status'],array_merge(Client::FAILED_STATUSES,Client::EXPIRED_STATUSES),true)) {
            $s['ended']=true;
        } elseif ($hash===$t['order_hash'] && $t['currency_code']==='USD' && (float)$t['total']===1.0 && (float)$t['currency_value']===1.0
            && (int)$t['order_status_id']===(int)$this->config->get('payment_seventyseven_pending_status_id')
            && in_array($s['status'],Client::PENDING_STATUSES,true) && Client::paymentUrl((string)$t['payment_url'])) {
            $s['pay']=$t['payment_url'];
        } else {
            $s['blocked']=true;
        }
        return $s;
    }

    public function newOrder(): array {
        $p=DB_PREFIX;
        $usd=(int)($this->db->query("SELECT currency_id FROM ".$p."currency WHERE code='USD' AND status=1")->row['currency_id']??0);
        if (!$usd || $this->config->get('config_currency')!=='USD') throw new \RuntimeException('USD required');
        $pending=(int)$this->config->get('payment_seventyseven_pending_status_id');
        $name=$this->db->escape((string)$this->config->get('config_name'));
        $url=$this->db->escape(HTTP_CATALOG);
        $lang=(int)$this->config->get('config_language_id');
        $method=$this->db->escape(json_encode(['name'=>'77 Pay','code'=>'seventyseven.seventyseven']));
        $this->db->query("INSERT INTO ".$p."order SET store_id=0,store_name='$name',store_url='$url',firstname='77 Pay',
            lastname='Test',email='test@example.invalid',payment_firstname='77 Pay',payment_lastname='Test',
            payment_method='$method',shipping_method='[]',custom_field='[]',payment_custom_field='[]',shipping_custom_field='[]',
            currency_id=$usd,currency_code='USD',currency_value=1,total=1,language_id=$lang,order_status_id=$pending,
            date_added=NOW(),date_modified=NOW(),comment='77 Pay integration test'");
        $id=(int)$this->db->getLastId();
        $this->db->query("UPDATE ".$p."seventyseven_test SET order_id=$id,order_hash='".$this->fingerprint()."' WHERE id=1");
        $this->db->query("INSERT INTO ".$p."order_product SET order_id=$id,product_id=0,name='77 Pay integration test',model='77 Pay',quantity=1,price=1,total=1");
        $this->db->query("INSERT INTO ".$p."order_total SET order_id=$id,extension='opencart',code='total',title='Total',value=1,sort_order=1");
        $this->db->query("INSERT INTO ".$p."order_history SET order_id=$id,order_status_id=$pending,notify=0,comment='77 Pay integration test',date_added=NOW()");
        return $this->db->query("SELECT * FROM ".$p."order WHERE order_id=$id")->row;
    }
}
