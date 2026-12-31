<?php

// Minimal stand-ins for the legacy helpers used by Sugar_Smarty's constructor, so that the class
// can be unit tested without bootstrapping the whole legacy application.
if (!defined('sugarEntry')) {
    define('sugarEntry', true);
}
if (!defined('SUGAR_SMARTY_DIR')) {
    define('SUGAR_SMARTY_DIR', sys_get_temp_dir() . '/mint_sugar_smarty_test_' . getmypid() . '/');
}
if (!function_exists('sugar_cached')) {
    function sugar_cached($file)
    {
        return sys_get_temp_dir() . '/mint_sugar_smarty_test_' . getmypid() . '/' . $file;
    }
}
if (!function_exists('mkdir_recursive')) {
    function mkdir_recursive($path, $check_is_parent_dir = false)
    {
        return is_dir($path) || mkdir($path, 0777, true);
    }
}
if (!function_exists('getVersionedPath')) {
    function getVersionedPath($path)
    {
        return $path;
    }
}
if (!function_exists('url2html')) {
    // registered by Sugar_Smarty as a modifier, so it has to exist
    function url2html($text)
    {
        return $text;
    }
}
if (!defined('SUGAR_PATH')) {
    define('SUGAR_PATH', sys_get_temp_dir());
}
if (!class_exists('SugarThemeRegistry', false)) {
    // loadTemplatePath() only needs the name of the current theme
    class SugarThemeRegistry
    {
        public static function current()
        {
            return 'SuiteP';
        }
    }
}
if (!function_exists('get_custom_file_if_exists')) {
    function get_custom_file_if_exists($file)
    {
        return $file;
    }
}
