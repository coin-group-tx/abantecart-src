<?php
/** @noinspection PhpMultipleClassDeclarationsInspection */

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}

/**
 * Promotion extension hooks.
 *
 * Gift products bonus ("gift_products"):
 *  - after every change of the cart content conditions of active promotions are checked
 *    and gift products are added to the cart (or removed from it);
 *  - gift item is a separate cart line, marked with special empty option GIFT_OPTION_KEY.
 *    Empty option value is skipped by ACart::buildProductDetails(), so it does not affect the product
 *    but gives a separate cart key, so a gift never mixes with the same product bought by the customer;
 *  - price of the gift cart line is set to zero in ACart::buildProductDetails() hook.
 */
class ExtensionPromotion extends Extension
{
    /** option key that marks gift cart line */
    const string GIFT_OPTION_KEY = 'promotion_gift';

    /** @var bool prevents recursion while gifts are synchronizing with the cart */
    protected static $syncInProgress = false;

    protected function isEnabled()
    {
        return (bool) Registry::getInstance()->get('config')?->get('promotion_status');
    }

    /**
     * Options of gift cart line
     *
     * @return array
     */
    public static function getGiftOptions()
    {
        return [self::GIFT_OPTION_KEY => ''];
    }

    /**
     * @param array|null $options - options of the cart line
     *
     * @return bool
     */
    public static function isGiftOptions($options)
    {
        return is_array($options) && array_key_exists(self::GIFT_OPTION_KEY, $options);
    }

    /* ---------------------------------------------------------------------------------------------
     * Cart content tracking
     * ------------------------------------------------------------------------------------------- */

    /**
     * pages/checkout/cart: add/remove product by GET and update quantities by POST
     */
    public function onControllerPagesCheckoutCart_ProcessData()
    {
        // common "processData" point (POST update of quantities) has no name
        $pointName = func_num_args() ? func_get_arg(0) : null;
        if (!is_string($pointName) || $pointName === '' || in_array($pointName, ['add_product', 'remove_product'])) {
            $this->syncGiftProducts();
        }
    }

    /**
     * pages/checkout/cart: re-check gifts on cart page load (customer login, cart merge, expired promotion etc.)
     */
    public function onControllerPagesCheckoutCart_InitData()
    {
        if ($this->baseObject_method == 'main') {
            $this->syncGiftProducts();
        }
    }

    /**
     * pages/checkout/fast_checkout: re-check gifts before checkout
     */
    public function onControllerPagesCheckoutFastCheckout_InitData()
    {
        if ($this->baseObject_method == 'main') {
            $this->syncGiftProducts();
        }
    }

    /**
     * responses/product/product: ajax add/update/remove of cart products
     */
    public function onControllerResponsesProductProduct_UpdateData()
    {
        if (in_array(
            $this->baseObject_method,
            ['addToCart', 'updateQuantityCart', 'removeProductFromCart', 'editCartProduct', 'removeFromCart']
        )) {
            $this->syncGiftProducts();
        }
    }

    /**
     * responses/checkout/cart: ajax add/update/remove of cart products
     */
    public function onControllerResponsesCheckoutCart_UpdateData()
    {
        /** @var ControllerResponsesCheckoutCart $that */
        $that = $this->baseObject;
        if ($this->baseObject_method == 'main'
            && (isset($that->request->post['quantity']) || isset($that->request->post['remove']))
        ) {
            $this->syncGiftProducts();
        }
    }

    /* ---------------------------------------------------------------------------------------------
     * Zero price of gift cart line.
     * Hook name is built from the real class of the cart object,
     * so the hook is needed for base ACart and for its siblings (UcbCart of ucb_custom extension).
     * ------------------------------------------------------------------------------------------- */

    public function onACart_ProcessData()
    {
        $this->processCartProductDetails(func_get_args());
    }

    public function onUcbCart_ProcessData()
    {
        $this->processCartProductDetails(func_get_args());
    }

    /**
     * @param array $hookArgs - [point name, arguments of the cart method, result]
     */
    protected function processCartProductDetails(array $hookArgs)
    {
        if (!str_ends_with((string) $this->baseObject_method, '::buildProductDetails')) {
            return;
        }
        /** @var ACart $cart */
        $cart = $this->baseObject;
        // arguments of ACart::buildProductDetails($product_id, $quantity, $options)
        $options = $hookArgs[1][2] ?? [];
        if (!self::isGiftOptions($options) || !$cart->data['output']) {
            return;
        }
        $cart->data['output']['price'] = 0.0;
        $cart->data['output']['total'] = 0.0;
        $cart->data['output']['promotion_gift'] = true;
        // quantity of a gift is set by the promotion bonus.
        // Prevent ACart::getProducts() from changing it by product minimum/maximum,
        // otherwise cart and gift sync would fight on every request
        $cart->data['output']['minimum'] = 1;
        $cart->data['output']['maximum'] = 0;
    }

    /* ---------------------------------------------------------------------------------------------
     * Gift products synchronization
     * ------------------------------------------------------------------------------------------- */

    /**
     * Checks conditions of promotions and adds/removes gift products into/from the cart
     *
     * @return void
     */
    protected function syncGiftProducts()
    {
        if (IS_ADMIN === true || self::$syncInProgress) {
            return;
        }
        self::$syncInProgress = true;
        try {
            $registry = Registry::getInstance();
            /** @var ACart $cart */
            $cart = $registry->get('cart');
            if (!$cart) {
                return;
            }

            // gift products which must be in the cart: [product_id => quantity]
            $required = [];
            if ($this->isEnabled()) {
                /** @var ModelTotalPromotionTotal $mdl */
                $mdl = $registry->get('load')->model('total/promotion_total');
                $required = $mdl->getGiftProducts();
            }

            // gift lines which are in the cart now: [product_id => [key, qty]]
            $present = [];
            foreach (array_keys($cart->getProducts(true)) as $key) {
                $line = $cart->getProduct($key);
                if (!self::isGiftOptions($line['options'] ?? null)) {
                    continue;
                }
                list($productId,) = explode(':', (string) $key);
                $present[(int) $productId] = ['key' => $key, 'qty' => (int) $line['qty']];
            }

            $changed = false;
            foreach ($present as $productId => $item) {
                if (!isset($required[$productId])) {
                    $cart->remove($item['key']);
                    $changed = true;
                } elseif ($item['qty'] != $required[$productId]) {
                    $cart->update($item['key'], $required[$productId], false);
                    $changed = true;
                }
            }
            foreach ($required as $productId => $qty) {
                if (!isset($present[$productId])) {
                    $cart->add($productId, $qty, self::getGiftOptions());
                    $changed = true;
                }
            }

            if ($changed) {
                $cart->getProducts(true);
            }
        } catch (Exception|Error $e) {
            Registry::getInstance()->get('log')?->write(
                'Promotion extension: gift products sync error: ' . $e->getMessage()
            );
        } finally {
            self::$syncInProgress = false;
        }
    }
}
