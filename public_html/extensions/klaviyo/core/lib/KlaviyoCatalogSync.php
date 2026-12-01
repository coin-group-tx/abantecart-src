<?php
/*
 *   $Id$
 *
 *   AbanteCart, Ideal OpenSource Ecommerce Solution
 *   http://www.AbanteCart.com
 *
 *   Copyright © 2011-2026 Belavier Commerce LLC
 *
 *   This source file is subject to Open Software License (OSL 3.0)
 *   License details are bundled with this package in the file LICENSE.txt.
 *   It is also available at this URL:
 *   <http://www.opensource.org/licenses/OSL-3.0>
 *
 *  UPGRADE NOTE:
 *    Do not edit or add to this file if you wish to upgrade AbanteCart to newer
 *    versions in the future. If you wish to customize AbanteCart for your
 *    needs, please refer to http://www.AbanteCart.com for more information.
 */

/*------------------------------------------------------------------------------

Pushes active (status=1) products, with their active categories, to Klaviyo's
Catalogs API, so flows/segments/recommendations can reference them.

Klaviyo has no single upsert call for catalog items/categories (create fails if
the external_id already exists, update fails if it doesn't), so existence is
tracked locally in klaviyo_catalog_items/_categories. Everything else
is a full daily resync of current DB state rather than a field-by-field diff:
simpler, and self-healing if a run is missed or fails partway.

------------------------------------------------------------------------------*/

namespace lib;

use AConfig;
use AHtml;
use ADB;
use AException;
use ALoader;
use ALog;
use AResource;
use extensions\ucb_custom\storefront\model\ModelCatalogCategory;
use extensions\ucb_custom\storefront\model\ModelCatalogProduct;
use KlaviyoAPI\ApiException;
use KlaviyoAPI\KlaviyoAPI;
use KlaviyoAPI\Model\CatalogCategoryBulkCreateJobEnum;
use KlaviyoAPI\Model\CatalogCategoryBulkUpdateJobEnum;
use KlaviyoAPI\Model\CatalogCategoryCreateJobCreateQuery;
use KlaviyoAPI\Model\CatalogCategoryCreateQuery;
use KlaviyoAPI\Model\CatalogCategoryEnum;
use KlaviyoAPI\Model\CatalogCategoryUpdateJobCreateQuery;
use KlaviyoAPI\Model\CatalogItemBulkCreateJobEnum;
use KlaviyoAPI\Model\CatalogItemBulkUpdateJobEnum;
use KlaviyoAPI\Model\CatalogItemCreateJobCreateQuery;
use KlaviyoAPI\Model\CatalogItemCreateQuery;
use KlaviyoAPI\Model\CatalogItemEnum;
use KlaviyoAPI\Model\CatalogItemUpdateJobCreateQuery;
use KlaviyoAPI\Model\CatalogItemUpdateQuery;
use Registry;

if (!defined('DIR_CORE')) {
    header('Location: static_pages/');
}

final class KlaviyoCatalogSync
{
    // Klaviyo only supports one integration/catalog pair for self-hosted catalogs.
    private const string INTEGRATION_TYPE = '$custom';
    private const string CATALOG_TYPE = '$default';
    // Klaviyo bulk catalog job endpoints cap each request at 100 resource objects.
    private const int BULK_BATCH_SIZE = 100;
    private const int JOB_POLL_MAX_ATTEMPTS = 20;
    private const int JOB_POLL_DELAY_SECONDS = 3;

    private ADB $db;
    private ALoader $load;
    private AConfig $config;
    private ALog $log;
    private KlaviyoAPI $klaviyo;
    private string $baseUrl;

    public function __construct(private readonly Registry $registry)
    {
        $this->db = $registry->get('db');
        $this->load = $registry->get('load');
        $this->config = $registry->get('config');
        $this->log = $registry->get('log');
        $this->klaviyo = new KlaviyoAPI(
            (string) $this->config->get('klaviyo_api_key'),
            3,
            3,
            ['verify' => false]
        );
        $this->baseUrl = rtrim($this->config->get('config_ssl_url'), '/');
    }

