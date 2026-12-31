<?php

namespace MintHCM\Lib\MintLogic\Modules\_example\Validators;

use MintHCM\Lib\MintLogic\Exceptions\ValidationException;
use MintHCM\Lib\MintLogic\Validator;

class ExampleValidator extends Validator
{
    public function validate($bean, $field = null)
    {
        $db = $this->getDb();
        // Bean values come from the request: always pass them through $db->quoted(), never interpolate raw.
        $name = $db->quoted((string) $bean->name);
        $id = $db->quoted((string) $bean->id);
        if ($db->getOne("SELECT id FROM {$bean->table_name} WHERE deleted = 0 AND name = {$name} AND id != {$id}")) {
            throw new ValidationException('ERR_BEAN_WITH_THAT_NAME_EXISTS');
        }
    }
}
