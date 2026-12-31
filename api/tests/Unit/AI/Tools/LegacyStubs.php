<?php

/**
 * Minimal stand-ins for the legacy classes the AI tools touch. tests/bootstrap.php does not load
 * legacy, so these expose only the contracts the tools rely on (ACL, bean lookup, links) and record
 * what the tools did with them. State is static — call LegacyStubs::reset() in setUp().
 */

namespace {
    if (!defined('sugarEntry')) {
        define('sugarEntry', true);
    }
    if (!defined('REL_LHS')) {
        define('REL_LHS', 'left');
    }
    if (!defined('REL_RHS')) {
        define('REL_RHS', 'right');
    }
    require_once __DIR__ . '/../../../../../legacy/include/AI/bootstrap.php';

    if (!class_exists('SugarBean', false)) {
        class SugarBean
        {
            public $id;
            public $module_name;
            public $table_name;
            public $field_defs = [];
            /** @var array<string, mixed> field values and loaded links, as Sugar keeps them as properties */
            private array $values = [];

            /** @var list<string> ACL actions ACLAccess() refuses for this record */
            public array $denied_actions = [];
            /** @var list<string> */
            public array $checked_actions = [];
            public int $save_calls = 0;
            public ?string $deleted_id = null;

            public function __get($name)
            {
                return $this->values[$name] ?? null;
            }

            public function __set($name, $value)
            {
                $this->values[$name] = $value;
            }

            public function __isset($name)
            {
                return isset($this->values[$name]);
            }

            public function ACLAccess($view, $is_owner = 'not_set', $in_group = 'not_set')
            {
                $this->checked_actions[] = $view;
                return !in_array($view, $this->denied_actions, true);
            }

            public function retrieve($id = -1)
            {
                return BeanFactory::getBean((string) $this->module_name, (string) $id);
            }

            public function save($check_notify = false)
            {
                $this->save_calls++;
                return $this->id ?: 'new-record-id';
            }

            public function mark_deleted($id)
            {
                $this->deleted_id = (string) $id;
            }

            public function load_relationship($rel_name)
            {
                return isset($this->{$rel_name}) && $this->{$rel_name} instanceof Link2;
            }
        }
    }

    if (!class_exists('BeanFactory', false)) {
        class BeanFactory
        {
            /** @var array<string, array<string, SugarBean>> */
            public static array $beans = [];
            /** @var array<string, array<string, mixed>> field_defs of an empty bean per module */
            public static array $field_defs = [];
            /** @var array<string, list<string>> ACL actions refused for a new (empty) bean per module */
            public static array $new_bean_denied_actions = [];

            public static function getBean($module, $id = null)
            {
                if ($id === null) {
                    if (!isset(self::$field_defs[$module])) {
                        return false;
                    }
                    $bean = new SugarBean();
                    $bean->module_name = $module;
                    $bean->table_name = strtolower((string) $module);
                    $bean->field_defs = self::$field_defs[$module];
                    $bean->denied_actions = self::$new_bean_denied_actions[$module] ?? [];
                    self::$beans[$module]['__new__'] = $bean;
                    return $bean;
                }

                return self::$beans[$module][$id] ?? false;
            }
        }
    }

    if (!class_exists('ACLController', false)) {
        class ACLController
        {
            /** @var list<string> "Module:action" pairs refused at module level */
            public static array $denied = [];

            public static function checkAccess($category, $action, $is_owner = false, $type = 'module', $in_group = false)
            {
                return !in_array("{$category}:{$action}", self::$denied, true);
            }
        }
    }

    if (!class_exists('Administration', false)) {
        class Administration
        {
            public array $settings = [];

            public function retrieveSettings($category = false, $clean = false)
            {
            }
        }
    }

    if (!function_exists('return_app_list_strings_language')) {
        function return_app_list_strings_language($language)
        {
            return [];
        }
    }

    if (!class_exists('DBManagerFactory', false)) {
        class DBManagerFactory
        {
            public static function getInstance($instanceName = '')
            {
                return new class {
                    public function quote($string)
                    {
                        return addslashes((string) $string);
                    }
                };
            }
        }
    }

    if (!class_exists('SugarRelationship', false)) {
        class SugarRelationship
        {
            public function __construct(protected array $def)
            {
            }

            public function __get($name)
            {
                return $this->def[$name] ?? null;
            }

            public function getFields()
            {
                return $this->def['fields'] ?? [];
            }
        }

        class M2MRelationship extends SugarRelationship
        {
        }

        class One2MRelationship extends M2MRelationship
        {
        }

        class One2MBeanRelationship extends One2MRelationship
        {
        }
    }

    if (!class_exists('Link2', false)) {
        class Link2
        {
            /** @var list<array{string, array<string, mixed>}> */
            public array $added = [];
            /** @var list<string> */
            public array $removed = [];

            /**
             * @param list<string> $linked_ids
             */
            public function __construct(
                private SugarRelationship $relationship,
                private string $related_module,
                private string $side = REL_RHS,
                private array $linked_ids = [],
            ) {
            }

            public function getRelatedModuleName()
            {
                return $this->related_module;
            }

            public function getRelationshipObject()
            {
                return $this->relationship;
            }

            public function getSide()
            {
                return $this->side;
            }

            public function get($role = false)
            {
                return $this->linked_ids;
            }

            public function add($rel_keys, $additional_values = [])
            {
                $this->added[] = [(string) $rel_keys, $additional_values];
                return true;
            }

            public function remove($related_id)
            {
                $this->removed[] = (string) $related_id;
                return true;
            }
        }
    }
}

namespace MintHCM\Tests\Unit\AI\Tools {

    final class LegacyStubs
    {
        public static function reset(): void
        {
            global $current_user;

            \BeanFactory::$beans = [];
            \BeanFactory::$field_defs = [];
            \BeanFactory::$new_bean_denied_actions = [];
            \ACLController::$denied = [];

            $current_user = new \SugarBean();
            $current_user->id = 'current-user-id';
        }

        /**
         * Registers an existing record so BeanFactory::getBean($module, $id) returns it.
         *
         * @param list<string>         $denied_actions
         * @param array<string, mixed> $field_defs
         */
        public static function record(string $module, string $id, array $denied_actions = [], array $field_defs = []): \SugarBean
        {
            $bean = new \SugarBean();
            $bean->id = $id;
            $bean->module_name = $module;
            $bean->table_name = strtolower($module);
            $bean->field_defs = $field_defs;
            $bean->denied_actions = $denied_actions;
            \BeanFactory::$beans[$module][$id] = $bean;

            return $bean;
        }
    }
}
