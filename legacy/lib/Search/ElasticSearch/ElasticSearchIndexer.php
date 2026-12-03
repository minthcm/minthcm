<?php

/**
 * SugarCRM Community Edition is a customer relationship management program developed by
 * SugarCRM, Inc. Copyright (C) 2004-2013 SugarCRM Inc.
 *
 * SuiteCRM is an extension to SugarCRM Community Edition developed by SalesAgility Ltd.
 * Copyright (C) 2011 - 2021 SalesAgility Ltd.
 *
 * MintHCM is a Human Capital Management software based on SuiteCRM developed by MintHCM,
 * Copyright (C) 2018-2024 MintHCM
 *
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation with the addition of the following permission added
 * to Section 15 as permitted in Section 7(a): FOR ANY PART OF THE COVERED WORK
 * IN WHICH THE COPYRIGHT IS OWNED BY SUGARCRM, SUGARCRM DISCLAIMS THE WARRANTY
 * OF NON INFRINGEMENT OF THIRD PARTY RIGHTS.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 *
 * You should have received a copy of the GNU Affero General Public License along with
 * this program; if not, see http://www.gnu.org/licenses or write to the Free
 * Software Foundation, Inc., 51 Franklin Street, Fifth Floor, Boston, MA
 * 02110-1301 USA.
 *
 * You can contact SugarCRM, Inc. headquarters at 10050 North Wolfe Road,
 * SW2-130, Cupertino, CA 95014, USA. or at email address contact@sugarcrm.com.
 *
 * The interactive user interfaces in modified source and object code versions
 * of this program must display Appropriate Legal Notices, as required under
 * Section 5 of the GNU Affero General Public License version 3.
 *
 * In accordance with Section 7(b) of the GNU Affero General Public License version 3,
 * these Appropriate Legal Notices must retain the display of the "Powered by SugarCRM"
 * logo and "Supercharged by SuiteCRM" logo and "Reinvented by MintHCM" logo.
 * If the display of the logos is not reasonably feasible for technical reasons, the
 * Appropriate Legal Notices must display the words "Powered by SugarCRM" and
 * "Supercharged by SuiteCRM" and "Reinvented by MintHCM".
 */

namespace SuiteCRM\Search\ElasticSearch;

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

use Carbon\Carbon;
use Elasticsearch\Client;
use Elasticsearch\Common\Exceptions\Missing404Exception;
use Exception;
use JsonSchema\Exception\RuntimeException;
use LoggerManager;
use Monolog\Logger;
use SugarBean;
use SuiteCRM\Search\Index\AbstractIndexer;
use SuiteCRM\Search\Index\Documentify\AbstractDocumentifier;
use SuiteCRM\Search\Index\Documentify\SearchDefsDocumentifier;
use SuiteCRM\Search\Index\IndexingSchedulerTrait;
use SuiteCRM\Search\Index\IndexingStatisticsTrait;
use Symfony\Component\Yaml\Parser as YamlParser;

require_once 'lib/Search/ElasticSearch/ElasticSearchVardefsReader.php';

/**
 * Class ElasticSearchIndexer takes care of creating a search index for the database.
 */
#[\AllowDynamicProperties]
class ElasticSearchIndexer extends AbstractIndexer
{
    use IndexingStatisticsTrait;
    use IndexingSchedulerTrait;

    /** @var string The name of the Elasticsearch index to use. */
    private $index;
    /** @var Client */
    private $client;
    /** @var int the size of the batch to be sent to the Elasticsearch while batch indexing */
    private $batchSize = 1000;
    /** @var Carbon|false the timestamp of the last indexing. false if unknown */

    private $mappings = [];

    private $nested_properties = [];

    /**
     * ElasticSearchIndexer constructor.
     *
     * @param Client|null $client
     * @param int $level the minimum logging level to log to the console (Logger::DEBUG, Logger::INFO, etc.)
     */
    public function __construct(?Client $client = null, $level = Logger::ERROR) // Logger::ERROR dla cronicle
    {
        parent::__construct($level);
        $this->client = !empty($client) ? $client : ElasticSearchClientBuilder::getClient();
    }

