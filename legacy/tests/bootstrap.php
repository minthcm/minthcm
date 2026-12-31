<?php
/**
 * Minimal bootstrap for legacy unit tests: no database, no entryPoint.php.
 * Tests must cover pure code only (no Sugar globals / DB access).
 */
if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}

require_once dirname(__DIR__) . '/vendor/autoload.php';
