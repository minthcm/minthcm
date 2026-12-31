<?php

class IdeasAvailableActionsManager
{
    public $available_actions;
    public $idea;
    public $current_user;
    protected $can_decide = null;

    const DISPLAY_ACTION_BUTTONS_STATUSES = ['new', 'in_progress'];

    public function __construct($idea)
    {
        global $current_user;
        $this->current_user = $current_user;
        $this->idea = $idea;
        $this->available_actions = [];
    }

    public function getAvailableActions()
    {
        $this->can_decide = null;
        $this->available_actions['accept'] = $this->getAcceptActionAvailability();
        $this->available_actions['reject'] = $this->getRejectActionAvailability();
        $this->available_actions['forward'] = $this->getForwardActionAvailability();
        return $this->available_actions;
    }

    protected function getAcceptActionAvailability()
    {
        return $this->canDecide();
    }

    protected function getRejectActionAvailability()
    {
        return $this->canDecide();
    }

    protected function getForwardActionAvailability()
    {
        return empty($this->idea->user_id) || $this->canDecide();
    }

    /**
     * Computed once per getAvailableActions() call: the superior chain costs one query per level.
     */
    protected function canDecide()
    {
        if ($this->can_decide === null) {
            // Cheap checks first, the superior chain last.
            $this->can_decide = in_array($this->idea->status, self::DISPLAY_ACTION_BUTTONS_STATUSES)
                && ($this->isDecisionMaker() || $this->isSuperior());
        }
        return $this->can_decide;
    }

    /**
     * Walks the author's reports_to_id chain upwards and stops at the current user.
     * The visited set stops the walk on a cyclic reports_to chain.
     */
    protected function isSuperior()
    {
        if (empty($this->current_user->id)) {
            return false;
        }
        $visited = [];
        $user_id = $this->idea->assigned_user_id;
        while (!empty($user_id) && !isset($visited[$user_id])) {
            $visited[$user_id] = true;
            $user_id = $this->getReportsToId($user_id);
            if (!empty($user_id) && !isset($visited[$user_id]) && $user_id === $this->current_user->id) {
                return true;
            }
        }
        return false;
    }

    protected function isDecisionMaker()
    {
        return !empty($this->current_user->id) && $this->current_user->id == $this->idea->user_id;
    }

    protected function getReportsToId($user_id)
    {
        $db = DBManagerFactory::getInstance();
        return $db->getOne(
            'SELECT reports_to_id FROM users WHERE id = ' . $db->quoted($user_id) . ' AND deleted = 0'
        ) ?: null;
    }
}
