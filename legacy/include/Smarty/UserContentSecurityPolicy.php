<?php

/**
 * MintHCM is a Human Capital Management software based on SuiteCRM developed by MintHCM,
 * Copyright (C) 2018-2024 MintHCM
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU Affero General Public License version 3 as published by the
 * Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU Affero General Public License for more
 * details.
 */

/**
 * Smarty sandbox for template content edited by users (e.g. Advanced PDF Templates).
 *
 * Content written by users must never be treated as trusted template code: it may only read the
 * assigned variables and use a small allowlist of control structures and value modifiers. Anything
 * else (PHP functions, static classes, superglobals, constants, include/fetch/eval and every other
 * function plugin) is rejected by the compiler with a SmartyException.
 *
 * Projects can extend the allowlists with a class named CustomUserContentSecurityPolicy defined in
 * custom/include/Smarty/CustomUserContentSecurityPolicy.php (it must extend this class).
 */
class UserContentSecurityPolicy extends Smarty_Security
{
    /**
     * Compile id isolating templates compiled under this policy from the same templates compiled
     * without it - Smarty keys the compiled string template by its content only, so a file
     * compiled earlier without the sandbox would otherwise be executed despite the policy.
     */
    public const COMPILE_ID = 'user_content_sandbox';

    public $php_functions = ['isset', 'empty', 'count', 'in_array', 'is_array'];
    public $php_modifiers = ['escape', 'count', 'nl2br'];
    public $static_classes = null;
    public $trusted_static_methods = null;
    public $trusted_static_properties = null;
    public $streams = null;
    public $allow_super_globals = false;
    public $allow_constants = false;
    public $secure_dir = [];
    public $trusted_dir = [];
    public $trusted_uri = [];
    public $disabled_modifiers = ['debug_print_var'];
    public $disabled_special_smarty_vars = ['version', 'template', 'current_dir'];
    public $allowed_tags = [
        'if', 'elseif', 'else', 'ifclose',
        'foreach', 'foreachelse', 'foreachclose', 'break', 'continue',
        'section', 'sectionelse', 'sectionclose',
        'assign',
        'capture', 'captureclose',
        'strip', 'stripclose',
        'literal', 'literalclose',
        'ldelim', 'rdelim',
    ];

    /**
     * Smarty_Security does not restrict property/method access on assigned objects, so an object
     * assigned to a sandboxed template (e.g. a Link2 field of a bean, which exposes the database
     * connection) is a way to run SQL. Only plain values may be assigned to user content.
     *
     * @param mixed $value
     * @return bool
     */
    public static function isAssignableValue($value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (!self::isAssignableValue($item)) {
                    return false;
                }
            }
            return true;
        }
        return $value === null || is_scalar($value);
    }

    /**
     * Enable the sandbox on the given Smarty instance.
     *
     * @param Smarty $smarty
     * @return void
     */
    public static function apply(Smarty $smarty): void
    {
        $custom_file = 'custom/include/Smarty/CustomUserContentSecurityPolicy.php';
        if (file_exists($custom_file)) {
            require_once $custom_file;
        }
        $policy_class = class_exists('CustomUserContentSecurityPolicy', false)
            && is_subclass_of('CustomUserContentSecurityPolicy', self::class)
            ? 'CustomUserContentSecurityPolicy'
            : self::class;

        $smarty->enableSecurity($policy_class);
        $smarty->compile_id = self::COMPILE_ID;
    }
}
