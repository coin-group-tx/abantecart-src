<?php
/** @noinspection PhpUnused */

/** @noinspection PhpMultipleClassDeclarationsInspection */

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}

/**
 * @property AForm $form
 */
class ControllerResponsesListingGridPromotion extends AController
{
    protected $form;

    public function main()
    {
        //init controller data
        $this->extensions->hk_InitData($this, __FUNCTION__);

        $this->loadLanguage('promotion/promotion');
        /** @var ModelSalePromotion $mdl */
        $mdl = $this->loadModel('sale/promotion');

        //Prepare filter config
        $grid_filter_params = ['name'];
        $filter = new AFilter(['method' => 'post', 'grid_filter_params' => $grid_filter_params]);
        $filter_data = $filter->getFilterData();

        $total = $mdl->getPromotions($filter_data, 'total_only');
        $response = new stdClass();
        $response->page = $filter->getParam('page');
        $response->total = $filter->calcTotalPages($total);
        $response->records = $total;
        $response->userdata = new stdClass();
        $results = $mdl->getPromotions($filter_data);

        $results = !$results ? [] : $results;

        $i = 0;
        foreach ($results as $result) {
            $dateRange = dateISO2Display(
                $result['start_date'],
                $this->language->get('date_format_short') . ' ' . $this->language->get('time_format_short')
            );
            if ($result['end_date'] != '0000-00-00 00:00:00') {
                $dateRange .= ' - ' . dateISO2Display(
                        $result['end_date'],
                        $this->language->get('date_format_short') . ' ' . $this->language->get('time_format_short')
                    );
            } else {
                $dateRange .= ' - ' . $this->language->get('promotion_no_expiration');
            }

            $response->rows[$i]['id'] = $result['promotion_id'];
            $response->rows[$i]['cell'] = [
                $result['name'],
                $this->html->buildInput(
                    [
                        'name'  => 'priority[' . $result['promotion_id'] . ']',
                        'value' => $result['priority'],
                    ]
                ),
                $dateRange,
                $this->html->buildCheckbox(
                    [
                        'name'  => 'status[' . $result['promotion_id'] . ']',
                        'value' => $result['status'],
                        'style' => 'btn_switch',
                    ]
                ),

            ];
            $i++;
        }
        //update controller data
        $this->extensions->hk_UpdateData($this, __FUNCTION__);

        $this->load->library('json');
        $this->response->setOutput(AJson::encode($response));
    }

