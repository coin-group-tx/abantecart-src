<?php
/** @noinspection PhpMultipleClassDeclarationsInspection */

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}

/**
 * @property ModelCatalogProduct $model_catalog_product
 * @property ModelCatalogManufacturer $model_catalog_manufacturer
 * @property ModelAccountAddress $model_account_address
 *
 */
class ModelTotalPromotionTotal extends Model
{
    protected $total;
    protected $total_data;
    protected $taxes;

    public function getTotal(&$total_data, &$total, &$taxes)
    {
        $status = $this->config->get('promotion_total_status');

        if (!$this->config->get('promotion_cart')
            && in_array($this->request->get['rt'], ['checkout/cart', 'r/checkout/cart/recalc_totals'])
        ) {
            $status = 0;
        }
        if (!$this->config->get('promotion_status')) {
            $status = 0;
        }
        if ($status) {
            $this->total_data = $total_data;
            $this->total = $total;
            $this->taxes = $taxes;
            $this->_apply();
            $total_data = $this->total_data;
            $total = $this->total;
            $taxes = $this->taxes;
        }
    }

    private function _apply()
    {
        foreach ($this->getActivePromotions() as $promotion) {
            $result = $this->_check_conditions($promotion['conditions']);

            if ($result) {
                $res = $this->_apply_bonuses($promotion['name'], $promotion['bonuses']);
                if ($res && $promotion['stop']) {
                    break;
                }
            }
        }
    }

    /**
     * Returns gift products of promotions whose conditions are met by the current cart content
     *
     * @return array [product_id => quantity]
     * @throws AException
     */
    public function getGiftProducts()
    {
        $output = [];
        foreach ($this->getActivePromotions() as $promotion) {
            $gifts = [];
            foreach ((array) $promotion['bonuses'] as $bonus) {
                if ($bonus['object'] != 'gift_products' || !is_array($bonus['products'])) {
                    continue;
                }
                foreach ($bonus['products'] as $productId => $item) {
                    $productId = (int) ($item['product_id'] ?? $productId);
                    $qty = max(1, (int) $item['quantity']);
                    if ($productId) {
                        $gifts[$productId] = ($gifts[$productId] ?? 0) + $qty;
                    }
                }
            }
            if (!$gifts || !$this->_check_conditions($promotion['conditions'])) {
                continue;
            }
            foreach ($gifts as $productId => $qty) {
                $output[$productId] = ($output[$productId] ?? 0) + $qty;
            }
            if ($promotion['stop']) {
                break;
            }
        }
        return $output;
    }

    /**
     * Cart products without gift lines (gifts must not affect promotion conditions)
     *
     * @return array
     * @throws AException
     */
    protected function getCartProducts()
    {
        $output = [];
        foreach ($this->cart->getProducts() as $key => $product) {
            $line = $this->cart->getProduct($key);
            if (class_exists('ExtensionPromotion') && ExtensionPromotion::isGiftOptions($line['options'] ?? null)) {
                continue;
            }
            $output[$key] = $product;
        }
        return $output;
    }

    /**
     * Enabled promotions which are active for current date, ordered by priority
     *
     * @return array
     * @throws AException
     */
    protected function getActivePromotions()
    {
        $promotions = $this->cache->pull('promotions');
        if ($promotions === false) {
            $sql = "SELECT p.*, 
                        COALESCE(`end_date`, '2200-00-00 00:00:00') as end_date,  
                        COALESCE(pd.name,'promotion') as name
                    FROM " . $this->db->table('promotions') . " p
                    LEFT JOIN " . $this->db->table('promotion_descriptions') . " pd
                        ON (pd.promotion_id=p.promotion_id 
                            AND pd.language_id = '" . $this->language->getLanguageID() . "')
                    WHERE `status` = '1'
                    ORDER BY priority;";

            $promotions = $this->db->query($sql);
            $promotions = $promotions->rows;
            foreach ($promotions as &$promo) {
                $promo['conditions'] = unserialize($promo['conditions']);
                $promo['conditions']['relation']['value'] = !($promo['conditions']['relation']['value'] == 'false');
                $promo['bonuses'] = unserialize($promo['bonuses']);
            }
            unset($promo);
            $this->cache->push('promotions', $promotions);
        }

        $output = [];
        foreach ((array) $promotions as $promotion) {
            $start_date = strtotime($promotion['start_date']);
            $end_date = $promotion['end_date'] != '0000-00-00 00:00:00' ? strtotime($promotion['end_date']) : false;
            $end_date = $end_date === false ? (time() + 86400) : $end_date;
            if (time() < $start_date || time() > $end_date) {
                continue;
            }
            $output[] = $promotion;
        }
        return $output;
    }

