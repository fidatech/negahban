<?php

namespace App\Services\Scanner\Modules;

use App\Services\Scanner\Contracts\ScannerModule;
use App\Services\Scanner\Support\FindingData;
use App\Services\Scanner\Support\ScanContext;
use App\Services\Scanner\Support\Severity;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Pool;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\ResponseInterface;

/**
 * Probes common directories for enabled auto-indexing ("Index of /"), which
 * leaks every file in the folder — backups, uploads, source. One GET per
 * directory; reports only pages that actually render a listing.
 */
class DirectoryListingScanner implements ScannerModule
{
    private array $dirs = [
        'uploads/', 'upload/', 'files/', 'assets/', 'images/', 'img/', 'media/',
        'backup/', 'backups/', 'old/', 'tmp/', 'temp/', 'logs/', 'data/',
        'storage/', 'public/', 'download/', 'downloads/', 'includes/', 'vendor/',
    ];

    public function slug(): string
    {
        return 'dir_listing';
    }

    public function supports(ScanContext $context): bool
    {
        return str_starts_with($context->url(), 'http');
    }

    public function run(ScanContext $context): array
    {
        $base = rtrim($context->url(), '/').'/';
        $client = new Client([
            'timeout'         => config('negahban.http_timeout', 15),
            'http_errors'     => false,
            'allow_redirects' => false,
            'headers'         => ['User-Agent' => 'Negahban/1.0 (+security-audit; authorized)'],
        ]);

        $findings = [];
        $requests = function () use ($base) {
            foreach ($this->dirs as $d) {
                yield $d => new Request('GET', $base.$d);
            }
        };

        $pool = new Pool($client, $requests(), [
            'concurrency' => 8,
            'fulfilled'   => function (ResponseInterface $res, $dir) use (&$findings, $base) {
                if ($res->getStatusCode() !== 200) {
                    return;
                }
                $body = (string) $res->getBody()->read(4096);
                $isListing = stripos($body, 'Index of /') !== false
                    || stripos($body, '<title>Index of') !== false
                    || (stripos($body, 'Parent Directory') !== false && stripos($body, '[DIR]') !== false);

                if ($isListing) {
                    $findings[] = new FindingData(
                        module: $this->slug(), severity: Severity::Medium,
                        title: "Directory listing enabled: /{$dir}",
                        description: 'This folder renders an index of its files, exposing everything inside it to anyone.',
                        evidence: 'GET '.$base.$dir.' → 200 (directory index)',
                        remediation: 'Disable auto-indexing (nginx: autoindex off; Apache: Options -Indexes) and drop an empty index.html into folders that should stay private.',
                        location: $base.$dir, reference: 'CWE-548',
                    );
                }
            },
            'rejected' => fn () => null,
        ]);
        $pool->promise()->wait();

        return $findings;
    }
}
