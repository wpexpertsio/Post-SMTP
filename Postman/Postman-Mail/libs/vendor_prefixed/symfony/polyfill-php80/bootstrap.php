<?php

/*
 * PHP 8.0 get_debug_type() polyfill for Guzzle on PHP 7.4.
 * Based on Symfony polyfill-php80 (MIT).
 */

if (!function_exists('get_debug_type')) {
    /**
     * @param mixed $value
     */
    function get_debug_type($value): string
    {
        switch (true) {
            case null === $value:
                return 'null';
            case is_bool($value):
                return 'bool';
            case is_string($value):
                return 'string';
            case is_array($value):
                return 'array';
            case is_int($value):
                return 'int';
            case is_float($value):
                return 'float';
            case is_object($value):
                return get_class($value);
            case is_resource($value):
                return 'resource';
            default:
                return 'unknown';
        }
    }
}