    public function getFieldsByConditionObject($value = null)
    {
        $this->loadLanguage('promotion/promotion');

        $promo = new APromotion();
        $cond_objects = $promo->getConditionObjects();
        if (!in_array($this->request->post['condition_object'], $cond_objects)) {
            return;
        }

        $this->form = new AForm ('HT');
        $this->form->setForm(
            [
                'form_name' => 'promotionFrm',
                'update'    => $this->html->getSecureURL(
                    'listing_grid/promotion/update_field',
                    '&promotion_id=' . $this->request->get['promotion_id']
                ),
            ]
        );
        /**
         * @see _getFieldsForProducts()
         * @see _getFieldsForProductPrice()
         * @see _getFieldsForCategories()
         * @see _getFieldsForBrands()
         * @see _getFieldsForCouponCode()
         * @see _getFieldsForCustomerCountry()
         * @see _getFieldsForCustomerGroups()
         * @see _getFieldsForCustomerPostCode()
         * @see _getFieldsForCustomers()
         * @see _getFieldsForOrderProductCount()
         * @see _getFieldsForOrderProductWeight()
         * @see _getFieldsForOrderSubtotal()
         * @see _getFieldsForPaymentMethod()
         * @see _getFieldsForShippingMethod()
         */
        $method = '_getFieldsFor' . str_replace(
                ' ',
                '',
                ucwords(str_replace('_', ' ', $this->request->post['condition_object']))
            );
        if (method_exists($this, $method)) {
            $response = call_user_func([$this, $method], $value);
        } else {
            throw new AException(AC_ERR_CLASS_METHOD_NOT_EXIST, 'Method ' . $method . ' not found');
        }
        if ($response['fields']) {
            $value = $this->request->post['condition_object'];
            $response['fields'] .= $this->form->getFieldHtml(
                [
                    'type'  => 'hidden',
                    'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][object]',
                    'value' => $value,
                ]
            );
        }

        $this->load->library('json');
        $this->response->setOutput(AJson::encode($response));
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForProducts(?array $value = [])
    {
        $listing_data = [];
        if (is_array($value['value']) && $value['value']) {
            /** @var ModelCatalogProduct $mdl */
            $mdl = $this->loadModel('catalog/product');
            $filter = ['subsql_filter' => 'p.product_id IN (' . implode(',', $value['value']) . ')'];
            $results = $mdl->getProducts($filter);
            if ($results) {
                $resource = new AResource('image');
                foreach ($results as $r) {
                    $product_id = $r['product_id'];
                    $thumbnail = $resource->getMainThumb(
                        'products',
                        $product_id,
                        (int) $this->config->get('config_image_grid_width'),
                        (int) $this->config->get('config_image_grid_height'),
                        true
                    );

                    $listing_data[$product_id] = [
                        'name'  => $r['name'] . ($r['model'] ? " (" . $r['model'] . ")" : ''),
                        'image' => $thumbnail['thumb_html'],
                        'url'   => $this->html->getSecureURL('catalog/product/update', '&product_id=' . $product_id),
                    ];
                }
            }
        }

        $response['text'] = $this->language->get('entry_products');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => $value['operator'],
            ]
        );

        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'        => 'multiselectbox',
                'name'        => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'       => !$value ? '' : $value['value'],
                'options'     => $listing_data,
                'style'       => 'chosen',
                'ajax_url'    => $this->html->getSecureURL('r/product/product/products'),
                'placeholder' => $this->language->get('text_select_from_lookup'),
            ]
        );

        // optional quantity of the selected product(s) in the cart. Empty value means "do not check quantity"
        $response['fields'] .= $this->language->get('entry_product_quantity');
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][qty_operator]',
                'options' => [
                    'eq'   => $this->language->get('text_equal'),
                    'neq'  => $this->language->get('text_not_equal'),
                    'eqlt' => $this->language->get('text_equal_or_less'),
                    'eqgt' => $this->language->get('text_equal_or_greater'),
                    'lt'   => $this->language->get('text_less'),
                    'gt'   => $this->language->get('text_greater'),
                ],
                'value'   => $value['qty_operator'] ?? 'eqgt',
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][quantity]',
                'value' => $value['quantity'] ?? '',
                'style' => 'small-field',
            ]
        );

        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForProductPrice(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_product_price');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'eq'   => $this->language->get('text_equal'),
                    'neq'  => $this->language->get('text_not_equal'),
                    'eqlt' => $this->language->get('text_equal_or_less'),
                    'eqgt' => $this->language->get('text_equal_or_greater'),
                    'lt'   => $this->language->get('text_less'),
                    'gt'   => $this->language->get('text_greater'),
                ],
                'value'   => $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][value]',
                'value' => !$value ? '' : $value['value'],
                'style' => 'small-field',
            ]
        );
        $response['fields'] .= '(' . $this->config->get('config_currency') . ')';
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForCategories(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_categories');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );
        /** @var ModelCatalogCategory $mdl */
        $mdl = $this->loadModel('catalog/category');
        $results = $mdl->getCategories(0);
        $categories = array_column($results, 'name', 'category_id');

        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'        => 'checkboxgroup',
                'name'        => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'       => !$value ? '' : $value['value'],
                'options'     => $categories,
                'style'       => 'chosen',
                'placeholder' => $this->language->get('text_select_category'),
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForBrands(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_brands');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );
        /** @var ModelCatalogManufacturer $mdl */
        $mdl = $this->loadModel('catalog/manufacturer');
        $results = $mdl->getManufacturers();
        $manufacturers = array_column($results, 'name', 'manufacturer_id');
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'        => 'checkboxgroup',
                'name'        => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'       => !$value ? '' : $value['value'],
                'options'     => $manufacturers,
                'style'       => 'chosen',
                'placeholder' => $this->language->get('text_select_manufacturer'),
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForCustomers(?array $value = [])
    {
        $listing_data = [];
        if (is_array($value['value'])) {
            /** @var ModelSaleCustomer $mdl */
            $mdl = $this->loadModel('sale/customer');
            foreach ($value['value'] as $customer_id) {
                $result = $mdl->getCustomer($customer_id);
                $listing_data[$customer_id] = $result['firstname'] . ' ' . $result['lastname'];
            }
        }

        $response['text'] = $this->language->get('entry_customers');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );

        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'        => 'multiselectbox',
                'name'        => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'       => !$value ? '' : $value['value'],
                'options'     => $listing_data,
                'style'       => 'chosen',
                'ajax_url'    => $this->html->getSecureURL('r/listing_grid/customer/customers'),
                'placeholder' => $this->language->get('text_select_from_lookup'),
            ]
        );

        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForCustomerGroups(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_customer_groups');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => $value['operator'],
            ]
        );
        /** @var ModelSaleCustomerGroup $mdl */
        $mdl = $this->loadModel('sale/customer_group');
        $results = $mdl->getCustomerGroups();
        $customers = [];
        foreach ($results as $r) {
            $customers[$r['customer_group_id']] =
                $r['name']
                . (($r['customer_group_id'] == $this->config->get('config_customer_group_id'))
                    ? $this->language->get('text_default')
                    : null);
        }

        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'      => 'checkboxgroup',
                'name'      => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'     => !$value ? '' : $value['value'],
                'options'   => $customers,
                'scrollbox' => true,
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForCustomerCountry(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_customer_country');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => $value['operator'],
            ]
        );
        /** @var ModelLocalisationCountry $mdl */
        $mdl = $this->loadModel('localisation/country');
        $results = $mdl->getCountries();
        $countries = array_column($results, 'name', 'country_id');
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'      => 'checkboxgroup',
                'name'      => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'     => !$value ? '' : $value['value'],
                'options'   => $countries,
                'scrollbox' => true,
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForCustomerPostCode(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_customer_postcode');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'eq'    => $this->language->get('text_equal'),
                    'neq'   => $this->language->get('text_not_equal'),
                    'ctn'   => $this->language->get('text_contain'),
                    'nctn'  => $this->language->get('text_not_contain'),
                    'in'    => $this->language->get('text_in_comma'),
                    'notin' => $this->language->get('text_not_in_comma'),
                ],
                'value'   => $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][value]',
                'value' => (is_array($value['value']) ? implode(', ', $value['value']) : $value['value']),
                'style' => 'medium-field',
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForOrderSubtotal(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_order_subtotal');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'eq'    => $this->language->get('text_equal'),
                    'neq'   => $this->language->get('text_not_equal'),
                    'eqlt'  => $this->language->get('text_equal_or_less'),
                    'eqgt'  => $this->language->get('text_equal_or_greater'),
                    'lt'    => $this->language->get('text_less'),
                    'gt'    => $this->language->get('text_greater'),
                    'in'    => $this->language->get('text_in_comma'),
                    'notin' => $this->language->get('text_not_in_comma'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][value]',
                'value' => !$value ? '' : $value['value'],
                'style' => 'medium-field',
            ]
        );
        $response['fields'] .= '(' . $this->config->get('config_currency') . ')';
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForOrderProductCount(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_order_product_count');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'eq'    => $this->language->get('text_equal'),
                    'neq'   => $this->language->get('text_not_equal'),
                    'eqlt'  => $this->language->get('text_equal_or_less'),
                    'eqgt'  => $this->language->get('text_equal_or_greater'),
                    'lt'    => $this->language->get('text_less'),
                    'gt'    => $this->language->get('text_greater'),
                    'in'    => $this->language->get('text_in_comma'),
                    'notin' => $this->language->get('text_not_in_comma'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][value]',
                'value' => !$value ? '' : $value['value'],
                'style' => 'medium-field',
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForOrderProductWeight(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_order_product_weight');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'eq'    => $this->language->get('text_equal'),
                    'neq'   => $this->language->get('text_not_equal'),
                    'eqlt'  => $this->language->get('text_equal_or_less'),
                    'eqgt'  => $this->language->get('text_equal_or_greater'),
                    'lt'    => $this->language->get('text_less'),
                    'gt'    => $this->language->get('text_greater'),
                    'in'    => $this->language->get('text_in_comma'),
                    'notin' => $this->language->get('text_not_in_comma'),
                ],
                'value'   => $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][value]',
                'value' => (is_array($value['value']) ? implode(', ', $value['value']) : $value['value']),
                'style' => 'medium-field',
            ]
        );
        $response['fields'] .= '(' . $this->config->get('config_weight_class') . ')';
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForPaymentMethod(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_payment_method');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => $value['operator'],
            ]
        );
        $exts = new ExtensionsApi();
        $results = $exts->getInstalled('payment');
        $options = [];
        foreach ($results as $r) {
            $options[$r] = $exts->getExtensionName($r);
        }

        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'      => 'checkboxgroup',
                'name'      => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'     => !$value ? '' : $value['value'],
                'options'   => $options,
                'scrollbox' => true,
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForShippingMethod(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_shipping_method');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );
        $exts = new ExtensionsApi();
        $results = $exts->getInstalled('shipping');
        $options = [];
        foreach ($results as $r) {
            $options[$r] = $exts->getExtensionName($r);
        }

        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'      => 'checkboxgroup',
                'name'      => 'conditions[conditions][' . $this->request->post['idx'] . '][value][]',
                'value'     => !$value ? '' : $value['value'],
                'options'   => $options,
                'scrollbox' => true,
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getFieldsForCouponCode(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_coupon_code');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'conditions[conditions][' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'in'    => $this->language->get('text_in'),
                    'notin' => $this->language->get('text_not_in'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'conditions[conditions][' . $this->request->post['idx'] . '][value]',
                'value' => !$value ? '' : $value['value'],
                'style' => 'large-field',
            ]
        );
        return $response;
    }


    //bonus part

    /**
     * @param mixed $value
     *
     * @throws AException
     */
    public function getFieldsByBonusObject($value = null)
    {
        $this->loadLanguage('promotion/promotion');
        //init controller data
        $this->extensions->hk_InitData($this, __FUNCTION__);

        $promo = new APromotion();
        $bonus_objects = $promo->getBonusObjects();
        // extension's own bonus, not listed in core APromotion
        if (!in_array('gift_products', $bonus_objects)) {
            $bonus_objects[] = 'gift_products';
        }
        if (!in_array($this->request->post['bonus_object'], $bonus_objects)) {
            return null;
        }

        $this->form = new AForm ('HT');
        $this->form->setForm(
            [
                'form_name' => 'promotionFrm',
                'update'    => $this->html->getSecureURL(
                    'listing_grid/promotion/update_field',
                    '&promotion_id=' . $this->request->get['promotion_id']
                ),
            ]
        );
        /**
         * @see _getBonusFieldsForDiscountProducts()
         * @see _getBonusFieldsForFreeProducts()
         * @see _getBonusFieldsForGiftProducts()
         * @see _getBonusFieldsForOrderDiscount()
         * @see _getBonusFieldsForFreeShipping()
         */
        $method = '_getBonusFieldsFor' . str_replace(
                ' ', '', ucwords(str_replace('_', ' ', $this->request->post['bonus_object']))
            );
        $response = [];
        if (method_exists($this, $method)) {
            $response = call_user_func([$this, $method], $value);
        }
        if ($response['fields']) {
            $response['fields'] .= $this->form->getFieldHtml(
                [
                    'type'  => 'hidden',
                    'name'  => 'bonuses[' . $this->request->post['idx'] . '][object]',
                    'value' => $this->request->post['bonus_object'],
                ]
            );
        }

        //update controller data
        $this->extensions->hk_UpdateData($this, __FUNCTION__);
        $this->load->library('json');
        $this->response->setOutput(AJson::encode($response));
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getBonusFieldsForOrderDiscount(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_order_discount');
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'bonuses[' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'by_prc'   => $this->language->get('text_by_prc'),
                    'to_prc'   => $this->language->get('text_to_prc'),
                    'by_fixed' => $this->language->get('text_by_fixed'),
                    'to_fixed' => $this->language->get('text_to_fixed'),
                ],
                'value'   => !$value ? '' : $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'bonuses[' . $this->request->post['idx'] . '][value]',
                'value' => !$value ? '' : $value['value'],
                'style' => 'small-field',
            ]
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getBonusFieldsForFreeShipping(?array $value = [])
    {
        $response['text'] = $this->language->get('entry_free_shipping');
        $exts = new ExtensionsApi();
        $results = $exts->getInstalled('shipping');
        $options = [];
        foreach ($results as $r) {
            $options[$r] = $exts->getExtensionName($r);
        }

        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'      => 'checkboxgroup',
                'name'      => 'bonuses[' . $this->request->post['idx'] . '][value][]',
                'value'     => !$value ? '' : $value['value'],
                'options'   => $options,
                'scrollbox' => true,
            ]
        );

        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getBonusFieldsForDiscountProducts(?array $value = [])
    {
        $quantities = $ids = $listing_data = [];
        if (is_array($value['products'])) {
            /** @var ModelCatalogProduct $mdl */
            $mdl = $this->loadModel('catalog/product');
            foreach ($value['products'] as $product) {
                $ids[] = $product['product_id'];
                $quantities[$product['product_id']] = $product['quantity'];
            }

            //prevent SQL syntax error
            $ids = !$ids ? [0] : $ids;
            $filter = ['subsql_filter' => 'p.product_id in (' . implode(',', $ids) . ')'];
            $results = $mdl->getProducts($filter);
            if ($results) {
                $resource = new AResource('image');
                foreach ($results as $r) {
                    $product_id = $r['product_id'];
                    $thumbnail = $resource->getMainThumb(
                        'products',
                        $product_id,
                        (int) $this->config->get('config_image_grid_width'),
                        (int) $this->config->get('config_image_grid_height'),
                        true
                    );
                    $listing_data[$product_id]['name'] = $r['name'] . " (" . $r['model'] . ")";
                    $listing_data[$product_id]['image'] = $thumbnail['thumb_html']
                        . '&nbsp;' . trim(
                            $this->html->buildInput(
                                [
                                    'name'        => 'discount_products_quantity[' . $product_id . ']',
                                    'value'       => $quantities[$product_id],
                                    'style'       => 'small-field',
                                    'placeholder' => 'Input Quantity',
                                ]
                            )
                        );
                    $listing_data[$product_id]['url'] = $this->html->getSecureURL(
                        'catalog/product/update',
                        '&product_id=' . $product_id
                    );
                }
            }
        }

        $response['text'] = $this->language->get('entry_discount_products');

        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'    => 'selectbox',
                'name'    => 'bonuses[' . $this->request->post['idx'] . '][operator]',
                'options' => [
                    'by_prc'   => $this->language->get('text_by_prc'),
                    'to_prc'   => $this->language->get('text_to_prc'),
                    'by_fixed' => $this->language->get('text_by_fixed'),
                    'to_fixed' => $this->language->get('text_to_fixed'),
                ],
                'value'   => $value['operator'],
            ]
        );
        $response['fields'] .= $this->form->getFieldHtml(
            [
                'type'  => 'input',
                'name'  => 'bonuses[' . $this->request->post['idx'] . '][value]',
                'value' => !$value ? '' : $value['value'],
                'style' => 'small-field',
            ]
        );

        $response['fields'] .= trim(
            $this->form->getFieldHtml(
                [
                    'type'        => 'multiselectbox',
                    'name'        => 'bonuses[' . $this->request->post['idx'] . '][products][]',
                    'value'       => $ids,
                    'options'     => $listing_data,
                    'style'       => 'chosen',
                    'ajax_url'    => $this->html->getSecureURL('r/listing_grid/promotion/discount_products'),
                    'placeholder' => $this->language->get('text_select_from_lookup'),
                ]
            )
        );
        return $response;
    }

    /**
     * @param array|null $value
     *
     * @return void
     * @throws AException
     */
    public function discount_products(?array $value = [])
    {
        //init controller data
        $this->extensions->hk_InitData($this, __FUNCTION__);
        $this->_productLookupWithQuantity('discount_products_quantity', 'quantity');
    }

    /**
     * Ajax product lookup for gift_products bonus (with quantity input)
     *
     * @return void
     * @throws AException
     */
    public function gift_products()
    {
        //init controller data
        $this->extensions->hk_InitData($this, __FUNCTION__);
        $this->_productLookupWithQuantity('gift_products_quantity', 1);
    }

    /**
     * Ajax product lookup. Each product has quantity input in the lookup result
     *
     * @param string $qtyField - name of quantity input
     * @param string|int $defaultQty - product data key with default quantity or default quantity value
     *
     * @return void
     * @throws AException
     */
    protected function _productLookupWithQuantity(string $qtyField, $defaultQty)
    {
        $products_data = [];

        /** @var ModelCatalogProduct $mdl */
        $mdl = $this->loadModel('catalog/product');
        if (isset($this->request->post['term'])) {
            $filter = [
                'limit'               => 20,
                'content_language_id' => $this->language->getContentLanguageID(),
                'filter'              => [
                    'keyword' => $this->request->post['term'],
                    'match'   => 'begin',
                ],
            ];
            $products = $mdl->getProducts($filter);
            $resource = new AResource('image');
            foreach ($products as $productData) {
                $thumbnail = $resource->getMainThumb(
                    'products',
                    $productData['product_id'],
                    (int) $this->config->get('config_image_grid_width'),
                    (int) $this->config->get('config_image_grid_height'),
                    true
                );

                if ($this->request->get['currency_code']) {
                    $price = round(
                        $this->currency->convert(
                            $productData['price'],
                            $this->config->get('config_currency'),
                            $this->request->get['currency_code']
                        ), 2
                    );
                } else {
                    $price = $productData['price'];
                }

                $formattedPrice = $this->currency->format(
                    $price,
                    ($this->request->get['currency_code'] ? : $this->config->get('config_currency'))
                );

                $products_data[] = [
                    'image'      => $thumbnail['thumb_html']
                        . trim(
                            $this->html->buildInput(
                                [
                                    'name'        => $qtyField . '[' . $productData['product_id'] . ']',
                                    'value'       => is_string($defaultQty) ? $productData[$defaultQty] : $defaultQty,
                                    'style'       => 'small-field',
                                    'placeholder' => 'quantity',
                                ]
                            )
                        ),
                    'id'         => $productData['product_id'],
                    'name'       => $productData['name'] . ' - ' . $formattedPrice,
                    'price'      => $price,
                    'meta'       => $productData['model'],
                    'sort_order' => (int) $productData['sort_order'],
                ];
            }
        }

        $this->load->library('json');
        $this->response->addJSONHeader();
        $this->response->setOutput(AJson::encode($products_data));
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getBonusFieldsForFreeProducts(?array $value = [])
    {
        return $this->_getBonusFieldsForProductList($value, 'entry_free_products');
    }

    /**
     * @param array|null $value
     *
     * @return array
     * @throws AException
     */
    protected function _getBonusFieldsForGiftProducts(?array $value = [])
    {
        return $this->_getBonusFieldsForProductList($value, 'entry_gift_products', 'gift_products_quantity');
    }

    /**
     * Common fields for bonuses with a list of products (free_products, gift_products)
     *
     * @param array|null $value
     * @param string $textKey
     * @param string|null $qtyField - name of per-product quantity input. No quantity inputs if empty
     *
     * @return array
     * @throws AException
     */
    protected function _getBonusFieldsForProductList(?array $value, string $textKey, ?string $qtyField = null)
    {
        $ids = $listing_data = [];
        if (is_array($value['products'])) {
            /** @var ModelCatalogProduct $mdl */
            $mdl = $this->loadModel('catalog/product');
            $quantities = array_column($value['products'], 'quantity', 'product_id');
            //prevent SQL syntax error
            $ids = array_column($value['products'], 'product_id') ? : [0];
            $filter = ['subsql_filter' => 'p.product_id in (' . implode(',', $ids) . ')'];
            $results = $mdl->getProducts($filter);
            if ($results) {
                $resource = new AResource('image');
                foreach ($results as $r) {
                    $product_id = $r['product_id'];
                    $thumbnail = $resource->getMainThumb(
                        'products',
                        $product_id,
                        (int) $this->config->get('config_image_grid_width'),
                        (int) $this->config->get('config_image_grid_height'),
                        true
                    );
                    $listing_data[$product_id]['name'] = $r['name'] . " (" . $r['model'] . ")";
                    $listing_data[$product_id]['image'] = $thumbnail['thumb_html'];
                    if ($qtyField) {
                        $listing_data[$product_id]['image'] .= '&nbsp;' . trim(
                                $this->html->buildInput(
                                    [
                                        'name'        => $qtyField . '[' . $product_id . ']',
                                        'value'       => (int) ($quantities[$product_id] ?? 1) ? : 1,
                                        'style'       => 'small-field',
                                        'placeholder' => 'quantity',
                                    ]
                                )
                            );
                        $listing_data[$product_id]['url'] = $this->html->getSecureURL(
                            'catalog/product/update',
                            '&product_id=' . $product_id
                        );
                    }
                }
            }
        }

        $response['text'] = $this->language->get($textKey);
        $response['fields'] = $this->form->getFieldHtml(
            [
                'type'        => 'multiselectbox',
                'name'        => 'bonuses[' . $this->request->post['idx'] . '][products][]',
                'value'       => $ids,
                'options'     => $listing_data,
                'style'       => 'chosen',
                'ajax_url'    => $qtyField
                    ? $this->html->getSecureURL('r/listing_grid/promotion/gift_products')
                    : $this->html->getSecureURL('r/product/product/products'),
                'placeholder' => $this->language->get('text_select_from_lookup'),
            ]
        );

        return $response;
    }

    /**
     * update only one field
     *
     * @return void
     * @throws AException
     */
    public function update_field()
    {
        //init controller data
        $this->extensions->hk_InitData($this, __FUNCTION__);

        $this->loadLanguage('promotion/promotion');
        if (!$this->user->canModify('listing_grid/promotion')) {
            $error = new AError('');
            $error->toJSONResponse(
                'NO_PERMISSIONS_402',
                [
                    'error_text'  => sprintf($this->language->get('error_permission_modify'), 'promotion/promotion'),
                    'reset_value' => true,
                ]
            );
        }

        /** @var ModelSalePromotion $mdl */
        $mdl = $this->loadModel('sale/promotion');
        $fields_list = array_merge(
            ['name', 'status', 'priority', 'description_short', 'stop', 'start_date', 'end_date'],
            (array) $this->data['field_names']
        );

        if (isset($this->request->get['promotion_id'])) {
            //request sent from edit form. ID in url
            foreach ($this->request->post as $field => $value) {
                if (!in_array($field, $fields_list)) {
                    continue;
                }
                $mdl->editPromotion($this->request->get['promotion_id'], [$field => $value]);
            }
            return;
        }

        //request sent from jGrid. ID is key of array
        foreach ($this->request->post as $field => $value) {
            if (!in_array($field, $fields_list)) {
                continue;
            }
            foreach ($value as $k => $v) {
                $mdl->editPromotion($k, [$field => $v]);
            }
        }

        //update controller data
        $this->extensions->hk_UpdateData($this, __FUNCTION__);
    }

    public function update()
    {
        //init controller data
        $this->extensions->hk_InitData($this, __FUNCTION__);

        /** @var ModelSalePromotion $mdl */
        $mdl = $this->loadModel('sale/promotion');
        $this->loadLanguage('promotion/promotion');
        if (!$this->user->canModify('listing_grid/promotion')) {
            $error = new AError('');
            $error->toJSONResponse(
                'NO_PERMISSIONS_402',
                [
                    'error_text'  => sprintf($this->language->get('error_permission_modify'), 'listing_grid/promotion'),
                    'reset_value' => true,
                ]
            );
        }

        switch ($this->request->post['oper']) {
            case 'del':
                $ids = array_map('intval', array_unique(explode(',', $this->request->post['id'])));
                if ($ids) {
                    foreach ($ids as $id) {
                        $mdl->deletePromotion($id);
                    }
                }
                break;
            case 'save':
                $allowedFields = ['priority'];
                $ids = array_map('intval', array_unique(explode(',', $this->request->post['id'])));
                if ($ids) {
                    foreach ($ids as $id) {
                        foreach ($allowedFields as $field) {
                            $mdl->editPromotion(
                                $id, [$field => $this->request->post[$field][$id]]
                            );
                        }
                    }
                }
                break;
            default:
        }
        //update controller data
        $this->extensions->hk_UpdateData($this, __FUNCTION__);
    }
}
