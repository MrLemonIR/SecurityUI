<?php

declare(strict_types=1);

/**
 * Build script: creates SecurityUI.phar in the project root.
 * Usage: php -d phar.readonly=0 build.php
 */

$root = __DIR__;
$pharFile = $root . '/SecurityUI.phar';
if(file_exists($pharFile)){
    unlink($pharFile);
}
$phar = new Phar($pharFile);
$phar->startBuffering();
$phar->buildFromDirectory($root, '/^(?!.*(\.git|\.phar|build\.php)).*$/');
$phar->setStub("<?php __HALT_COMPILER();");
$phar->stopBuffering();
echo "Built " . $pharFile . PHP_EOL;