    /**
     * @param array $conditions
     *
     * @return bool|null
     * @throws AException
     */
    private function _check_conditions($conditions)
    {
        if (!is_array($conditions['conditions'])) {
            return null;
        }

        foreach ($conditions['conditions'] as $condition) {
            $result = $this->_check_condition($condition);
            if ($conditions['relation']['if'] == 'any'
                && $result === $conditions['relation']['value']
            ) {
                return true;
            } elseif ($conditions['relation']['if'] == 'all'
                && $result !== $conditions['relation']['value']
            ) {
                return false;
            }
        }

        // if still not returned
        return !($conditions['relation']['if'] == 'any');
    }

    /**
     * @param array $condition
     *
     * @return bool|null
     * @throws AException
     */
    private function _check_condition(array $condition)
    {
        if (!$condition['object']) {
            return null;
        }
        switch ($condition['object']) {
            case 'products':
                $products = $this->getCartProducts();
                $condProductIds = filterIntegerIdList($condition['value']);
                $quantity = trim((string)($condition['quantity'] ?? ''));
                if ($quantity === '' || !$condition['qty_operator']) {
                    $products_ids = filterIntegerIdList(array_column($products, 'product_id'));
                    return $this->_run_comparison($products_ids, $condProductIds, $condition['operator']);
                }

                // sum quantities by product_id (the same product can be in the cart with different options)
                $cartQuantities = [];
                foreach ($products as $product) {
                    $pid = (int)$product['product_id'];
                    $cartQuantities[$pid] = ($cartQuantities[$pid] ?? 0) + (int)$product['quantity'];
                }
                // products from condition which are in the cart and match quantity rule
                $matched = [];
                foreach ($condProductIds as $pid) {
                    if (isset($cartQuantities[$pid])
                        && $this->_run_comparison($cartQuantities[$pid], (int)$quantity, $condition['qty_operator'])
                    ) {
                        $matched[] = $pid;
                    }
                }
                return $condition['operator'] == 'notin' ? !$matched : (bool)$matched;
            case 'product_price':
                $products = $this->getCartProducts();
                foreach ($products as $product) {
                    if ($this->_run_comparison($product['price'], $condition['value'], $condition['operator'])) {
                        return true;
                    }
                }
                return false;
            case 'categories':
                $products = $this->getCartProducts();
                $cartCategories = [];
                foreach ($products as $product) {
                    $cartCategories = array_merge($cartCategories, $product['categories']);
                }
                $cartCategories = filterIntegerIdList($cartCategories);
                return $this->_run_comparison(
                    $cartCategories,
                    filterIntegerIdList($condition['value']),
                    $condition['operator']
                );
            case 'brands':
                $products = $this->getCartProducts();
                $cart_brands = filterIntegerIdList(array_column($products, 'manufacturer_id'));
                return $this->_run_comparison(
                    $cart_brands,
                    filterIntegerIdList($condition['value']),
                    $condition['operator']
                );
            case 'customers':
                $customer = $this->customer->getId();
                return $this->_run_comparison($customer, $condition['value'], $condition['operator']);
            case 'customer_groups':
                if ($this->customer->isLogged()) {
                    $customerGroupId = $this->customer->getCustomerGroupId();
                } else {
                    $customerGroupId = (int)$this->config->get('config_customer_group_id');
                }
                return $this->_run_comparison($customerGroupId, $condition['value'], $condition['operator']);
            case 'customer_country':
            case 'customer_postcode':
                if ($this->customer->isLogged()) {
                    $address_id = $this->session->data['fc']['shipping_address_id'];
                    $address_id = $address_id ?: $this->customer->getAddressId();

                    $this->load->model('account/address');
                    $res = $this->model_account_address->getAddress($address_id);
                } else {
                    $res = [
                        'country_id' => (int)$this->session->data['fc']['guest']['country_id'],
                        'postcode'   => $this->session->data['fc']['guest']['postcode']
                    ];
                }

                if ($condition['object'] == 'customer_country') {
                    $id = (int)$res['country_id'];
                } else {
                    $id = (int)$res['postcode'];
                }
                return $this->_run_comparison($id, $condition['value'], $condition['operator']);
            case 'order_subtotal':
                $subtotal = $this->cart->getSubtotal();
                if (!in_array($condition['operator'], ['in', 'notin'])) {
                    $condition['value'] = (float)$condition['value'];
                } else {
                    $condition['value'] = array_map('floatval', explode(',', $condition['value']));
                }
                return $this->_run_comparison(
                    $subtotal,
                    $condition['value'],
                    $condition['operator']
                );
            case 'order_product_count':
                $products_count = array_sum(array_map('intval', array_column($this->getCartProducts(), 'quantity')));
                if (!in_array($condition['operator'], ['in', 'notin'])) {
                    $condition['value'] = (int)$condition['value'];
                } else {
                    $condition['value'] = array_map('intval', explode(',', $condition['value']));
                }
                return $this->_run_comparison($products_count, $condition['value'], $condition['operator']);
            case 'order_product_weight':
                $weight = round($this->cart->getWeight(), 2);
                if (!in_array($condition['operator'], ['in', 'notin'])) {
                    $condition['value'] = round((float)$condition['value'], 2);
                } else {
                    $condition['value'] = array_map('floatval', explode(',', $condition['value']));
                }
                return $this->_run_comparison($weight, $condition['value'], $condition['operator']);
            case 'payment_method':
                $payment_method = $this->session->data['payment_method']['id']
                    ?? $this->session->data['fc']['payment_method']['id'];
                return $this->_run_comparison($payment_method, $condition['value'], $condition['operator']);
            case 'shipping_method':
                $shipping_method = $this->session->data['shipping_method']['id']
                    ?? $this->session->data['fc']['shipping_method']['id'];
                $shipping_method = explode('.', $shipping_method);
                $shipping_method = $shipping_method[0];
                return $this->_run_comparison($shipping_method, $condition['value'], $condition['operator']);
            case 'coupon_code':
                $coupon_code = $this->session->data['coupon'] ?? $this->session->data['fc']['coupon'];
                return $this->_run_comparison($coupon_code, $condition['value'], $condition['operator']);
        }
        return null;
    }

