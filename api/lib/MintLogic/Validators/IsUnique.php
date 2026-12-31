<?php

namespace MintHCM\Lib\MintLogic\Validators;

use MintHCM\Lib\MintLogic\Exceptions\ValidationException;
use MintHCM\Lib\MintLogic\Validator;

class IsUnique extends Validator
{
    public function validate($bean, $field = 'name')
    {
        if (!$this->isDbField($bean, $field) || empty($bean->$field)) {
            return;
        }
        $db = $this->getDb();
        $value = $db->quoted((string) $bean->$field);
        $id = $db->quoted((string) $bean->id);
        if ($db->getOne("SELECT id FROM {$bean->table_name} WHERE deleted = 0 AND {$field} = {$value} AND id != {$id}")) {
            throw new ValidationException('ERR_NOT_UNIQUE');
        }
    }

    /**
     * Only real table columns may be used as an SQL identifier.
     */
    protected function isDbField($bean, $field): bool
    {
        $def = is_string($field) ? ($bean->field_defs[$field] ?? null) : null;
        return is_array($def) && ($def['source'] ?? 'db') === 'db';
    }
}
