<?php

// This file is managed by Mate - use `discover` or `skills:*` commands
// over manual editing. Only changes to `mode` or `enabled` are kept,
// every other key is overwritten by Mate.

return [
    'symfony/ai-mate' => [
        'enabled' => true,
        'skills' => [
            'php-environment-check' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-mate/skills/php-environment-check',
                'source_hash' => 'sha256:475400c87571d228335fb80f414c56a80110e182268df65f9f84bc9bfb2aa6f3',
                'hash' => 'sha256:56de92962de6233284c439de64b1cef66487c56c07e6c3357658139cf4d82527',
                'targets' => [
                    '.agents/skills/mate-php-environment-check',
                    '.claude/skills/mate-php-environment-check',
                ],
            ],
            'system-information' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-mate/skills/system-information',
                'source_hash' => 'sha256:7249544b603ecd416fae22cd92b465257619306f88a50dc8efd9653606e9e460',
                'hash' => 'sha256:fcbfe6ea831b35299f5ba646bf63dbd761e184e7ad196087a350a060f9915973',
                'targets' => [
                    '.agents/skills/mate-system-information',
                    '.claude/skills/mate-system-information',
                ],
            ],
        ],
    ],
    'symfony/ai-monolog-mate-extension' => [
        'enabled' => true,
        'skills' => [
            'symfony-log-investigation' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-monolog-mate-extension/skills/symfony-log-investigation',
                'source_hash' => 'sha256:42c6c989f8b7a3b655b57175cdf7cfdefc646d8aca51dd96dfbcbb654f5ef195',
                'hash' => 'sha256:3e58dbae491d13e0569851f070e0253b43485c20be086e22fadfcca6fa1534a9',
                'targets' => [
                    '.agents/skills/mate-symfony-log-investigation',
                    '.claude/skills/mate-symfony-log-investigation',
                ],
            ],
        ],
    ],
    'symfony/ai-symfony-mate-extension' => [
        'enabled' => true,
        'skills' => [
            'symfony-dotenv-diagnostics' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-symfony-mate-extension/skills/symfony-dotenv-diagnostics',
                'source_hash' => 'sha256:527b1145e7386d15260509f88da26cb3158e17ae140f14c672ed299da1878ab0',
                'hash' => 'sha256:f4a3a9983496173dcdb8e27ed402a73e0f03d763060cbb668db1b993016d1f62',
                'targets' => [
                    '.agents/skills/mate-symfony-dotenv-diagnostics',
                    '.claude/skills/mate-symfony-dotenv-diagnostics',
                ],
            ],
            'symfony-profiler-debugging' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-symfony-mate-extension/skills/symfony-profiler-debugging',
                'source_hash' => 'sha256:bf384469e0e92af2b40ede7367090e4a41ff48f75a11f2ac5e64a2e4335068be',
                'hash' => 'sha256:adddef46d3cf8613d2d664f5f214e91572b6ae859406bd4d1d0196c11af1f7cb',
                'targets' => [
                    '.agents/skills/mate-symfony-profiler-debugging',
                    '.claude/skills/mate-symfony-profiler-debugging',
                ],
            ],
            'symfony-request-triage' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-symfony-mate-extension/skills/symfony-request-triage',
                'source_hash' => 'sha256:3b10b98407be5b6081423aeb8146b16eb81984264e50f2a5a38ac1706cc65581',
                'hash' => 'sha256:5d2c994451acdd9c07b18eba18833a15d7598b7f2cab3b7f8c5346ebc3928f4e',
                'targets' => [
                    '.agents/skills/mate-symfony-request-triage',
                    '.claude/skills/mate-symfony-request-triage',
                ],
            ],
            'symfony-service-inspection' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/symfony/ai-symfony-mate-extension/skills/symfony-service-inspection',
                'source_hash' => 'sha256:6fa685f2b72129b96754ca1aff0e533f1c04fb5ff3a9ceddafab9059142bc0c8',
                'hash' => 'sha256:d4f0247d8c0355d714a1b6c8a738b2200bc802cf3c1f402a73b6866f164f14c1',
                'targets' => [
                    '.agents/skills/mate-symfony-service-inspection',
                    '.claude/skills/mate-symfony-service-inspection',
                ],
            ],
        ],
    ],
    'xormania/uxor' => [
        'enabled' => true,
        'skills' => [
            'uxor-build' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/xormania/uxor/packages/uxor/skills/uxor-build',
                'source_hash' => 'sha256:ff1af1d9cab6b2161a55db6b5b2eb8da5b8684433c52f6b3b3f5cd6c815c9ac1',
                'hash' => 'sha256:f725f167fe36f85d3dd3d62b444ce428e3c622d9deae6b07bca96dc3e405d984',
                'targets' => [
                    '.agents/skills/mate-uxor-build',
                    '.claude/skills/mate-uxor-build',
                ],
            ],
            'uxor-setup' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/xormania/uxor/packages/uxor/skills/uxor-setup',
                'source_hash' => 'sha256:39d97a0a44a174a1ebc74457ed0719306400787106053b479e9f83d54d52d2b8',
                'hash' => 'sha256:740c27ec3c8e5a780e0567ccffa16bd01a12049bdc9e07d6d340fb90e9a26255',
                'targets' => [
                    '.agents/skills/mate-uxor-setup',
                    '.claude/skills/mate-uxor-setup',
                ],
            ],
            'uxor-verify' => [
                'enabled' => true,
                'mode' => 'managed',
                'state' => 'managed',
                'source' => 'vendor/xormania/uxor/packages/uxor/skills/uxor-verify',
                'source_hash' => 'sha256:bece0a3331897da391e11c932f5b308d7b81b76338cb1e655150cc336e3faf94',
                'hash' => 'sha256:b27c76fbacd4ba1624c3fad74fb72cc2c2b5ee31c7fe9f8fe3d443df3c22837c',
                'targets' => [
                    '.agents/skills/mate-uxor-verify',
                    '.claude/skills/mate-uxor-verify',
                ],
            ],
        ],
    ],
];
