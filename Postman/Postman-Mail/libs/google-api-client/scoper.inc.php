<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

declare(strict_types=1);

use Isolated\Symfony\Component\Finder\Finder;

$google_services = implode('|', array('Gmail'));

return array(
    'prefix'                     => 'PostSMTP\\Vendor',
    'finders'                    => array(
        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->notName('/LICENSE|.*\\.md|.*\\.dist|Makefile|composer\\.(json|lock)/')
            ->exclude(array('doc', 'test', 'test_old', 'tests', 'Tests', 'vendor-bin'))
            ->path('#^google/apiclient/#')
            ->path('#^google/auth/#')
            ->in('vendor'),

        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->notName('/LICENSE|.*\\.md|.*\\.dist|Makefile|composer\\.json|composer\\.lock/')
            ->exclude(array('doc', 'test', 'test_old', 'tests', 'Tests', 'vendor-bin'))
            ->path("#^google/apiclient-services/src/($google_services)/#")
            ->in('vendor'),

        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->name("#^($google_services)\\.php$#")
            ->depth('== 0')
            ->in('vendor/google/apiclient-services/src'),

        Finder::create()
            ->files()
            ->ignoreVCS(true)
            ->name('#^autoload.php$#')
            ->depth('== 0')
            ->in('vendor/google/apiclient-services'),
    ),
    'files-whitelist'            => array(),
    'patchers'                   => array(
        function ($file_path, $prefix, $contents) {
            $contents = str_replace("\\{$prefix}\\static", 'static', $contents);

            if (preg_match('#google/apiclient/src/Google/Http/REST\\.php$#', $file_path)) {
                $contents = str_replace("\\{$prefix}\\intVal", '\\intval', $contents);
            }

            if (false !== strpos($file_path, 'vendor/google/apiclient/') || false !== strpos($file_path, 'vendor/google/auth/')) {
                $s_prefix = str_replace('\\', '\\\\', $prefix);
                $contents = str_replace("'\\\\GuzzleHttp\\\\ClientInterface", "'\\\\" . $s_prefix . '\\\\GuzzleHttp\\\\ClientInterface', $contents);
                $contents = str_replace('"\\\\GuzzleHttp\\\\ClientInterface', '"\\\\' . $s_prefix . '\\\\GuzzleHttp\\\\ClientInterface', $contents);
                $contents = str_replace("'GuzzleHttp\\\\ClientInterface", "'" . $s_prefix . '\\\\GuzzleHttp\\\\ClientInterface', $contents);
                $contents = str_replace('"GuzzleHttp\\\\ClientInterface', '"' . $s_prefix . '\\\\GuzzleHttp\\\\ClientInterface', $contents);
                $contents = str_replace("'\\\\Psr\\\\", "'\\\\" . $s_prefix . '\\\\Psr\\\\', $contents);
                $contents = str_replace('"\\\\Psr\\\\', '"\\\\' . $s_prefix . '\\\\Psr\\\\', $contents);
                $contents = str_replace("'Psr\\\\", "'" . $s_prefix . '\\\\Psr\\\\', $contents);
                $contents = str_replace('"Psr\\\\', '"' . $s_prefix . '\\\\Psr\\\\', $contents);
                $contents = str_replace("'\\\\Firebase\\\\", "'\\\\" . $s_prefix . '\\\\Firebase\\\\', $contents);
                $contents = str_replace('"\\\\Firebase\\\\', '"\\\\' . $s_prefix . '\\\\Firebase\\\\', $contents);
            }

            if (false !== strpos($file_path, 'vendor/google/apiclient/')) {
                $contents = str_replace("'Google_", "'" . $prefix . '\\Google_', $contents);
                $contents = str_replace('"Google_', '"' . $prefix . '\\Google_', $contents);
            }

            return $contents;
        },
    ),
    'whitelist'                  => array(),
    'whitelist-global-constants' => false,
    'whitelist-global-classes'   => false,
    'whitelist-global-functions' => false,
);