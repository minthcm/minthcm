<?php

namespace MintHCM\Lib\MintLogic\Modules\Meetings\Validators;

use MintHCM\Lib\MintLogic\Exceptions\ValidationException;
use MintHCM\Lib\MintLogic\Modules\Meetings\MeetingDuration;
use MintHCM\Lib\MintLogic\Validator;

class MeetingDateEndValidator extends Validator
{
    public function validate($bean, $field = null)
    {
        if (MeetingDuration::isReversed($bean->date_start, $bean->date_end)) {
            throw new ValidationException('LBL_MEETING_DATE_END_BEFORE_START');
        }
    }
}