    /**
     * Returns whether the Elasticsearch is enabled by user configuration or not.
     *
     * @return bool|null
     */
    public static function isEnabled(): ?bool
    {
        /** @noinspection PhpVariableNamingConventionInspection */
        global $sugar_config;

        try {
            return !empty($sugar_config['search']['ElasticSearch']['enabled']);
        } catch (Exception $exception) {
            LoggerManager::getLogger()->fatal("Failed to retrieve ElasticSearch options");

            return false;
        }
    }

    /** @inheritdoc */
    public function index()
    {
        $this->logger->info('Starting indexing procedures');

        $this->resetCounts();

        $this->logger->debug('Indexing is performed using ' . $this->getDocumentifierName());

        $modules = $this->getModulesToIndex();
        $start = microtime(true);

        if ($this->isDifferentialIndexing()) {
            $this->logger->debug('A differential indexing will be performed');
        } else {
            $this->logger->debug('A full indexing will be performed');

            foreach ($modules as $module) {
                try {
                    $instance_id = static::getIndexPrefix();
                    $lowercaseModule = strtolower($module);
                    $index = $instance_id . '_' . $lowercaseModule;
                    $this->removeIndex($index);
                    // MintHCM #121632 START
                    $this->createIndex($index, $this->getDefaultMapParams($module));
                    // MintHCM #121632 END
                } catch (Exception $exception) {
                    $message = "Failed to create index $index! Exception details follow";
                    $this->logger->error($message);
                    $this->logger->error($exception);
                }
            }
        }

        foreach ($modules as $module) {
            try {
                $this->indexModule($module);
            } catch (Exception $exception) {
                $message = "Failed to index module $module! Exception details follow";
                $this->logger->error($message);
                $this->logger->error($exception);
            }
        }

        $end = microtime(true);
        $this->statistics($end, $start);

        $this->logger->info("Indexing complete");
    }

    /**
     * @param string $index
     */
    public function removeIndex(string $index): void
    {
        $params = ['index' => $index];
        $params['client'] = ['ignore' => [404]];

        $this->client->indices()->delete($params);

        $this->logger->debug("Removed index '$index'");
    }

    /**
     * Creates a new index in the Elasticsearch server.
     *
     * The optional $body can be used to set up the index settings, mappings, etc.
     *
     * @param string $index name of the index
     * @param array|null $body options of the index
     */
    public function createIndex(string $index, array $body = []): void
    {
        $params = ['index' => $index];

        if (!empty($body) && is_array($body)) {
            $params['body'] = ['mappings' => $body];
        }

        $this->client->indices()->create($params);

        $this->logger->debug("Created new index '$index'");
    }