    /**
     * Full daily sync: active products + their active categories.
     * With $dryRun, computes the same plan but makes no Klaviyo calls and
     * writes nothing to the tracking tables - safe to run against production
     * data from a dev machine to sanity-check counts.
     *
     * @return array{active_products:int,categories_created:int,categories_updated:int,
     *     items_created:int,items_updated:int,items_unpublished:int,errors:string[]}
     * @throws AException
     */
    public function run(bool $dryRun = false): array
    {
        $summary = [
            'active_products'    => 0,
            'categories_created' => 0,
            'categories_updated' => 0,
            'items_created'      => 0,
            'items_updated'      => 0,
            'items_unpublished'  => 0,
            'errors'             => [],
        ];

        $products = [];
        $categoriesByProduct = [];
        $allCategories = []; // category_id => name
        $activeProducts = $this->getActiveProducts();
        foreach ($activeProducts as $product) {
            $productId = (int) $product['product_id'];
            $products[$productId] = $product;
        }

        /** @var ModelCatalogCategory $cMdl */
        $cMdl = $this->load->model('catalog/category', 'storefront');
        $cats = $cMdl->getCategoriesOfProducts(array_keys($products));

        foreach ($cats as $cat) {
            $allCategories[(int) $cat['category_id']] = (string) $cat['name'];
            $categoriesByProduct[(int) $cat['product_id']][] = $cat;
        }

        $summary['active_products'] = count($products);

        $this->syncCategories($allCategories, $dryRun, $summary);
        $this->syncItems($products, $categoriesByProduct, $dryRun, $summary);
        $this->unpublishRemoved(array_keys($products), $dryRun, $summary);

        return $summary;
    }

    /**
     * Push exactly one product (and its categories) synchronously, for a
     * manual local smoke test before trusting the bulk daily run.
     *
     * @return array{ok:bool,message:string}
     * @throws AException
     */
    public function syncOneProduct(int $productId): array
    {
        $product = $this->getActiveProduct($productId);
        if (!$product) {
            return [
                'ok'      => false,
                'message' => "Product " . $productId . " not found, or not active (status=1)",
            ];
        }

        /** @var ModelCatalogCategory $cMdl */
        $cMdl = $this->load->model('catalog/category', 'storefront');
        $categories = $cMdl->getCategoriesOfProducts([$productId]);

        $knownCategorySet = array_flip($this->getKnownCategoryIds());
        $syncedCategoryIds = [];
        foreach ($categories as $cat) {
            $categoryId = (int) $cat['category_id'];
            if (isset($knownCategorySet[$categoryId])) {
                continue;
            }
            try {
                $this->createCategory($categoryId, (string) $cat['name']);
                $syncedCategoryIds[] = $categoryId;
            } catch (ApiException $e) {
                $this->markCategoriesSynced($syncedCategoryIds);
                $this->logApiError($e, 'single category sync');
                return [
                    'ok'      => false,
                    'message' => 'Category sync failed: ' . $e->getMessage(),
                ];
            }
        }
        $this->markCategoriesSynced($syncedCategoryIds);

        $isUpdate = in_array($productId, $this->getKnownProductIds(), true);
        $prefetched = $this->prefetchItemData([$productId]);
        $resourceObject = $this->buildItemResourceObject($productId, $product, $categories, $isUpdate, $prefetched);

        try {
            if ($isUpdate) {
                $query = new CatalogItemUpdateQuery(['data' => $resourceObject]);
                $this->klaviyo->Catalogs->updateCatalogItem($this->itemId($productId), $query);
            } else {
                $query = new CatalogItemCreateQuery(['data' => $resourceObject]);
                $this->klaviyo->Catalogs->createCatalogItem($query);
            }
        } catch (ApiException $e) {
            $this->logApiError($e, 'single item sync');
            return ['ok' => false, 'message' => $e->getMessage() . ' ' . $e->getResponseBody()];
        }

        $this->markItemsSynced([$productId], true);

        return [
            'ok'      => true,
            'message' => ($isUpdate ? 'Updated' : 'Created') . " Klaviyo catalog item for product "
                . $productId . ' (' . count($categories) . ' active categories)',
        ];
    }

    // --- categories -----------------------------------------------------

