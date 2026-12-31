<?php

namespace MintHCM\Lib\MintLogic\Modules\Delegations\Validators;

use MintHCM\Lib\MintLogic\Exceptions\ValidationException;
use MintHCM\Lib\MintLogic\Validator;

class DelegationValidator extends Validator
{
    public function validate($bean, $field = null)
    {
        $db = $this->getDb();
        $query = sprintf(
            "SELECT id FROM %s WHERE deleted = 0 AND name = %s AND start_date = %s AND end_date = %s AND id != %s",
            $bean->table_name,
            $db->quoted((string) $bean->name),
            $db->quoted((string) $bean->start_date),
            $db->quoted((string) $bean->end_date),
            $db->quoted((string) $bean->id)
        );
        if ($db->getOne($query)) {
            throw new ValidationException('ERR_DELEGATION_EXISTS');
        }
    }
}
