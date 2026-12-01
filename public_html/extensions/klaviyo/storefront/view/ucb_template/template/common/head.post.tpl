<?php
/** @var AView|AController $this */
$apiKey = $this->config->get('klaviyo_public_key');
// note: do not use shopTxtId constant here. It is defined at request start,
// but store can be reassigned during checkout (see assignCustomer2Company)
$klCompanyId = array_search((int)$this->session->data['store_id'], storeMap);
if($apiKey){ ?>
    <script type="text/javascript" async="" src="https://static.klaviyo.com/onsite/js/<?php echo $apiKey; ?>/klaviyo.js"></script>
    <script type="text/javascript">
        !function(){if(!window.klaviyo){window._klOnsite=window._klOnsite||[];try{window.klaviyo=new Proxy({},{get:function(n,i){return"push"===i?function(){var n;(n=window._klOnsite).push.apply(n,arguments)}:function(){for(var n=arguments.length,o=new Array(n),w=0;w<n;w++)o[w]=arguments[w];var t="function"==typeof o[o.length-1]?o.pop():void 0,e=new Promise((function(n){window._klOnsite.push([i].concat(o,[function(i){t&&t(i),n(i)}]))}));return e}}})}catch(n){window.klaviyo=window.klaviyo||[],window.klaviyo.push=function(){var n;(n=window._klOnsite).push.apply(n,arguments)}}}}();
    </script>

    <script type="text/javascript">
        let klaviyo = window.klaviyo || [];
        // can be overridden by checkout response after customer reassignment to another company
        window.klCompanyId = <?php js_echo($klCompanyId)?>;
        <?php if($this->customer->isLogged()){ ?>
        klaviyo.identify({
            $email: <?php js_echo($this->customer->getEmail()); ?>,
            $first_name: <?php js_echo($this->customer->getFirstName()); ?>,
            $last_name: <?php js_echo($this->customer->getLastName()); ?>,
            company_id: window.klCompanyId
        });
        <?php } ?>

        $(document).ready(function () {
            let lastClickedElement = null;
            function trackEvent(name, data) {
                if (window.klaviyo && typeof window.klaviyo.push === 'function') {
                    window.klaviyo.push(['track', name, data]);
                }
            }

            $(document).on(
                'click',
                'a, button, [role="button"], input[type="submit"], input[type="button"]',
                function () {
                    const $el = $(this);
                    const href = $el.attr('href') || '';
                    const elementText = $el.text().trim().slice(0, 100);
                    const elementId = $el.attr('id') || '';
                    const elementClass = $el.attr('class') || '';

                    lastClickedElement = {
                        id: elementId,
                        className: elementClass,
                        text: elementText,
                        tag: this.tagName.toLowerCase(),
                        timestamp: Date.now()
                    };

                    // Add to Cart
                    if ($el.is('a.add-to-cart[href="#"]') || $el.closest('a.add-to-cart[href="#"]').length) {
                        const $target = $el.is('a.add-to-cart') ? $el : $el.closest('a.add-to-cart');
                        const card = $target.parents('.product-card');
                        const imgSrc = card.find('.prod-img img').attr('src');
                        const product = {
                            ProductID: $target.attr('data-id'),
                            ProductName: card.find('a.product-name').text().trim(),
                            SKU: '',
                            Quantity: 1,
                            Price: card.find('.prod-price').first().text().replace(/[^0-9.]/, ''),
                            ImageURL: imgSrc?.indexOf('https:') === 0 ? imgSrc : 'https:' + imgSrc,
                            URL: card.find('.prod-img a').attr('href'),
                            Categories: [],
                            Brand: ""
                        };
                        trackEvent('Added to Cart', product);
                    }

                    let clickParams = {
                        element_text: elementText,
                        element_id: elementId,
                        element_class: elementClass,
                        page_url: window.location.href,
                        page_title: document.title
                    };

                    try {
                        const url = new URL(href, window.location.origin);
                        url.searchParams.forEach((value, key) => {
                            clickParams[key] = value;
                        });
                        clickParams.url = url.href;
                        clickParams.path = url.pathname;
                    } catch (err) {
                        clickParams.raw_href = href;
                    }

                    trackEvent('Click', clickParams);
                }
            );

            $(document).ajaxSuccess(function (event, xhr, settings) {
                if (!settings || !settings.url || settings.url.indexOf('getMetalRates') > 0) {
                    return;
                }

                let params = {
                    ajax_url: settings.url,
                    ajax_type: (settings.type || 'GET').toUpperCase(),
                    page_url: window.location.href,
                    page_title: document.title,
                    company_id: window.klCompanyId
                };

                try {
                    const urlObj = new URL(settings.url, window.location.origin);
                    params.path = urlObj.pathname;

                    urlObj.searchParams.forEach((value, key) => {
                        params['query_' + key] = value;
                    });
                } catch (err) {
                    params.raw_url = settings.url;
                }

                if (settings.data) {
                    if (typeof settings.data === 'string') {
                        try {
                            const searchParams = new URLSearchParams(settings.data);
                            searchParams.forEach((value, key) => {
                                params['data_' + key] = value.slice(0, 200);
                            });
                        } catch (e) {
                            params.raw_data = settings.data.slice(0, 200);
                        }
                    } else if (typeof settings.data === 'object') {
                        Object.keys(settings.data).forEach(key => {
                            const val = settings.data[key];
                            params['data_' + key] = typeof val === 'object' ? JSON.stringify(val) : String(val);
                        });
                    }
                }

                if (lastClickedElement && (Date.now() - lastClickedElement.timestamp < 2000)) {
                    params.element_tag = lastClickedElement.tag;
                    params.element_id = lastClickedElement.id;
                    params.element_class = lastClickedElement.className;
                    params.element_text = lastClickedElement.text;
                }

                trackEvent('<?php echo shopTxtId?>_AJAX_REQUEST', params);
            });
        });
    </script>
    <?php
} ?>
