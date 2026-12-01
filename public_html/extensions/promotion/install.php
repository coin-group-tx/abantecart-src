<?php

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}
//add promotion total
/**
 * @var AController $this
 */
$child_extension_id = $this->extension_manager->add(
    [
        'type'     => 'total',
        'key'      => 'promotion_total',
        'status'   => 1,
        'priority' => 10,
        'version'  => '1.0',
    ]
);
// edit settings
$this->load->model('setting/setting');
//insert promotion_total before total
$sort = $this->config->get('total_sort_order');
$calc = $this->config->get('total_calculation_order');

$this->model_setting_setting->editSetting(
    'promotion_total',
    [
        'promotion_total_status'            => 1,
        'promotion_total_sort_order'        => ($sort - 2),
        'promotion_total_calculation_order' => ($calc - 2),
        'promotion_total_total_type'        => 'promotion',
    ]
);

$this->extension_manager->addDependant('promotion_total', $name);

// add new menu item
$rm = new AResourceManager();
$rm->setType('image');

$language_id = $this->language->getContentLanguageID();
$data = [];
$data['resource_code'] = '<i class="fa fa-rocket"></i>&nbsp;';
$data['name'] = [$language_id => 'Menu Icon Flexy Promotions'];
$data['title'] = [$language_id => ''];
$data['description'] = [$language_id => ''];
$resource_id = $rm->addResource($data);

// add new menu item
$menu = new AMenu ("admin");
$menu->insertMenuItem(
    [
        "item_id"         => "promotion",
        "parent_id"       => "sale",
        "item_text"       => "promotion_name",
        "item_url"        => "sale/promotion",
        "item_icon_rl_id" => $resource_id,
        "item_type"       => "extension",
        "sort_order"      => "7",
    ]
);