    /**
     * @param array $allCategories
     * @param bool $dryRun
     * @param array $summary
     *
     * @return void
     * @throws AException
     */
    private function syncCategories(array $allCategories, bool $dryRun, array &$summary): void
    {
        $knownCategorySet = array_flip($this->getKnownCategoryIds());
        $toCreate = [];
        $toUpdate = [];
        foreach ($allCategories as $categoryId => $name) {
            $isUpdate = isset($knownCategorySet[$categoryId]);
            $entry = [
                'categoryId' => $categoryId,
                'obj'        => $this->buildCategoryResourceObject($categoryId, $name, $isUpdate),
            ];
            if ($isUpdate) {
                $toUpdate[] = $entry;
            } else {
                $toCreate[] = $entry;
            }
        }

        foreach (array_chunk($toCreate, self::BULK_BATCH_SIZE) as $chunk) {
            try {
                if (!$dryRun) {
                    $this->submitCategoryJob(array_column($chunk, 'obj'), 'create');
                    $this->markCategoriesSynced(array_column($chunk, 'categoryId'));
                }
                $summary['categories_created'] += count($chunk);
            } catch (ApiException $e) {
                $this->logApiError($e, 'bulk create categories');
                $summary['errors'][] = 'bulk create categories: ' . $e->getMessage();
            }
        }
        foreach (array_chunk($toUpdate, self::BULK_BATCH_SIZE) as $chunk) {
            try {
                if (!$dryRun) {
                    $this->submitCategoryJob(array_column($chunk, 'obj'), 'update');
                    $this->markCategoriesSynced(array_column($chunk, 'categoryId'));
                }
                $summary['categories_updated'] += count($chunk);
            } catch (ApiException $e) {
                $this->logApiError($e, 'bulk update categories');
                $summary['errors'][] = 'bulk update categories: ' . $e->getMessage();
            }
        }
    }

    /**
     * Creates a single category on Klaviyo's side. Local tracking is written by the caller
     * (in one batch), so this method makes no DB queries.
     *
     * @param int $categoryId
     * @param string $name
     *
     * @return void
     * @throws ApiException
     */
    private function createCategory(int $categoryId, string $name): void
    {
        try {
            $query = new CatalogCategoryCreateQuery(
                [
                    'data' => $this->buildCategoryResourceObject($categoryId, $name, false),
                ]
            );
            $this->klaviyo->Catalogs->createCatalogCategory($query);
        } catch (ApiException $e) {
            // Already exists on Klaviyo's side (e.g. created manually, or a prior run's
            // API call succeeded but the local tracking write didn't) - not an error.
            if ($e->getCode() !== 409) {
                throw $e;
            }
        }
    }

    /**
     * @param int $categoryId
     * @param string $name
     * @param bool $isUpdate
     *
     * @return array
     */
    private function buildCategoryResourceObject(int $categoryId, string $name, bool $isUpdate): array
    {
        $obj = ['type' => CatalogCategoryEnum::CATALOG_CATEGORY];
        if ($isUpdate) {
            $obj['id'] = $this->categoryId($categoryId);
            $obj['attributes'] = ['name' => $name];
        } else {
            // integration_type/catalog_type are accepted on create only, same as items.
            $obj['attributes'] = [
                'external_id'      => (string) $categoryId,
                'name'             => $name,
                'integration_type' => self::INTEGRATION_TYPE,
                'catalog_type'     => self::CATALOG_TYPE,
            ];
        }
        return $obj;
    }

    /**
     * @param array $resourceObjects
     * @param string $op
     *
     * @return void
     */
    private function submitCategoryJob(array $resourceObjects, string $op): void
    {
        if (!$resourceObjects) {
            return;
        }
        $queryData = [
            'data' => [
                'type'       =>
                    $op === 'create'
                        ? CatalogCategoryBulkCreateJobEnum::CATALOG_CATEGORY_BULK_CREATE_JOB
                        : CatalogCategoryBulkUpdateJobEnum::CATALOG_CATEGORY_BULK_UPDATE_JOB,
                'attributes' => [
                    'categories' =>
                        [
                            'data' => $resourceObjects,
                        ],
                ],
            ],
        ];
        if ($op === 'create') {
            $response = $this->klaviyo->Catalogs->bulkCreateCatalogCategories(
                new CatalogCategoryCreateJobCreateQuery($queryData)
            );
            $jobType = 'create-categories';
        } else {
            $response = $this->klaviyo->Catalogs->bulkUpdateCatalogCategories(
                new CatalogCategoryUpdateJobCreateQuery($queryData)
            );
            $jobType = 'update-categories';
        }
        $this->pollJob((string) ($response['data']['id'] ?? ''), $jobType);
    }

    // --- items ------------------------------------------------------------

