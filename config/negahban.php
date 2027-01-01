<?php

use App\Services\Scanner\Modules\BackdoorScanner;
use App\Services\Scanner\Modules\CmsScanner;
use App\Services\Scanner\Modules\CodeQualityScanner;
use App\Services\Scanner\Modules\CorsScanner;
use App\Services\Scanner\Modules\DirectoryListingScanner;
use App\Services\Scanner\Modules\DnsEmailScanner;
use App\Services\Scanner\Modules\ExposedFilesScanner;
use App\Services\Scanner\Modules\FrontendSlopScanner;
use App\Services\Scanner\Modules\HeadersScanner;
use App\Services\Scanner\Modules\LighthouseScanner;
use App\Services\Scanner\Modules\MixedContentScanner;
use App\Services\Scanner\Modules\NucleiScanner;
use App\Services\Scanner\Modules\OutdatedJsScanner;
use App\Services\Scanner\Modules\SecretsRepoScanner;
use App\Services\Scanner\Modules\TlsScanner;
use App\Services\Scanner\Modules\ZapActiveScanner;

return [

    /*
    |--------------------------------------------------------------------------
    | Module registry
    |--------------------------------------------------------------------------
    | Every scanner module, keyed by a stable slug. `intrusive` modules send
    | active/aggressive traffic and are only ever run against targets the
    | operator has marked authorized (see Target::canRunIntrusive()).
    |
    |  group:  passive | active | code   (how the module reaches the target)
    */
    'modules' => [
        'headers' => [
            'class'     => HeadersScanner::class,
            'label'     => 'Security headers & cookies',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'tls' => [
            'class'     => TlsScanner::class,
            'label'     => 'TLS / SSL configuration',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'exposed_files' => [
            'class'     => ExposedFilesScanner::class,
            'label'     => 'Exposed files & secrets (live)',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'frontend_slop' => [
            'class'     => FrontendSlopScanner::class,
            'label'     => 'Front-end red flags & broken links',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'lighthouse' => [
            'class'     => LighthouseScanner::class,
            'label'     => 'Performance / SEO / a11y (Lighthouse)',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'secrets_repo' => [
            'class'     => SecretsRepoScanner::class,
            'label'     => 'Committed secrets (gitleaks)',
            'group'     => 'code',
            'intrusive' => false,
        ],
        'code_quality' => [
            'class'     => CodeQualityScanner::class,
            'label'     => 'Code quality & AI slop',
            'group'     => 'code',
            'intrusive' => false,
        ],
        'backdoor' => [
            'class'     => BackdoorScanner::class,
            'label'     => 'Backdoors & web shells',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'dns_email' => [
            'class'     => DnsEmailScanner::class,
            'label'     => 'DNS & email security (SPF/DMARC/CAA)',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'cors' => [
            'class'     => CorsScanner::class,
            'label'     => 'CORS policy',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'mixed_content' => [
            'class'     => MixedContentScanner::class,
            'label'     => 'Mixed content (HTTP on HTTPS)',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'dir_listing' => [
            'class'     => DirectoryListingScanner::class,
            'label'     => 'Open directory listings',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'outdated_js' => [
            'class'     => OutdatedJsScanner::class,
            'label'     => 'Outdated JS libraries',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'cms' => [
            'class'     => CmsScanner::class,
            'label'     => 'CMS / WordPress exposure',
            'group'     => 'passive',
            'intrusive' => false,
        ],
        'nuclei' => [
            'class'     => NucleiScanner::class,
            'label'     => 'Known CVEs & misconfigurations (nuclei)',
            'group'     => 'active',
            // Detection mode (exploit templates excluded) — safe to run for
            // everyone, including invited friends, against their own sites.
            'intrusive' => false,
        ],
        'zap_active' => [
            'class'     => ZapActiveScanner::class,
            'label'     => 'Active injection scan (OWASP ZAP)',
            'group'     => 'active',
            'intrusive' => true,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Severity weights & grading
    |--------------------------------------------------------------------------
    | A site's letter grade is derived from a weighted penalty of open
    | findings, normalised so that a clean site scores 100 (grade A).
    */
    'severity_weights' => [
        'critical' => 40,
        'high'     => 20,
        'medium'   => 8,
        'low'      => 3,
        'info'     => 0,
    ],

    'grade_thresholds' => [
        // minimum score (0-100) required for each grade, highest first
        'A' => 90,
        'B' => 75,
        'C' => 60,
        'D' => 40,
        'E' => 20,
        'F' => 0,
    ],

    /*
    |--------------------------------------------------------------------------
    | External binaries
    |--------------------------------------------------------------------------
    */
    'bin' => [
        'nuclei'     => env('NEGAHBAN_BIN_NUCLEI', 'nuclei'),
        'testssl'    => env('NEGAHBAN_BIN_TESTSSL', 'testssl.sh'),
        'lighthouse' => env('NEGAHBAN_BIN_LIGHTHOUSE', 'lighthouse'),
        'gitleaks'   => env('NEGAHBAN_BIN_GITLEAKS', 'gitleaks'),
        'phpstan'    => env('NEGAHBAN_BIN_PHPSTAN', 'phpstan'),
        'git'        => env('NEGAHBAN_BIN_GIT', 'git'),
        'node'       => env('NEGAHBAN_BIN_NODE', 'node'),
    ],

    'zap' => [
        'enabled'  => env('NEGAHBAN_ZAP_ENABLED', false),
        'base_url' => env('NEGAHBAN_ZAP_BASE_URL', 'http://127.0.0.1:8090'),
        'api_key'  => env('NEGAHBAN_ZAP_API_KEY', ''),
    ],

    // Hard ceiling in seconds for any single scanner process (rule 10).
    'process_timeout' => (int) env('NEGAHBAN_PROCESS_TIMEOUT', 900),

    // Tighter cap just for nuclei, so scans stay snappy; it writes findings
    // incrementally, so a capped run still returns what it found.
    'nuclei_timeout' => (int) env('NEGAHBAN_NUCLEI_TIMEOUT', 180),

    // HTTP client timeout for the native PHP probes (rule 10).
    'http_timeout' => 15,

    // Working dir for cloned repos (code/secret scanning).
    'workspace' => env('NEGAHBAN_WORKSPACE', storage_path('app/workspace')),

    /*
    |--------------------------------------------------------------------------
    | Invite code
    |--------------------------------------------------------------------------
    | When set, /register is open and a new account must supply this exact
    | code. Blank (the default) keeps registration closed entirely. Share the
    | code only with people you want to let in.
    */
    'invite_code' => env('NEGAHBAN_INVITE_CODE', ''),

    /*
    |--------------------------------------------------------------------------
    | Alerts
    |--------------------------------------------------------------------------
    | Sent when a scan surfaces NEW critical/high findings. Telegram needs a
    | bot token + chat id; email uses the app's configured mailer and sends to
    | the target owner. Both are optional and no-op when unset.
    */
    'alerts' => [
        'telegram_token'   => env('NEGAHBAN_TELEGRAM_BOT_TOKEN', ''),
        'telegram_chat_id' => env('NEGAHBAN_TELEGRAM_CHAT_ID', ''),
        'email_enabled'    => (bool) env('NEGAHBAN_ALERT_EMAIL', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Exposed-path wordlist (ExposedFilesScanner)
    |--------------------------------------------------------------------------
    | Sensitive paths probed with a single GET each. A 200 with believable
    | content is reported. This is the classic "AI shipped the .env" check.
    */
    'sensitive_paths' => [
        '.env'                    => ['sev' => 'critical', 'needle' => 'APP_KEY'],
        '.env.backup'             => ['sev' => 'critical', 'needle' => 'APP_KEY'],
        '.env.bak'                => ['sev' => 'critical', 'needle' => 'APP_KEY'],
        '.env.save'               => ['sev' => 'critical', 'needle' => 'APP_KEY'],
        '.env.local'              => ['sev' => 'critical', 'needle' => 'APP_KEY'],
        '.env.production'         => ['sev' => 'critical', 'needle' => 'APP_KEY'],
        '.git/config'             => ['sev' => 'high',     'needle' => '[core]'],
        '.git/HEAD'               => ['sev' => 'high',     'needle' => 'ref:'],
        '.svn/entries'            => ['sev' => 'high',     'needle' => null],
        'storage/logs/laravel.log'=> ['sev' => 'high',     'needle' => null],
        'composer.json'           => ['sev' => 'low',      'needle' => 'require'],
        'composer.lock'           => ['sev' => 'low',      'needle' => 'packages'],
        'package.json'            => ['sev' => 'low',      'needle' => 'dependencies'],
        'phpinfo.php'             => ['sev' => 'high',     'needle' => 'PHP Version'],
        'info.php'                => ['sev' => 'high',     'needle' => 'PHP Version'],
        'adminer.php'             => ['sev' => 'high',     'needle' => 'Adminer'],
        'phpmyadmin/'             => ['sev' => 'medium',   'needle' => 'phpMyAdmin'],
        '.DS_Store'               => ['sev' => 'low',      'needle' => null],
        'backup.sql'              => ['sev' => 'critical', 'needle' => null],
        'backup.zip'              => ['sev' => 'high',      'needle' => null],
        'database.sql'            => ['sev' => 'critical', 'needle' => null],
        'dump.sql'                => ['sev' => 'critical', 'needle' => null],
        '.htpasswd'               => ['sev' => 'high',      'needle' => null],
        'web.config'              => ['sev' => 'low',       'needle' => null],
        'server-status'           => ['sev' => 'medium',    'needle' => 'Apache Status'],
        'telescope/requests'      => ['sev' => 'high',      'needle' => 'Telescope'],
        '_ignition/health-check'  => ['sev' => 'medium',    'needle' => 'can_execute_commands'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Backdoor / web-shell paths (BackdoorScanner)
    |--------------------------------------------------------------------------
    | Filenames commonly dropped by attackers once a site is compromised. A
    | single GET each; a live (HTTP 200) hit means a shell may already be
    | planted. Detection only — Negahban never interacts with the shell.
    */
    'backdoor_paths' => [
        'shell.php', 'c99.php', 'c100.php', 'r57.php', 'wso.php', 'b374k.php',
        'alfa.php', 'indoxploit.php', 'mini.php', 'cmd.php', 'up.php', 'upload.php',
        'webshell.php', 'backdoor.php', 'bypass.php', 'adminer.php', 'shell.phtml',
        'x.php', '0.php', '1.php', 'wp-conflg.php', 'radio.php', 'gel4y.php',
        '404.php', 'class.api.php', 'wp-xmlrpc.php', 'fox.php', 'lock360.php',
    ],

    // Response markers that strongly suggest a web shell is responding.
    'backdoor_markers' => [
        'b374k', 'c99shell', 'r57shell', 'wso ', 'web shell', 'webshell',
        'safe_mode', 'uname -a', 'system($_', 'shell_exec($_', 'eval($_',
        'FilesMan', 'IndoXploit', 'ALFA TEaM', 'antichat', 'by orb',
    ],

    /*
    |--------------------------------------------------------------------------
    | Front-end slop markers (FrontendSlopScanner)
    |--------------------------------------------------------------------------
    */
    'slop_markers' => [
        'lorem ipsum'                        => ['sev' => 'low',    'label' => 'Placeholder "Lorem ipsum" text in production'],
        'dolor sit amet'                     => ['sev' => 'low',    'label' => 'Placeholder filler text in production'],
        'your text here'                     => ['sev' => 'low',    'label' => 'Unfilled template placeholder'],
        'todo:'                              => ['sev' => 'low',    'label' => 'TODO marker visible in page output'],
        'fixme'                              => ['sev' => 'low',    'label' => 'FIXME marker visible in page output'],
        'stack trace'                        => ['sev' => 'high',   'label' => 'Stack trace leaked to visitors'],
        'whoops, looks like something'       => ['sev' => 'high',   'label' => 'Laravel/Ignition error page exposed'],
        'syntax error, unexpected'           => ['sev' => 'high',   'label' => 'PHP syntax error leaked to page'],
        'undefined variable'                 => ['sev' => 'medium', 'label' => 'PHP notice leaked to page'],
        'sqlstate['                          => ['sev' => 'high',   'label' => 'Database error leaked to page'],
        'call to undefined'                  => ['sev' => 'high',   'label' => 'Fatal PHP error leaked to page'],
        'as an ai language model'            => ['sev' => 'medium', 'label' => 'Raw AI output shipped to production'],
        'i cannot assist with that'          => ['sev' => 'medium', 'label' => 'Raw AI refusal shipped to production'],
        'here is the'                        => ['sev' => 'info',   'label' => 'Possible raw AI preamble in content'],
    ],
];
