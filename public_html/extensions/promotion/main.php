<?php

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}

require_once(DIR_EXT . 'promotion' . DS . 'core' . DS . 'promotion_hooks.php');

$controllers = [
    'storefront' => [],
    'admin'      => [
        'pages/sale/promotion',
        'pages/total/promotion_total',
        'responses/listing_grid/promotion',
    ],
];

$models = [
    'storefront' => ['total/promotion_total'],
    'admin'      => ['sale/promotion'],
];

$templates = [
    'storefront' => [],
    'admin'      => [
        'pages/sale/promotion.tpl',
        'pages/sale/promotion_form.tpl',
        'pages/sale/promotion_form_bonuses.tpl',
        'pages/sale/promotion_form_conditions.tpl',
    ],
];

$languages = [
    'storefront' => [''],
    'admin'      => [
        'promotion/promotion',
    ],
];