    /**
     * @param array $products
     * @param array $categoriesByProduct
     * @param bool $dryRun
     * @param array $summary
     *
     * @return void
     * @throws AException
     */
    private function syncItems(array $products, array $categoriesByProduct, bool $dryRun, array &$summary): void
    {
        $knownProductSet = array_flip($this->getKnownProductIds());
        // images and SEO keywords for all products up front, instead of queries per product
        $prefetched = $this->prefetchItemData(array_keys($products));
        $toCreate = [];
        $toUpdate = [];
        foreach ($products as $productId => $product) {
            $isUpdate = isset($knownProductSet[$productId]);
            $entry = [
                'productId' => $productId,
                'obj'       => $this->buildItemResourceObject(
                    $productId,
                    $product,
                    $categoriesByProduct[$productId] ?? [],
                    $isUpdate,
                    $prefetched
                ),
            ];
            if ($isUpdate) {
                $toUpdate[] = $entry;
            } else {
                $toCreate[] = $entry;
            }
        }

        foreach (array_chunk($toCreate, self::BULK_BATCH_SIZE) as $chunk) {
            try {
                if (!$dryRun) {
                    $this->submitItemJob(array_column($chunk, 'obj'), 'create');
                    $this->markItemsSynced(array_column($chunk, 'productId'), true);
                }
                $summary['items_created'] += count($chunk);
            } catch (ApiException $e) {
                $this->logApiError($e, 'bulk create items');
                $summary['errors'][] = 'bulk create items: ' . $e->getMessage();
            }
        }
        foreach (array_chunk($toUpdate, self::BULK_BATCH_SIZE) as $chunk) {
            try {
                if (!$dryRun) {
                    $this->submitItemJob(array_column($chunk, 'obj'), 'update');
                    $this->markItemsSynced(array_column($chunk, 'productId'), true);
                }
                $summary['items_updated'] += count($chunk);
            } catch (ApiException $e) {
                $this->logApiError($e, 'bulk update items');
                $summary['errors'][] = 'bulk update items: ' . $e->getMessage();
            }
        }
    }

    /**
     * Products we've previously pushed but which are no longer in the active
     * (status=1) set get unpublished, not deleted - deleting would break
     * historical Viewed Product / Added to Cart event references.
     */
    /**
     * @param array $activeProductIds
     * @param bool $dryRun
     * @param array $summary
     *
     * @return void
     * @throws AException
     */
    private function unpublishRemoved(array $activeProductIds, bool $dryRun, array &$summary): void
    {
        $toUnpublish = $this->filterCurrentlyPublished(
            array_diff($this->getKnownProductIds(), $activeProductIds)
        );
        foreach (array_chunk($toUnpublish, self::BULK_BATCH_SIZE) as $chunk) {
            try {
                if (!$dryRun) {
                    $objs = array_map(
                        fn(int $productId) => [
                            'type'       => CatalogItemEnum::CATALOG_ITEM,
                            'id'         => $this->itemId($productId),
                            'attributes' => ['published' => false],
                        ],
                        $chunk
                    );
                    $this->submitItemJob($objs, 'update');
                    $this->markItemsSynced($chunk, false);
                }
                $summary['items_unpublished'] += count($chunk);
            } catch (ApiException $e) {
                $this->logApiError($e, 'bulk unpublish items');
                $summary['errors'][] = 'bulk unpublish items: ' . $e->getMessage();
            }
        }
    }

    /**
     * @param int $productId
     * @param array $product
     * @param array $categories
     * @param bool $isUpdate
     * @param array $prefetched result of prefetchItemData()
     *
     * @return array
     * @throws AException
     */
    private function buildItemResourceObject(
        int   $productId,
        array $product,
        array $categories,
        bool  $isUpdate,
        array $prefetched
    ): array {
        $attributes = $this->buildItemAttributes($product, $prefetched);
        $obj = [
            'type'          => CatalogItemEnum::CATALOG_ITEM,
            'relationships' => [
                'categories' => [
                    'data' => array_map(
                        fn(array $cat) => [
                            'type' => CatalogCategoryEnum::CATALOG_CATEGORY,
                            'id'   => $this->categoryId((int) $cat['category_id']),
                        ],
                        $categories
                    ),
                ],
            ],
        ];
        if ($isUpdate) {
            $obj['id'] = $this->itemId($productId);
            $obj['attributes'] = $attributes;
        } else {
            // integration_type/catalog_type are accepted on create only - Klaviyo rejects
            // them on update ("not a valid field for the resource 'catalog-item'").
            $obj['attributes'] = array_merge(
                [
                    'external_id'      => (string) $productId,
                    'integration_type' => self::INTEGRATION_TYPE,
                    'catalog_type'     => self::CATALOG_TYPE,
                ],
                $attributes
            );
        }
        return $obj;
    }

