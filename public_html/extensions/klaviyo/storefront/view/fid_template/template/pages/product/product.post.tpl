<?php
/** @var AView|AController $this */
$apiKey = $this->config->get('klaviyo_public_key');
if($apiKey){ ?>
<script type="text/javascript">
    klaviyo.track("Viewed Product", {
        Title: <?php js_echo($product_info['name']);?>,
        ItemId: <?php js_echo($product_info['product_id']);?>,
        Categories: <?php js_echo(array_values((array)$product_info['categories']));?>,
        ImageUrl: <?php js_echo($image_main['main_url'] ? 'https:'.$image_main['main_url'] : '');?>,
        Url: window.location.href,
        company_id: <?php js_echo(shopTxtId)?>,
        Metadata: {
            Brand: <?php js_echo($manufacturer);?>,
            Price: <?php js_echo($price);?>,
            CompareAtPrice: <?php js_echo($special);?>
        }
    });
    $(document).ready(function() {
        $(document).on('click', '#product_add_to_cart', function () {
            const product = {
                ProductID: <?php js_echo($product_info['product_id']);?>,
                SKU: <?php js_echo($product_info['sku']);?>,
                ProductName: <?php js_echo($product_info['name']);?>,
                Quantity: $('input[name=quantity]').val(),
                Price: <?php js_echo($special ? $special_num : $price_num);?>,
                ImageURL: <?php js_echo($image_main['main_url']);?>,
                URL: window.location.href,
                Categories: <?php js_echo(array_values((array)$product_info['categories']));?>,
                Brand: <?php js_echo($manufacturer);?>,
            };
            klaviyo.track('Added to Cart', product);
        });
    })
</script>
<?php } ?>