    /**
     * @param mixed $value1
     * @param mixed $value2
     * @param string $operator
     *
     * @return bool
     */
    protected function _run_comparison($value1, $value2, $operator)
    {
        switch ($operator) {
            case 'eq':
                return ($value1 == $value2);
            case 'neq':
                return ($value1 != $value2);
            case 'eqlt':
                return ($value1 <= $value2);
            case 'eqgt':
                return ($value1 >= $value2);
            case 'lt':
                return ($value1 < $value2);
            case 'gt':
                return ($value1 > $value2);
            case 'in':
                $value2 = (array)$value2;
                if (!is_array($value1)) {
                    return in_array($value1, $value2);
                } else {
                    return (bool)array_intersect($value1, $value2);
                }
            case 'notin':
                $value2 = (array)$value2;
                if (!is_array($value1)) {
                    return !in_array($value1, $value2);
                } else {
                    return !array_intersect($value1, $value2);
                }
            case 'ctn':
                return str_contains((string)$value1, (string)$value2);
            case 'nctn':
                return !str_contains((string)$value1, (string)$value2);
            default:
                return false;
        }
    }

    /**
     * @param string $promotions_name
     * @param array $bonuses
     *
     * @return bool
     * @throws AException
     */
    private function _apply_bonuses($promotions_name, $bonuses)
    {
        $applied = [];
        $discount = 0;

        foreach ($bonuses as $bonus) {
            if (!in_array($bonus['object'], $applied)) {
                $bonus_discount = $this->_process_bonus($bonus);
                if (($discount + $bonus_discount) > $this->total) {
                    break; // prevent negative total
                }
                $discount += $bonus_discount;
            }
            $applied[] = $bonus['object'];
        }
        if ($discount) {
            $this->total_data[] = [
                'id'         => 'promotion',
                'title'      => $promotions_name,
                'text'       => ' - ' . $this->currency->format($discount),
                'value'      => -$discount,
                'sort_order' => $this->config->get('promotion_total_sort_order'),
                'total_type' => $this->config->get('promotion_total_total_type'),
            ];
            $this->total -= $discount;
            foreach ($this->cart->getProducts() as $product) {
                if ($product['tax_class_id']) {
                    $this->taxes[$product['tax_class_id']]['total'] -= $discount;
                    $this->taxes[$product['tax_class_id']]['tax'] -= $this->tax->calcTotalTaxAmount(
                            $product['total'], $product['tax_class_id']
                        ) - $this->tax->calcTotalTaxAmount($product['total'] - $discount, $product['tax_class_id']);
                }
            }

            return true;
        }
        return false;
    }

