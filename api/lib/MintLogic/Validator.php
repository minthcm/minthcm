<?php

namespace MintHCM\Lib\MintLogic;

abstract class Validator
{
    public abstract function validate($bean, $field = null);

    /**
     * Database connection used by validators. Every value interpolated into SQL
     * must go through $db->quoted() — bean fields come straight from the request.
     */
    protected function getDb()
    {
        return \DBManagerFactory::getInstance();
    }
}