    /**
     * @param array $product
     * @param array $prefetched result of prefetchItemData()
     *
     * @return array
     * @throws AException
     */
    private function buildItemAttributes(array $product, array $prefetched): array
    {
        $productId = (int) $product['product_id'];
        $attributes = [
            'title'           => (string) $product['name'],
            'description'     => $this->sanitizeDescription(
                (string) ($product['blurb'] ? : ($product['description'] ?? ''))
            ),
            'url'             => $this->productUrl($productId, $prefetched['seo'][$productId] ?? ''),
            'price'           => (float) $product['price'],
            'published'       => true,
            'custom_metadata' => [
                'sku'             => (string) $product['sku'],
                'manufacturer'    => (string) $product['manufacturer'],
                'stock_status'    => (string) $product['stock_status'],
                'stock_status_id' => (int) $product['stock_status_id'],
            ],
        ];
        $imageUrl = $this->normalizeImageUrl((string) ($prefetched['thumbs'][$productId]['thumb_url'] ?? ''));
        if ($imageUrl !== '') {
            $attributes['image_full_url'] = $attributes['image_thumbnail_url'] = $imageUrl;
        }
        return $attributes;
    }

    /**
     * @param array $resourceObjects
     * @param string $op
     *
     * @return void
     */
    private function submitItemJob(array $resourceObjects, string $op): void
    {
        if (!$resourceObjects) {
            return;
        }
        $queryData = [
            'data' => [
                'type'       => $op === 'create'
                    ? CatalogItemBulkCreateJobEnum::CATALOG_ITEM_BULK_CREATE_JOB
                    : CatalogItemBulkUpdateJobEnum::CATALOG_ITEM_BULK_UPDATE_JOB,
                'attributes' => ['items' => ['data' => $resourceObjects]],
            ],
        ];
        if ($op === 'create') {
            $response = $this->klaviyo->Catalogs->bulkCreateCatalogItems(
                new CatalogItemCreateJobCreateQuery($queryData)
            );
            $jobType = 'create-items';
        } else {
            $response = $this->klaviyo->Catalogs->bulkUpdateCatalogItems(
                new CatalogItemUpdateJobCreateQuery($queryData)
            );
            $jobType = 'update-items';
        }
        $this->pollJob((string) ($response['data']['id'] ?? ''), $jobType);
    }

    /**
     * @param string $jobId
     * @param string $jobType
     *
     * @return void
     */
    private function pollJob(string $jobId, string $jobType): void
    {
        if ($jobId === '') {
            $this->log->write(
                "Klaviyo Catalog Sync: " . $jobType
                . " job submitted with no job id in the response, cannot poll status."
            );
            return;
        }
        for ($attempt = 0; $attempt < self::JOB_POLL_MAX_ATTEMPTS; $attempt++) {
            $job = match ($jobType) {
                'create-items' => $this->klaviyo->Catalogs->getBulkCreateCatalogItemsJob($jobId),
                'update-items' => $this->klaviyo->Catalogs->getBulkUpdateCatalogItemsJob($jobId),
                'create-categories' => $this->klaviyo->Catalogs->getBulkCreateCategoriesJob($jobId),
                'update-categories' => $this->klaviyo->Catalogs->getBulkUpdateCategoriesJob($jobId),
            };
            $status = $job['data']['attributes']['status'] ?? null;
            if (in_array($status, ['completed', 'complete'], true)) {
                $this->log->write(
                    "Klaviyo job " . $jobId . " (" . $jobType . ") completed: "
                    . var_export($job['data']['attributes'] ?? [], true)
                );
                return;
            }
            if (in_array($status, ['failed', 'cancelled', 'canceled'], true)) {
                $this->log->write(
                    "Klaviyo job " . $jobId . " (" . $jobType . ") ended with status '" . $status . "': "
                    . var_export($job['data']['attributes'] ?? [], true)
                );
                return;
            }
            sleep(self::JOB_POLL_DELAY_SECONDS);
        }
        $this->log->write(
            "Klaviyo job " . $jobId . " (" . $jobType . ") did not finish within "
            . (self::JOB_POLL_MAX_ATTEMPTS * self::JOB_POLL_DELAY_SECONDS)
            . "s; it may still complete asynchronously on Klaviyo's side."
        );
    }

