<?php

$finder = PhpCsFixer\Finder::create()
    ->in(__DIR__ . '/src')
;

$config = new PhpCsFixer\Config();
$config
    ->setRules([
        '@PSR2'        => true,
        'array_syntax' => [
            'syntax' => 'short',
        ],
        // Let git manage line endings cross-platform, as in phpcs-ruleset.xml
        'line_ending'  => false,
    ])
    ->setFinder($finder)
;

return $config;
