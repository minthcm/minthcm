<?php


namespace MintHCM\Lib\MintLogic\Validators;

use MintHCM\Lib\MintLogic\Exceptions\ValidationException;
use MintHCM\Lib\MintLogic\Validator;

class ReservationValidator extends Validator
{
    public function validate($bean, $field = null)
    {
        $db = $this->getDb();

        $resource_id = $db->quoted((string) $bean->resource_id);
        $id = $db->quoted((string) $bean->id);
        $starting_date = $db->quoted((string) $bean->starting_date);
        $ending_date = $db->quoted((string) $bean->ending_date);

        $query = "SELECT id FROM {$bean->table_name} WHERE deleted = 0 AND resource_id = {$resource_id} AND id != {$id} AND (
                (starting_date <= {$starting_date} AND ending_date > {$starting_date}) OR
                (starting_date < {$ending_date} AND ending_date >= {$ending_date}) OR
                (starting_date >= {$starting_date} AND ending_date <= {$ending_date})
            )";

        if ($db->getOne($query)) {
            throw new ValidationException('ERR_RESERVATION_TIME_CONFLICT');
        }
    }
}