    // --- data access --------------------------------------------------------

    /**
     * @return array
     * @throws AException
     */
    private function getActiveProducts(): array
    {
        /** @var ModelCatalogProduct $mdl */
        $mdl = $this->load->model('catalog/product', 'storefront');
        return $mdl->getProducts(
            [
                'filter' => [
                    'status' => 1,
                ],
                'limit'  => 1000000000000,
            ]
        );
    }

    /**
     * @param int $productId
     *
     * @return array
     * @throws AException
     */
    private function getActiveProduct(int $productId): array
    {
        /** @var ModelCatalogProduct $mdl */
        $mdl = $this->load->model('catalog/product', 'storefront');
        return $mdl->getProduct($productId) ? : [];
    }

    /**
     * @return array
     * @throws AException
     */
    private function getKnownProductIds(): array
    {
        return filterIntegerIdList(
            array_column(
                $this->db->query("SELECT product_id FROM " . $this->db->table('klaviyo_catalog_items'))->rows,
                'product_id'
            )
        );
    }

    /**
     * @return array
     * @throws AException
     */
    private function getKnownCategoryIds(): array
    {
        return filterIntegerIdList(
            array_column(
                $this->db->query("SELECT category_id FROM " . $this->db->table('klaviyo_catalog_categories'))->rows,
                'category_id'
            )
        );
    }

    /**
     * @param array $productIds
     *
     * @return array
     * @throws AException
     */
    private function filterCurrentlyPublished(array $productIds): array
    {
        $productIds = filterIntegerIdList($productIds);
        if (!$productIds) {
            return [];
        }
        $ids = implode(',', $productIds);
        return filterIntegerIdList(
            array_column(
                $this->db->query(
                    "SELECT product_id 
                     FROM " . $this->db->table('klaviyo_catalog_items') . " 
                     WHERE product_id IN (" . $ids . ") AND published = 1"
                )->rows,
                'product_id'
            )
        );
    }

    /**
     * One multi-row REPLACE for the whole batch.
     *
     * @param int[] $productIds
     * @param bool $published
     *
     * @return void
     * @throws AException
     */
    private function markItemsSynced(array $productIds, bool $published): void
    {
        $productIds = filterIntegerIdList($productIds);
        if (!$productIds) {
            return;
        }
        $flag = $published ? 1 : 0;
        $values = implode(
            ',',
            array_map(fn(int $id) => "(" . $id . ", " . $flag . ", NOW())", $productIds)
        );
        $this->db->query(
            "REPLACE INTO " . $this->db->table('klaviyo_catalog_items')
            . " (product_id, published, synced_at)
            VALUES " . $values
        );
    }

    /**
     * One multi-row REPLACE for the whole batch.
     *
     * @param int[] $categoryIds
     *
     * @return void
     * @throws AException
     */
    private function markCategoriesSynced(array $categoryIds): void
    {
        $categoryIds = filterIntegerIdList($categoryIds);
        if (!$categoryIds) {
            return;
        }
        $values = implode(
            ',',
            array_map(fn(int $id) => "(" . $id . ", NOW())", $categoryIds)
        );
        $this->db->query(
            "REPLACE INTO " . $this->db->table('klaviyo_catalog_categories')
            . " (category_id, synced_at)
            VALUES " . $values
        );
    }

    // --- helpers --------------------------------------------------------

    /**
     * Everything buildItemAttributes() needs from the DB, loaded for all products at once.
     *
     * @param int[] $productIds
     *
     * @return array{thumbs:array, seo:array<int,string>}
     * @throws AException
     */
    private function prefetchItemData(array $productIds): array
    {
        return [
            'thumbs' => $this->getProductThumbs($productIds),
            'seo'    => $this->getProductSeoKeywords($productIds),
        ];
    }

    /**
     * SEO keywords for many products in one query (same data ASeoUrl::getSEOKeyword() reads
     * one product at a time).
     *
     * @param int[] $productIds
     *
     * @return array<int,string> product_id => keyword
     * @throws AException
     */
    private function getProductSeoKeywords(array $productIds): array
    {
        $productIds = filterIntegerIdList($productIds);
        if (!$productIds || !$this->config->get('enable_seo_url')) {
            return [];
        }
        $queries = implode(
            ',',
            array_map(fn(int $id) => "'product_id=" . $id . "'", $productIds)
        );
        $result = $this->db->query(
            "SELECT `query`, keyword
             FROM " . $this->db->table('url_aliases') . "
             WHERE `query` IN (" . $queries . ")
                AND language_id = " . (int) $this->config->get('storefront_language_id')
        );
        $output = [];
        foreach ($result->rows as $row) {
            $output[(int) substr($row['query'], strlen('product_id='))] = (string) $row['keyword'];
        }
        return $output;
    }