    /** @inheritdoc */
    public function indexModule($module)
    {
        global $sugar_config;
        $seed = \BeanFactory::getBean($module);
        if (empty($seed->table_name)) {
            $this->logger->error("Table not found for module $module. Skipping this module!");
            return;
        }
        $tableName = $seed->table_name;
        $isDifferential = $this->isDifferentialIndexing();

        $where = "";
        $showDeleted = 0;

        if ($isDifferential && isset($seed->field_defs['date_indexed'])) {
            $where = "$tableName.date_indexed IS NULL OR $tableName.date_indexed < $tableName.date_modified";
        }

        $old_disable_date_format = $GLOBALS['disable_date_format'];
        // prevent date format conversion in get_list
        $GLOBALS['disable_date_format'] = true;

        $batchOffset = 0;
        $maxBatchSize = $sugar_config['search']['ElasticSearch']['max_batch_size'] ?? intval(\BeanFactory::getMaxLoaded() / 2);
        $totalRecordsCount = 0;
        $oldIndexedRecordsCount = $this->indexedRecordsCount;
        $this->nested_properties = (new \ElasticSearchVardefsReader)->getModuleNestedProperties($seed->object_name);

        // Ensure the index exists with correct field type mappings before batch indexing.
        // Without this, ES auto-creates the index with dynamic mapping on first bulk call,
        // causing date fields to be mapped as text instead of date.
        $this->index = static::getIndexPrefix() . '_' . strtolower($module);
        if (!$this->client->indices()->exists(['index' => $this->index])) {
            try {
                $this->createIndex($this->index, $this->getDefaultMapParams($module));
            } catch (Exception $exception) {
                $this->logger->error("Cannot create index '{$this->index}': " . $exception->getMessage());
                return;
            }
        }

        try {
            $records_in_module_count = $this->getRecordsInModuleCount($seed, $tableName, $where, $showDeleted);
            $memory_limit_bytes = \MintHCM\Utils\EnvironmentUtils::getMemoryLimitInBytes();
            do {
                $batch = $seed->get_list("$tableName.date_entered", $where, $batchOffset, $maxBatchSize, $maxBatchSize, $showDeleted);
                if (empty($batch['list'])) {
                    break;
                }
                $totalRecordsCount += count($batch['list']);
                $this->indexBatch($module, $batch['list']);
                $memory_free = ($memory_limit_bytes - memory_get_usage(true)) / 1024 / 1024;
                $percentage = $records_in_module_count > 0 ? round($totalRecordsCount / $records_in_module_count * 100, 1) : 100;
                $this->logger->info("Indexed {$totalRecordsCount}/{$records_in_module_count} - {$percentage}% records for module $module (free memory: $memory_free MB)");
                $batchOffset += $maxBatchSize;
            } while (true);
        } catch (RuntimeException $exception) {
            $this->logger->error("Failed to index module $module");
            $this->logger->error($exception);
            return;
        } finally {
            /* MintHCM START */
            $this->indexBatch($module, []); // Setting index for current module if there are no records
            /* MintHCM START */
            $GLOBALS['disable_date_format'] = $old_disable_date_format;
        }
        $indexedRecordsCount = $this->indexedRecordsCount - $oldIndexedRecordsCount;
        $type = $totalRecordsCount === $indexedRecordsCount ? Logger::DEBUG : Logger::WARNING;
        $this->logger->log($type, sprintf('Indexed %d/%d %s', $indexedRecordsCount, $totalRecordsCount, $module));

        if ($isDifferential) {
            try {
                $this->removeOrphanedRecords($module, $tableName);
            } catch (Exception $exception) {
                $this->logger->error("Failed to remove orphaned records for module $module");
                $this->logger->error($exception);
            }
        }

        $this->putMeta($module, [
            'module_name' => $module,
        ]);
        $this->indexedModulesCount++;
    }

