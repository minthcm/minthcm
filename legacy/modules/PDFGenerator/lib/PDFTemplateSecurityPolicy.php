<?php

/**
 * Smarty security policy for user-editable PDF templates.
 *
 * PDF template content is written by regular users (default roles Manager / HR / Payroll can edit
 * PDFTemplates), so it must never reach the full Smarty engine. This policy is an allowlist: only
 * variables, conditions, loops and formatting modifiers are permitted. PHP function calls, file
 * includes, static classes, constants, superglobals and Sugar plugins such as sugar_include /
 * sugar_run_helper are rejected at compile time with a SmartyCompilerException.
 *
 * Note: an empty array in Smarty_Security means "everything allowed" and null means "nothing" --
 * every list below that must deny all is therefore null, never [].
 */
class PDFTemplateSecurityPolicy extends Smarty_Security
{
    public $php_functions = ['isset', 'empty', 'count', 'sizeof', 'in_array', 'is_array', 'time'];

    // Unregistered PHP functions used as modifiers -- none; formatting goes through plugins below.
    public $php_modifiers = null;

    public $static_classes = null;

    public $trusted_static_methods = null;

    public $trusted_static_properties = null;

    // Closing tags are checked separately by the compiler, so they have to be listed explicitly.
    public $allowed_tags = [
        'if', 'elseif', 'else', 'ifclose',
        'foreach', 'foreachelse', 'foreachclose',
        'section', 'sectionelse', 'sectionclose',
        'capture', 'captureclose',
        'strip', 'stripclose',
        'ldelim', 'rdelim',
        'counter', 'cycle',
    ];

    // Reviewed plugins only: pure string/number formatting, no I/O, eval or user callbacks.
    public $allowed_modifiers = [
        'escape', 'upper', 'lower', 'capitalize', 'cat', 'date_format', 'default', 'nl2br',
        'number_format', 'replace', 'spacify', 'string_format', 'strip', 'strip_tags', 'truncate',
        'wordwrap', 'indent', 'count_characters', 'count_words', 'strlen', 'round',
        // Registered as modifiers by Sugar_Smarty.
        'count', 'intval', 'is_string', 'substr', 'strpos', 'strtoupper', 'strval',
    ];

    public $disabled_special_smarty_vars = [
        'template_object', 'template', 'const', 'config', 'env', 'server', 'session', 'cookies',
        'get', 'post', 'request', 'current_dir',
    ];

    public $allow_constants = false;

    public $allow_super_globals = false;

    public $streams = null;

    public $secure_dir = [];

    public $trusted_dir = [];

    public $trusted_uri = [];
}