    /**
     * Same result as AHtml::getSecureSEOURL('product/product', '&product_id=N'), but uses a
     * prefetched keyword instead of querying url_aliases per product.
     *
     * @param int $productId
     * @param string $seoKeyword keyword from getProductSeoKeywords(), '' if none
     *
     * @return string
     * @throws AException
     */
    private function productUrl(int $productId, string $seoKeyword): string
    {
        /** @var AHtml $html */
        $html = $this->registry->get('html');
        $link = $html->getSecureURL(
            'product/product',
            '&product_id=' . $productId,
            '',
            ['mode' => 'storefront']
        );
        if ($seoKeyword === '') {
            return $link;
        }
        // mirrors ASeoUrl::rewrite() for a product link
        $urlData = parse_url($link);
        parse_str($urlData['query'] ?? '', $httpQuery);
        unset($httpQuery['product_id'], $httpQuery['rt']);
        return $urlData['scheme'] . '://' . $urlData['host']
            . (isset($urlData['port']) ? ':' . $urlData['port'] : '')
            . str_replace('/index.php', '', $urlData['path'] ?? '')
            . '/' . $seoKeyword
            . ($httpQuery ? '?' . http_build_query($httpQuery) : '');
    }

    /**
     * Main thumbnails for many products in one query.
     *
     * @param int[] $productIds
     *
     * @return array product_id => thumb data (see AResource::getMainThumbList)
     * @throws AException
     */
    private function getProductThumbs(array $productIds): array
    {
        if (!$productIds) {
            return [];
        }
        $resource = new AResource('image');
        $width = (int) $this->config->get('config_image_thumb_width') ? : 500;
        $height = (int) $this->config->get('config_image_thumb_height') ? : 500;
        return $resource->getMainThumbList('products', $productIds, $width, $height);
    }

    /**
     * @param string $url thumb_url from getProductThumbs()
     *
     * @return string
     */
    private function normalizeImageUrl(string $url): string
    {
        if ($url === '') {
            return '';
        }
        // The CLI-bootstrap bug taints both the host AND the directory AbanteCart prepends
        // (AUTO_SERVER = host + dirname of the invoked script),
        // e.g. "http://host/Applications/.../public_html/image/thumb.png".
        // Stripping only the host would leave that bogus directory in place, so anchor on the
        // last "/image/" segment instead - AResource('image') always puts the real web-relative
        // path right after it, in both the broken and normal case.
        $pos = strrpos($url, '/image/');
        $path = $pos !== false ? substr($url, $pos) : ('/' . ltrim($url, '/'));
        return $this->baseUrl . $path;
    }

    /**
     * @param string $html
     *
     * @return string
     */
    private function sanitizeDescription(string $html): string
    {
        // Product blurb/description is stored HTML-entity-encoded (e.g. "&lt;br&gt;"),
        // so entities must be decoded before strip_tags() has real tags to strip.
        return trim(strip_tags(html_entity_decode($html, ENT_QUOTES)));
    }

    // Klaviyo catalog item/category IDs are compound: {integration}:::{catalog}:::{external_id}

    /**
     * @param int $productId
     *
     * @return string
     */
    private function itemId(int $productId): string
    {
        return self::INTEGRATION_TYPE . ':::' . self::CATALOG_TYPE . ':::' . $productId;
    }

    /**
     * @param int $categoryId
     *
     * @return string
     */
    private function categoryId(int $categoryId): string
    {
        return self::INTEGRATION_TYPE . ':::' . self::CATALOG_TYPE . ':::' . $categoryId;
    }

    /**
     * @param ApiException $e
     * @param string $context
     *
     * @return void
     */
    private function logApiError(ApiException $e, string $context = ''): void
    {
        $this->log->write(
            'Klaviyo Catalog Sync Error' . ($context ? " ($context)" : '') . ': '
            . $e->getMessage() . PHP_EOL
            . var_export(json_decode((string) $e->getResponseBody(), true), true)
        );
    }
}
