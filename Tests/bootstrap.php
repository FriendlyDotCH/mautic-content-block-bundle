<?php

declare(strict_types=1);

$mauticRoot   = dirname(__DIR__, 3);
$pluginVendor = dirname(__DIR__).'/vendor/autoload.php';
$mauticVendor = $mauticRoot.'/vendor/autoload.php';

// The Mautic root autoloader must win: a plugin-local `composer install` pulls its own
// mautic/core-lib, which does not ship AppTestKernel and diverges from the running app.
if (file_exists($mauticVendor)) {
    include_once $mauticVendor;
} elseif (file_exists($pluginVendor)) {
    include_once $pluginVendor;
} else {
    throw new RuntimeException('Composer autoload not found.');
}

$kernelDir = $mauticRoot.'/app';
if (is_dir($kernelDir)) {
    $_SERVER['KERNEL_DIR'] = $kernelDir;
    $_ENV['KERNEL_DIR']    = $kernelDir;
}

// Do not load phpstan-bootstrap.php here: it defines MAUTIC_TABLE_PREFIX='' and blocks
// Mautic\CoreBundle\Test\Extensions\DbPrefix from setting test_.