    /**
     * Removes records from the index that no longer exist as live rows in the database — either
     * they were soft-deleted (deleted=1) or the row is gone entirely. indexModule() above only
     * ever adds/updates documents; nothing else in the indexing cycle reconciles the index against
     * deletions, so without this step a record whose delete-from-ES call failed (and whose retry
     * also failed) would be orphaned in the index permanently.
     *
     * @param string $module
     * @param string $tableName
     */
    protected function removeOrphanedRecords(string $module, string $tableName): void
    {
        $index = static::getIndexPrefix() . '_' . strtolower($module);
        if (!$this->client->indices()->exists(['index' => $index])) {
            return;
        }

        $db = \DBManagerFactory::getInstance();
        $batchSize = $this->getBatchSize();
        $totalRemoved = 0;
        $orphanedIds = [];
        $searchAfter = null;

        do {
            $body = [
                '_source' => false,
                'size' => $batchSize,
                'query' => ['match_all' => new \stdClass()],
                'sort' => [['_id' => 'asc']],
            ];
            if ($searchAfter !== null) {
                $body['search_after'] = $searchAfter;
            }

            $result = $this->client->search([
                'index' => $index,
                'body' => $body,
            ]);

            $hits = $result['hits']['hits'] ?? [];
            if (empty($hits)) {
                break;
            }

            $indexedIds = array_map(static function ($hit) {
                return $hit['_id'];
            }, $hits);

            $liveIdsResult = $db->query(
                "SELECT id FROM $tableName WHERE id IN ({$db->implodeQuoted($indexedIds)}) AND deleted = 0"
            );
            $liveIds = [];
            while ($row = $db->fetchByAssoc($liveIdsResult)) {
                $liveIds[$row['id']] = true;
            }

            foreach ($indexedIds as $id) {
                if (!isset($liveIds[$id])) {
                    $orphanedIds[] = $id;
                }
            }

            $searchAfter = end($hits)['sort'];
        } while (count($hits) === $batchSize);

        foreach (array_chunk($orphanedIds, $batchSize) as $orphanedIdsChunk) {
            $params = ['client' => ['ignore' => [404]]];
            foreach ($orphanedIdsChunk as $orphanedId) {
                $params['body'][] = ['delete' => ['_index' => $index, '_id' => $orphanedId]];
            }
            $this->sendBatch($params);
            $totalRemoved += count($orphanedIdsChunk);
        }

        if ($totalRemoved > 0) {
            $this->logger->info("Removed $totalRemoved orphaned record(s) from index for module $module");
        }
    }

    /**
     * Writes the metadata fields for one index.
     *
     * @param string $module name of the module
     * @param array $meta an associative array with the fields to populate
     */

    public function putMeta(string $module, array $meta): void
    {
        if (!$this->client->indices()->exists(['index' => $this->index])) {
            try {
                $this->createIndex($this->index, $this->getDefaultMapParams($module));
            } catch (Exception $exception) {
                $capacity = $this->getIndexCapacityInfo();
                if ($capacity !== false && $capacity['shard_count'] >= $capacity['max_shards_total']) {
                    $this->logger->error(
                        "Cannot create index '{$this->index}': shard limit reached. " .
                        "Current: {$capacity['shard_count']}/{$capacity['max_shards_total']}. " .
                        "Increase cluster.max_shards_per_node in Elasticsearch settings."
                    );
                } else {
                    $this->logger->error("Cannot create index '{$this->index}': " . $exception->getMessage());
                }
                return;
            }
        }

        $params = [
            'index' => $this->index,
            'body' => ['_meta' => $meta],
            'ignore_unavailable' => true,
        ];

        $this->client->indices()->putMapping($params);
    }

    /** @inheritdoc */
    public function indexBeans($module, array $beans)
    {
        $oldCount = $this->indexedRecordsCount;
        $oldRemCount = $this->removedRecordsCount;
        $this->indexBatch($module, $beans);
        $diff = $this->indexedRecordsCount - $oldCount;
        $remDiff = $this->removedRecordsCount - $oldRemCount;
        $total = count($beans) - $remDiff;
        $type = $total === $diff ? Logger::DEBUG : Logger::WARNING;
        $this->logger->log($type, sprintf('Indexed %d', $diff));
    }

    /** Removes all the indexes from Elasticsearch, effectively nuking all data. */
    public function removeAllIndices(): void
    {
        $this->logger->debug("Deleting all indices");
        try {
            $this->client->indices()->delete(['index' => '_all']);
        }
        /** @noinspection PhpRedundantCatchClauseInspection */
        catch (Missing404Exception $ignore) {
            // Index not there, not big deal since we meant to delete it anyway.
            $this->logger->warn('Index not found, no index has been deleted.');
        }
    }

