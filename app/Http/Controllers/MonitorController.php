<?php

namespace App\Http\Controllers;

use App\Models\Target;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Live "monitors" view: for each of the user's sites, how many days until its
 * TLS certificate expires and whether it's currently responding. Results are
 * cached briefly so the page stays snappy and doesn't hammer the sites.
 */
class MonitorController extends Controller
{
    public function index(Request $request)
    {
        $targets = Target::where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(function (Target $t) {
                $monitor = Cache::remember(
                    'monitor:'.$t->id,
                    now()->addMinutes(5),
                    fn () => $this->check($t)
                );
                $t->setAttribute('monitor', $monitor);

                return $t;
            });

        return view('monitors.index', compact('targets'));
    }

    private function check(Target $t): array
    {
        return [
            'http' => $this->httpStatus($t->url),
            'cert' => $this->certExpiry($t),
            'at'   => now()->toDateTimeString(),
        ];
    }

    /** HEAD (falling back to GET) for the live HTTP status + latency. */
    private function httpStatus(string $url): array
    {
        $client = new Client([
            'timeout'         => 10,
            'http_errors'     => false,
            'allow_redirects' => true,
            'headers'         => ['User-Agent' => 'Negahban/1.0 (+monitor)'],
        ]);

        $start = microtime(true);
        try {
            $res = $client->head($url);
            $code = $res->getStatusCode();
            if ($code === 405) { // some servers reject HEAD
                $res = $client->get($url);
                $code = $res->getStatusCode();
            }

            return [
                'ok'      => $code < 400,
                'code'    => $code,
                'ms'      => (int) round((microtime(true) - $start) * 1000),
            ];
        } catch (GuzzleException $e) {
            return ['ok' => false, 'code' => null, 'ms' => null, 'error' => class_basename($e)];
        }
    }

    /** Days until the TLS certificate expires (null for non-HTTPS / failure). */
    private function certExpiry(Target $t): array
    {
        if (! str_starts_with($t->url, 'https://')) {
            return ['days' => null, 'note' => 'not HTTPS'];
        }

        $host = $t->host();
        $ctx = stream_context_create(['ssl' => [
            'capture_peer_cert' => true,
            'verify_peer'       => false,
            'verify_peer_name'  => false,
            'SNI_enabled'       => true,
            'peer_name'         => $host,
        ]]);

        $client = @stream_socket_client(
            'ssl://'.$host.':443',
            $errno, $errstr, 8,
            STREAM_CLIENT_CONNECT, $ctx
        );

        if (! $client) {
            return ['days' => null, 'note' => 'no TLS'];
        }

        $params = stream_context_get_params($client);
        fclose($client);
        $cert = $params['options']['ssl']['peer_certificate'] ?? null;
        if (! $cert) {
            return ['days' => null, 'note' => 'no cert'];
        }

        $parsed = openssl_x509_parse($cert);
        $expires = $parsed['validTo_time_t'] ?? null;
        if (! $expires) {
            return ['days' => null, 'note' => 'unreadable'];
        }

        $days = (int) floor(($expires - time()) / 86400);

        return [
            'days'   => $days,
            'expiry' => date('Y-m-d', $expires),
            'issuer' => $parsed['issuer']['O'] ?? ($parsed['issuer']['CN'] ?? null),
        ];
    }
}
