<?php
/** @var AView|AController $this */
$apiKey = $this->config->get('klaviyo_public_key');
if ($apiKey) { ?>
    <script>
        let orderProducts = <?php js_echo($gaOrderData['items']) ?> || [];
        const order = {
                $event_id: <?php js_echo($gaOrderData['transaction_id']); ?>,
                $value: <?php echo $gaOrderData['total']; ?>,
                company_id: <?php js_echo(storeMap[$gaOrderData['store_id']])?>,
                OrderId: <?php js_echo($gaOrderData['transaction_id']); ?>,
                DiscountCode: <?php js_echo($gaOrderData['coupon']); ?>,
                CouponId: <?php js_echo($gaOrderData['coupon']); ?>,
                DiscountValue: <?php echo $gaOrderData['discount']; ?> || 0,
                ItemNames: <?php js_echo(array_column($gaOrderData['items'], 'item_name')); ?>,
                Items: orderProducts.map
            (i => ({
                ProductID: i.item_id,
                SKU: i.sku,
                ProductName: i.item_name,
                Quantity: i.quantity,
                ItemPrice: i.price,
                ProductURL: i.url,
                ImageURL: i.image_url,
                ProductBrand: i.brand || null,
                Categories: i.categories || []
            })),
                BillingAddress: {
                FirstName: <?php js_echo($gaOrderData['payment_address']['firstName']); ?>,
                LastName:  <?php js_echo($gaOrderData['payment_address']['lastName']); ?>,
                Address1:  <?php js_echo($gaOrderData['payment_address']['address1']); ?>,
                City:      <?php js_echo($gaOrderData['payment_address']['city']); ?>,
                Country:   <?php js_echo($gaOrderData['payment_address']['country']); ?>
            },
            ShippingAddress: {
                FirstName: <?php js_echo($gaOrderData['shipping_address']['firstName']); ?>,
                LastName:  <?php js_echo($gaOrderData['shipping_address']['lastName']); ?>,
                Address1:  <?php js_echo($gaOrderData['shipping_address']['address1']); ?>,
                City:      <?php js_echo($gaOrderData['shipping_address']['city']); ?>,
                Country:   <?php js_echo($gaOrderData['shipping_address']['country']); ?>
            }
        };
        klaviyo.track('Placed Order', order);
    </script>
    <?php
}
?>