    /** @inheritdoc */
    public function indexBean(SugarBean $bean)
    {
        $this->logger->debug("Indexing {$bean->module_name}($bean->name)");
        // minthcm start (todo: refactor)
        $beans = $bean->get_full_list('', " {$bean->table_name}.id = '{$bean->id}'");
        if (!empty($beans[0]->id)) {
            $bean = $beans[0];
        }
        // minthcm end
        $args = $this->makeIndexParamsFromBean($bean);
        $this->nested_properties = (new \ElasticSearchVardefsReader)->getModuleNestedProperties($bean->object_name);
        $this->fillAllNestedPropertyValues($bean, $args['body']);

        $this->removeErrorProneFields($bean->module_name, $args['body']);
        $this->fixUpIndicesParams($args['body'], $this->getDefaultMapParams($bean->module_name), $bean->module_name);
        $this->client->index($args);
        $this->setBeanInstantIndexingDate($bean);
    }

    protected function fillAllNestedPropertyValues(SugarBean $bean, array &$args): void
    {
        foreach ($this->nested_properties as $property_name => $nested_config) {
            $args[$property_name] = $this->getNestedPropertyValues($bean, $property_name, $nested_config);
        }
    }

    protected function getNestedPropertyValues(SugarBean $bean, string $property_name, array $nested_config): array
    {
        $nested_type = $nested_config['type'] ?? 'link';
        switch($nested_type) {
            case 'function':
                return $this->getFunctionPropertyValues($bean, $property_name, $nested_config);
                break;
            case 'link':
                return $this->getLinkPropertyValues($bean, $property_name, $nested_config);
                break;
        }
        return [];
    }

