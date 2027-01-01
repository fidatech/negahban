<?php

namespace App\Services\Alerts;

use App\Models\Finding;
use App\Models\Scan;
use GuzzleHttp\Client;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends an alert when a completed scan surfaces NEW critical/high findings
 * (compared to the target's previous completed scan). Delivers over Telegram
 * and/or email. Both channels are config-driven and no-op cleanly when not
 * configured, so alerting never breaks a scan.
 */
class AlertService
{
    /**
     * Send a one-off test message to confirm the Telegram channel works.
     * Returns a short human-readable status string.
     */
    public function sendTest(): string
    {
        $token = (string) config('negahban.alerts.telegram_token');
        $chat  = (string) config('negahban.alerts.telegram_chat_id');
        if ($token === '' || $chat === '') {
            return 'Telegram is not configured (token or chat id missing).';
        }

        try {
            $res = (new Client(['timeout' => 10, 'http_errors' => false]))->post(
                "https://api.telegram.org/bot{$token}/sendMessage",
                ['form_params' => [
                    'chat_id' => $chat,
                    'text'    => "✅ Negahban test alert\nYour alerts are wired up correctly. Real alerts fire on new critical/high findings.",
                ]]
            );
            $body = json_decode((string) $res->getBody(), true);
            if (($body['ok'] ?? false) === true) {
                return 'Telegram test message sent successfully.';
            }

            return 'Telegram rejected the message: '.($body['description'] ?? 'unknown error').' (check the chat id — you must message the bot first).';
        } catch (Throwable $e) {
            return 'Telegram request failed: '.$e->getMessage();
        }
    }

    /** Inspect a freshly completed scan and alert if warranted. */
    public function handleCompletedScan(Scan $scan): void
    {
        try {
            if ($scan->status !== 'completed') {
                return;
            }

            $current = Finding::where('scan_id', $scan->id)
                ->whereIn('severity', ['critical', 'high'])
                ->get();

            if ($current->isEmpty()) {
                return;
            }

            // Fingerprints from the previous completed scan, to flag only NEW.
            $previous = $scan->target->scans()
                ->where('status', 'completed')
                ->where('id', '<', $scan->id)
                ->latest()
                ->first();

            $priorPrints = $previous
                ? Finding::where('scan_id', $previous->id)->pluck('fingerprint')->flip()
                : collect();

            $new = $previous
                ? $current->reject(fn (Finding $f) => $priorPrints->has($f->fingerprint))
                : $current;

            if ($new->isEmpty()) {
                return;
            }

            $this->dispatch($scan, $new);
        } catch (Throwable $e) {
            // Alerting must never sink a scan.
            Log::warning('negahban.alert_failed', ['scan_id' => $scan->id, 'error' => $e->getMessage()]);
        }
    }

    private function dispatch(Scan $scan, $findings): void
    {
        $host  = $scan->target->host();
        $crit  = $findings->where('severity', 'critical')->count();
        $high  = $findings->where('severity', 'high')->count();
        $url   = rtrim((string) config('app.url'), '/').'/scans/'.$scan->id;

        $lines = ["🛡 Negahban alert — {$host}"];
        $lines[] = "{$crit} new critical, {$high} new high (grade {$scan->grade}, {$scan->score}/100)";
        foreach ($findings->take(8) as $f) {
            $lines[] = '• ['.strtoupper($f->severity).'] '.$f->title;
        }
        if ($findings->count() > 8) {
            $lines[] = '…and '.($findings->count() - 8).' more';
        }
        $lines[] = $url;
        $text = implode("\n", $lines);

        $this->sendTelegram($text);
        $this->sendEmail($scan, $text);
    }

    private function sendTelegram(string $text): void
    {
        $token = (string) config('negahban.alerts.telegram_token');
        $chat  = (string) config('negahban.alerts.telegram_chat_id');
        if ($token === '' || $chat === '') {
            return;
        }

        try {
            (new Client(['timeout' => 10]))->post(
                "https://api.telegram.org/bot{$token}/sendMessage",
                ['form_params' => ['chat_id' => $chat, 'text' => $text, 'disable_web_page_preview' => true]]
            );
        } catch (Throwable $e) {
            Log::warning('negahban.telegram_failed', ['error' => $e->getMessage()]);
        }
    }

    private function sendEmail(Scan $scan, string $text): void
    {
        if (! config('negahban.alerts.email_enabled')) {
            return;
        }
        $to = $scan->target->user?->email;
        if (! $to) {
            return;
        }

        try {
            Mail::raw($text, function ($m) use ($to, $scan) {
                $m->to($to)->subject('Negahban alert: new findings on '.$scan->target->host());
            });
        } catch (Throwable $e) {
            Log::warning('negahban.email_failed', ['error' => $e->getMessage()]);
        }
    }
}
