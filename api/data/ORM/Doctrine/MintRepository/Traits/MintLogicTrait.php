<?php

namespace MintHCM\Data\ORM\Doctrine\MintRepository\Traits;

use MintHCM\Data\ORM\Doctrine\MintEntity\MintEntity;
use MintHCM\Lib\MintLogic\MintLogic;

trait MintLogicTrait
{
    /**
     * Apply calculated MintLogic rules to the entity before save
     *
     * @param MintEntity $entity The entity to apply calculated logic to
     * @return void
     */
    public function applyCalculated(MintEntity $entity): void
    {
        $rules = (new MintLogic($entity->getMintBean()))->getChanged(null)['rules'] ?? [];
        foreach ($rules as $rule) {
            if (empty($rule['trigger']) || empty($rule['logic']['calculated'])) {
                continue;
            }
            foreach ($rule['logic']['calculated'] as $field => $value) {
                $entity->{$field} = $value;
            }
        }
    }
}