    /**
     * @param array $bonus
     *
     * @return bool|float|int|null
     * @throws AException
     */
    protected function _process_bonus(array $bonus)
    {
        $bonus['value'] = !isset($bonus['value']) ? [] : $bonus['value'];
        $discount = 0;
        switch ($bonus['object']) {
            case 'order_discount':
                $subtotal = false;
                foreach ($this->total_data as $item) {
                    if ($item['id'] == 'subtotal') {
                        $subtotal = $item['value'];
                        break;
                    }
                }
                if ($subtotal === false) {
                    return null;
                }

                $discount = $this->_get_discount($bonus['operator'], $subtotal, $bonus['value']);

                break;
            case 'free_shipping':
                $shipping_cost = false;
                foreach ($this->total_data as $item) {
                    if ($item['id'] == 'shipping') {
                        $shipping_method = $this->session->data['shipping_method']['id'] ?? $this->session->data['fc']['shipping_method']['id'];
                        $shipping_method = explode('.', $shipping_method);
                        $shipping_method = $shipping_method[0];

                        if (in_array($shipping_method, $bonus['value'])) {
                            $shipping_cost = $item['value'];
                            break;
                        }
                    }
                }
                if ($shipping_cost === false) {
                    return null;
                }
                $discount = $shipping_cost;
                break;
            case 'discount_products':
                $products = $this->cart->getProducts();
                foreach ($products as $product) {
                    if (in_array($product['product_id'], array_keys($bonus['products']))) {
                        $total = $product['price'] * $bonus['products'][$product['product_id']]['quantity'];
                        $discount += $this->_get_discount($bonus['operator'], $total, $bonus['value']);
                        unset($bonus['products'][$products['product_id']]); // prevent repetition of bonus
                    }
                }
                break;
            case 'free_products':
                $products = $this->cart->getProducts();
                foreach ($products as $product) {
                    if (in_array($product['product_id'], array_keys($bonus['products']))) {
                        $discount += $product['price'] * $bonus['products'][$product['product_id']]['quantity'];
                        unset($bonus['products'][$products['product_id']]); // prevent repetition of bonus
                    }
                }
                break;
        }
        return $discount;
    }

    /**
     * @param string $operator
     * @param float $price
     * @param float $value
     * @return float|int
     */
    protected function _get_discount(string $operator, float $price, float $value)
    {
        $discount = 0;
        if ($operator == 'to_prc') {
            $discount = $price * (100 - $value) / 100;
        } elseif ($operator == 'by_prc') {
            $discount = $price * $value / 100;
        } elseif ($operator == 'to_fixed') {
            $discount = $price - $value;
        } elseif ($operator == 'by_fixed') {
            $discount = $value;
        }

        if ($discount < 0) {
            $discount = 0;
        }

        return $discount;
    }
}