    protected function setBeanInstantIndexingDate(SugarBean $bean)
    {
        $db = \DBManagerFactory::getInstance();
        $db->query("UPDATE {$bean->table_name}
         SET date_indexed = '{$bean->date_modified}'
         WHERE id = '{$bean->id}'
      ");
    }

    protected function setBeansDeferredIndexingDate(array $beans)
    {
        if (empty($beans)) {
            return;
        }

        $ids = implode(',', array_map(function ($bean) {
            return "'{$bean->id}'";
        }, $beans));

        $db = \DBManagerFactory::getInstance();
        $now_datetime = (new \SugarDateTime)->asDb();
        $seed = $beans[0];
        $db->query("UPDATE {$seed->table_name}
         SET date_indexed = '{$now_datetime}'
         WHERE id IN ($ids)
      ");
    }

    protected function removeErrorProneFields(string $module_name, array &$body)
    {
        $mapping = [
            'FP_Event_Locations' => ['address', 'address_city', 'address_country', 'address_postalcode', 'address_state'],
        ];

        foreach ($mapping[$module_name] ?? [] as $key) {
            unset($body[$key]);
        }
    }

    /** @inheritdoc */
    public function removeBean(SugarBean $bean, $ignore404 = true)
    {
        $this->logger->debug("Removing {$bean->module_name}($bean->name)");

        $args = $this->makeParamsHeaderFromBean($bean);
        if ($ignore404) {
            $args['client']['ignore'] = [404];
        }
        $this->client->delete($args);
    }

    /**
     * @inheritdoc
     *
     * @param bool $ignore404 deleting something that is not there won't throw an error
     */
    public function removeBeans(array $beans, $ignore404 = true)
    {
        $params = [];

        if ($ignore404) {
            $params['client']['ignore'] = [404];
        }

        foreach ($beans as $bean) {
            $params['body'][] = ['delete' => $this->makeParamsHeaderFromBean($bean)];
        }

        $this->sendBatch($params);
    }

    /**
     * Attempts to contact the Elasticsearch server and perform a simple request.
     *
     * Returns `false` in case of failure or the time it took to perform the operation in microseconds.
     *
     * @return int|false
     */
    public function ping()
    {
        $start = Carbon::now()->micro;
        $status = $this->client->ping();
        $elapsed = Carbon::now()->micro - $start;

        if (false === $status) {
            $this->logger->error("Failed to ping server");

            return false;
        }

        $this->logger->debug("Ping performed in $elapsed µs");

        return $elapsed;
    }

    /**
     * @return int
     */
    public function getBatchSize(): int
    {
        return $this->batchSize;
    }

    /**
     * @param int $batchSize
     */
    public function setBatchSize(int $batchSize): void
    {
        $this->batchSize = $batchSize;
    }

    /** @return string */
    public function getIndex(): string
    {
        return $this->index;
    }

    /**
     * Sets the name of the Elasticsearch index to send requests to.
     *
     * @param string $index
     */
    public function setIndex(string $index): void
    {
        $this->logger->debug("Setting index to $index");
        $this->index = $index;
    }

    /**
     * Creates a batch indexing request for Elasticsearch.
     *
     * The size of the batch is defined by `this::batchSize`.
     *
     * Additionally, Beans marked as deleted will be remove from the index.
     *
     * @param string $module
     * @param SugarBean[] $beans
     *
     * @see batchSize
     */
    private function indexBatch(string $module, array $beans): void
    {
        $params = ['body' => []];

        $lowercaseModule = strtolower($module);
        $this->index = static::getIndexPrefix() . '_' . $lowercaseModule;
        foreach ($beans as $key => $bean) {
            $head = ['_index' => $this->index, '_id' => $bean->id];
            if ($bean->deleted) {
                $params['body'][] = ['delete' => $head];
                $this->removedRecordsCount++;
            } else {
                $body = $this->makeIndexParamsBodyFromBean($bean);
                // TODO: optimize with single load from db before foreach
                $this->fillAllNestedPropertyValues($bean, $body);
                $this->removeErrorProneFields($module, $body);
                $this->fixUpIndicesParams($body, $this->getDefaultMapParams($module), $module);
                $this->restructureParams($body, $this->getDefaultMapParams($module));
                $params['body'][] = ['index' => $head];
                $params['body'][] = $body;
                $this->indexedRecordsCount++;
                $this->indexedFieldsCount += count($body);
            }

            // Send a batch of $this->batchSize elements to the server
            if ($key % $this->batchSize == $this->batchSize - 1) {
                $this->sendBatch($params);
            }
        }

        // Send the last batch if it exists
        if (!empty($params['body'])) {
            $this->sendBatch($params);
        }

        $this->setBeansDeferredIndexingDate($beans);
    }

    /**
     * Fixes up the indices in the params to match the ones in the defaultParams.yml.
     *
     * @param array $params
     * @param array $mappings
     */
    private function fixUpIndicesParams(array &$params, array $mappings, string $module_name = ''): void
    {
        if (is_array($params)) {
            foreach ($params as $key => $value) {
                if (!in_array($key, array_keys($this->nested_properties))) {
                    if (is_array($params[$key])) {
                        $this->fixUpIndicesParams($params[$key], $mappings, $module_name);
                    }
                    $prefix = '__';
                    $new_key = $module_name . $prefix . $key;
                    if (isset($new_key, $mappings['properties']) && $new_key != $prefix . $key) {
                        $params[$new_key] = $params[$key];
                        unset($params[$key]);
                    }
                }
            }
        }
    }

    private function restructureParams(array &$params, array $mappings): void
    {
        if (!is_array($mappings)) {
            return;
        }
        foreach ($mappings as $key => $value) {
            if ($key === 'properties' && is_array($value)) {
                $this->restructureParams($params, $value);
                continue;
            }
            if (!empty($params[$key])) {
                continue;
            }
            foreach ($params as $pkey => $pvalue) {
                if (!is_array($pvalue) || $pkey == $key) {
                    continue;
                }
                $keys_concatenated = [];
                foreach (array_keys($pvalue) as $k) {
                    $name = explode('__', $k)[1];
                    $keys_concatenated[$k] = $pkey . '_' . $name;
                }
                foreach ($keys_concatenated as $old_key => $new_key) {
                    if ($key == $new_key) {
                        $params[$key] = $params[$pkey][$old_key];
                        unset($params[$pkey][$old_key]);
                    }
                    if (explode('__', $key)[1] == 'email1' && explode('__', $new_key)[1] == 'email_0') {
                        $params[$key] = $params[$pkey][$old_key];
                        unset($params[$pkey][$old_key]);
                    }
                    if (empty($params[$pkey])) {
                        unset($params[$pkey]);
                    }
                }
            }
        }
    }

    // MintHCM #121632 START
    /**
     * Retrieves the default params to set up an optimised default index for Elasticsearch.
     *
     * @return array
     */
    private function getDefaultMapParams($module)
    {
        if (!empty($this->mappings)) {
            return $this->mappings[$module] ?? [];
        }
        $file = __DIR__ . '/defaultParams.yml';

        $this->logger->debug("Loading mapping file $file");

        $parse = new YamlParser();
        $parsed = $parse->parseFile($file);
        $this->mappings = $parsed['mappings'] ?? [];
        if (isset($this->mappings[$module])) {
            return $this->mappings[$module] ?? [];
        } else {
            return [];
    }
    }
    // MintHCM #121632 END
    /**
     * Creates the body of a Elasticsearch request for a given bean.
     *
     * It uses a Documentifier to make a document out of a SugarBean.
     *
     * @param SugarBean $bean
     *
     * @return array
     * @see AbstractDocumentifier
     */
    private function makeIndexParamsBodyFromBean(SugarBean $bean): array
    {
        return $this->documentifier->documentify($bean);
    }

    /**
     * Sends a batch request with the given params.
     *
     * Sends the requests and attempts to parse errors and fix the number of indexed records in case of errors.
     *
     * @param array $params
     */
    private function sendBatch(array &$params): void
    {
        // sends the batch over to the server
        $responses = $this->client->bulk($params);

        if (isset($responses['errors']) && true === $responses['errors']) {
            // logs the errors
            foreach ($responses['items'] as $item) {
                $action = array_keys($item)[0];
                if (isset($item[$action]['error'])) {
                    $type = $item[$action]['error']['type'];
                    $reason = $item[$action]['error']['reason'];
                    $this->logger->error("[$action] [$type] $reason");

                    if ('index' === $action) {
                        $this->indexedRecordsCount--;
                    }

                    if ('delete' === $action) {
                        $this->removedRecordsCount--;
                    }
                }
            }
        }

        // erase the old bulk request
        $params = ['body' => []];

        // unset the bulk response when you are done to save memory
        unset($responses);
    }

    /**
     * Generates the params for indexing a bean from the bean itself.
     *
     * @param SugarBean $bean
     *
     * @return array
     */
    private function makeIndexParamsFromBean(SugarBean $bean): array
    {
        $args = $this->makeParamsHeaderFromBean($bean);
        $args['body'] = $this->makeIndexParamsBodyFromBean($bean);

        return $args;
    }

    /**
     * Generates the headers for indexing a bean from the bean itself.
     *
     * @param SugarBean $bean
     *
     * @return array
     */
    private function makeParamsHeaderFromBean(SugarBean $bean): array
    {
        $index_prefix = static::getIndexPrefix();
        $lowercaseModule = strtolower($bean->module_name);

        return [
            'index' => $index_prefix . '_' . $lowercaseModule,
            'id' => $bean->id,
        ];
    }

    /**
     *
     * @param bool $differential
     * @param int $searchdefs
     */
    public static function repairElasticsearchIndex(bool $differential = true, int $searchdefs = 0): void
    {
        $indexer = new ElasticSearchIndexer();
        if (!$indexer::isEnabled()) {
            return;
        }
        $indexer->setDifferentialIndexing($differential);
        if ($searchdefs) {
            $indexer->setDocumentifier(new SearchDefsDocumentifier());
        }
        $indexer->index();
    }

    public static function getIndexPrefix(): string
    {
        return $GLOBALS['sugar_config']['elasticsearch_index_prefix'] ?? $GLOBALS['sugar_config']['unique_key'];
    }

    /**
     * Returns Elasticsearch index/shard usage vs cluster limits.
     *
     * Returns an array with:
     *   - index_count        : current number of open indices
     *   - shard_count        : current total number of shards (primary + replica)
     *   - max_shards_per_node: cluster limit (cluster.max_shards_per_node, default 1000)
     *   - node_count         : number of data nodes
     *   - max_shards_total   : effective cluster-wide shard limit (max_shards_per_node * node_count)
     *
     * Returns false if the cluster is unreachable.
     *
     * @return array|false
     */
    public function getIndexCapacityInfo()
    {
        try {
            $stats = $this->client->cluster()->stats();
            $settings = $this->client->cluster()->getSettings(['include_defaults' => true]);

            $indexCount = $stats['indices']['count'] ?? null;
            $shardCount = $stats['indices']['shards']['total'] ?? null;
            $nodeCount = $stats['nodes']['count']['data'] ?? 1;

            $maxShardsPerNode = $settings['defaults']['cluster']['max_shards_per_node']
                ?? $settings['persistent']['cluster']['max_shards_per_node']
                ?? $settings['transient']['cluster']['max_shards_per_node']
                ?? 1000;

            return [
                'index_count'         => $indexCount,
                'shard_count'         => $shardCount,
                'max_shards_per_node' => (int) $maxShardsPerNode,
                'node_count'          => $nodeCount,
                'max_shards_total'    => (int) $maxShardsPerNode * $nodeCount,
            ];
        } catch (Exception $exception) {
            $this->logger->error('Failed to retrieve Elasticsearch capacity info: ' . $exception->getMessage());
            return false;
        }
    }

    protected function getFunctionPropertyValues(SugarBean $bean, string $property_name, array $nested_config): array
    {
        if (!empty($nested_config['function']) && !empty($nested_config['bean'])) {
            $function = is_array($nested_config['function']) ? $nested_config['function'][0] : $nested_config['function'];
            $nested_bean = is_array($nested_config['bean']) ? $nested_config['bean'][0] : $nested_config['bean'];
            $nested_bean = \BeanFactory::getBean($nested_bean);
            if (empty($nested_bean)) {
                return [];
            }
            if (!method_exists($nested_bean, $function)) {
                return [];
            }
            return $nested_bean->$function($bean);
        }
        return [];
    }

    protected function getLinkPropertyValues(SugarBean $bean, string $property_name, array $nested_config): array
    {
        $link_field_name = $nested_config['link'] ?? $property_name;
        if (!isset($bean->field_defs) || !is_array($bean->field_defs)) {
            return [];
        }
        if (is_array($link_field_name)) {
            $link_field_name = $link_field_name[0];
        }
        if (!$bean->load_relationship($link_field_name)) {
            return [];
        }

        $related_beans = $bean->$link_field_name->getBeans();
        $nested_fields = $nested_config['fields'];
        $nested_data = array_map(function ($related_bean) use ($nested_fields) {
            $row = [];
            foreach ($nested_fields as $nested_field) {
                $row[$nested_field] = $related_bean->$nested_field;
            }
            return $row;
        }, $related_beans);

        return array_values($nested_data);
    }

    protected function getRecordsInModuleCount(SugarBean $seed, string $tableName, string $where, int $showDeleted): int
    {
        $db = \DBManagerFactory::getInstance();
        $records_in_module = $seed->create_new_list_query(
            "$tableName.date_entered", $where, array(), array(), $showDeleted, '', false, null, false
        );
        $records_in_module = $seed->create_list_count_query($records_in_module);
        $records_in_module = $db->query($records_in_module, true, "Error running count query for $seed->object_name List: ");
        $records_in_module = $db->fetchByAssoc($records_in_module);
        return intval($records_in_module['c'] ?? 0);
    }
}