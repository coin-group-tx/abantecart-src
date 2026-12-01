<?php

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}
require_once(DIR_EXT . 'klaviyo' . DS . 'vendor' . DS . 'autoload.php');
require_once(DIR_EXT . 'klaviyo' . DS . 'core' . DS . 'klaviyo_hooks.php');
require_once(DIR_EXT . 'klaviyo' . DS . 'core' . DS . 'lib' . DS . 'KlaviyoDriver.php');
require_once(DIR_EXT . 'klaviyo' . DS . 'core' . DS . 'lib' . DS . 'KlaviyoCatalogSync.php');

$controllers = [
    'storefront' => ['responses/extension/klaviyo'],
    'admin'      => ['responses/extension/klaviyo'],
];

$models = [
    'storefront' => [],
    'admin'      => [],
];

$templates = [
    'storefront' => [
        'common/head.post.tpl',
        'pages/product/product.post.tpl',
        'responses/checkout/main.post.tpl',
        'responses/checkout/success.post.tpl',
    ],
    'admin'      => [],
];

$languages = [
    'storefront' => [],
    'admin'      => [
        'english/klaviyo/klaviyo',
    ],
];
