<?php
/** @var AView|AController $this */
$apiKey = $this->config->get('klaviyo_public_key');
$customerInfo = [
        'email' => $this->customer->isLogged()
                ? $this->customer->getEmail()
                : $this->session->data['fc']['guest']['email'],
        'firstname' => $this->customer->isLogged()
                ? $this->customer->getFirstName()
                : $this->session->data['fc']['guest']['firstname'],
        'lastname' => $this->customer->isLogged()
                ? $this->customer->getLastName()
                : $this->session->data['fc']['guest']['lastname']
];
// note: do not use shopTxtId constant here. It is defined at request start,
// but guest can be reassigned to another company within the same request
/** @see ExtensionUcbCustom::onControllerResponsesCheckoutPay_InitData() */
$klCompanyId = array_search((int)$this->session->data['store_id'], storeMap);
if ($apiKey && $customerInfo['email']) { ?>
<script>
    window.klCompanyId = <?php js_echo($klCompanyId)?>;
    klaviyo.identify({
        $email: <?php js_echo($customerInfo['email']); ?>,
        $first_name: <?php js_echo($customerInfo['firstname']); ?>,
        $last_name: <?php js_echo($customerInfo['lastname']); ?>,
        company_id: window.klCompanyId
    });
    <?php $cart_products = $this->cart->getProducts() + $this->cart->getVirtualProducts();
    $product_ids = array_column($cart_products, 'product_id');
    $resource = new AResource('image');
    $thumbnails = $product_ids
        ? $resource->getMainThumbList(
            'products',
            $product_ids,
            $this->config->get('config_image_thumb_width'),
            $this->config->get('config_image_thumb_height')
        )
        : [];
    
    $items = [];
    $i=0;
    foreach($cart_products as $product) {
        $thumbnail = $thumbnails[$product['product_id']] ?: [];
        $items[$i] = [
                'ProductId'   => $product['product_id'],
                'ProductName' => $product['name'],
                'SKU'         => $product['sku'],
                'Quantity'    => $product['quantity'],
                'ItemPrice'   => $product['price'],
                'ProductURL'  => $this->html->getSEOURL('product/product', '&product_id='.$product['product_id']),
                'ProductImage'=> $thumbnail
        ];
        $i++;
    }
?>
    klaviyo.track(
        'Started Checkout',
        {
            $event_id: <?php js_echo($this->session->data['fc']['cart_key'])?>,
            $value:    <?php echo $this->cart->getFinalTotal()?>,
            company_id: window.klCompanyId,
            CheckoutURL: location.href,
            ItemNames: <?php js_echo(array_column($cart_products, 'name'))?>,
            Items: <?php js_echo($items)?>
        }
    );
</script>
<?php } ?>
