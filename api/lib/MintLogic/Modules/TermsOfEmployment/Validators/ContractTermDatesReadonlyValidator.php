<?php

namespace MintHCM\Lib\MintLogic\Modules\TermsOfEmployment\Validators;

use MintHCM\Lib\MintLogic\Validator;

class ContractTermDatesReadonlyValidator extends Validator
{
    public function validate($bean, $field = null)
    {
        if (!empty($bean->id)) {
            $db = $this->getDb();
            $info = $db->fetchByAssoc($db->query($this->getTermsOfEmploymentReadonlyFieldsDataSQL($db, $bean->id)));
            if (empty($info)) {
                return [
                    'contract_name' => false,
                    'term_starting_date' => false,
                    'term_ending_date' => false,
                ];
            }
            $contract_id = $bean->contract_id ?? $info['contract_id'] ?? '';
            $term_starting_date = $bean->term_starting_date ?? $info['term_starting_date'] ?? '';
            $term_ending_date = $bean->term_ending_date ?? $info['term_ending_date'] ?? '';
            if (!empty($contract_id) && !empty($db->fetchByAssoc($db->query($this->getDifferentTermsOfEmploymentIdsByTermDatesDataSQL($db, $contract_id, $term_starting_date, $term_ending_date))))) {
                return [
                    'contract_name' => true,
                    'term_starting_date' => true,
                    'term_ending_date' => true,
                ];
            }
        }
        return [
            'contract_name' => false,
            'term_starting_date' => false,
            'term_ending_date' => false,
        ];
    }

    protected function getTermsOfEmploymentReadonlyFieldsDataSQL($db, string $id): string
    {
        return "SELECT
                    term_starting_date, term_ending_date, contract_id
                FROM
                    termsofemployment
                WHERE
                    id = {$db->quoted($id)}
        ";
    }

    protected function getDifferentTermsOfEmploymentIdsByTermDatesDataSQL($db, string $contract_id, string $term_starting_date, string $term_ending_date): string
    {
        $term_ending_date_sql = '' !== $term_ending_date ? $db->quoted($term_ending_date) : "'2099-12-31'";
        return "SELECT
                    t1.id, t2.id
                FROM
                    termsofemployment t1
                JOIN
                    termsofemployment t2 ON t1.contract_id = t2.contract_id
                WHERE
                    t1.deleted = 0
                    AND t2.deleted = 0
                    AND t1.contract_id = {$db->quoted($contract_id)}
                    AND t1.term_ending_date < {$db->quoted($term_starting_date)}
                    AND t2.term_starting_date > {$term_ending_date_sql}
        ";
    }
}
