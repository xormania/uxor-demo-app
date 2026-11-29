<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
require $root.'/'.'vendor'.'/autoload.php';

$preparation = new \Xormania\UXor\SymfonyPreparation();
try {
    if (['--check'] === array_slice($argv, 1)) {
        $state = $preparation->status($root);
        echo json_encode([
            'enabled' => $state['enabled'],
            'fresh' => $state['fresh'],
            'preparationId' => $state['preparation_id'],
        ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        if ($state['enabled'] && !$state['fresh']) {
            fwrite(STDERR, $state['summary']." Run uxor prepare in the application's PHP environment, then retry.\n");
            exit(3);
        }
        exit(0);
    }
    if (count($argv) !== 1) {
        throw new \InvalidArgumentException('Use worker.php without arguments, or --check.');
    }
    $preparation->assertFresh($root);
    putenv('MAGO_EXTENSION_BACKEND=php');
    (new \Mago\Sdk\Worker(
        \ByteKitsune\MagoSymfonyWiring\SymfonyWiringExtension::fromContainerReference(
            $root,
            \Xormania\UXor\SymfonyPreparation::REFERENCE,
        ),
    ))->run();
} catch (\Throwable $error) {
    fwrite(STDERR, "UXor Symfony wiring is unavailable. Run uxor environment, then uxor prepare in the application's PHP environment.\n");
    exit(3);
}
