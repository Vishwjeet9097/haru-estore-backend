<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\EmailLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Hostinger Support Mailbox (support@vishuestore.com) — Admin Only.
 *
 * Uses a lightweight zero-dependency pure-PHP IMAP-over-SSL client so it works on
 * Hostinger shared hosting & local dev even when the PHP `imap` extension is disabled.
 * Credentials are read strictly from backend `.env` (config('haru.support_mail')).
 */
class AdminInboxController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = max(5, min(50, (int) $request->query('limit', 25)));
        $cfg = $this->mailConfig();

        if ($cfg['username'] === '' || $cfg['password'] === '') {
            return response()->json([
                'error' => 'Support mailbox credentials are not configured in backend .env (SUPPORT_MAIL_USERNAME / SUPPORT_MAIL_PASSWORD).',
                'messages' => [],
                'configured' => false,
            ], 200);
        }

        try {
            $result = $this->imapListInbox($cfg, $limit);

            return response()->json([
                'configured' => true,
                'mailbox' => $cfg['username'],
                'total' => $result['total'],
                'messages' => $result['messages'],
            ]);
        } catch (\Throwable $e) {
            Log::warning('Support IMAP inbox fetch failed', ['error' => $e->getMessage()]);

            return response()->json([
                'configured' => true,
                'mailbox' => $cfg['username'],
                'error' => $e->getMessage(),
                'messages' => [],
            ], 502);
        }
    }

    public function show(int $uid): JsonResponse
    {
        $cfg = $this->mailConfig();
        if ($cfg['username'] === '' || $cfg['password'] === '') {
            return response()->json(['error' => 'Support mailbox credentials are not configured.'], 422);
        }

        try {
            $message = $this->imapFetchMessage($cfg, $uid);
            if (! $message) {
                return response()->json(['error' => 'Message not found.'], 404);
            }

            return response()->json(['message' => $message]);
        } catch (\Throwable $e) {
            Log::warning('Support IMAP message fetch failed', ['uid' => $uid, 'error' => $e->getMessage()]);

            return response()->json(['error' => $e->getMessage()], 502);
        }
    }

    public function send(Request $request): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'email', 'max:160'],
            'cc' => ['nullable', 'email', 'max:160'],
            'subject' => ['required', 'string', 'min:1', 'max:240'],
            'body' => ['required', 'string', 'min:1', 'max:10000'],
            'inReplyTo' => ['nullable', 'string', 'max:255'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'max:10240', 'mimes:pdf,png,jpg,jpeg,webp,zip,txt,csv,doc,docx'],
        ]);

        $cfg = $this->mailConfig();
        if ($cfg['username'] === '' || $cfg['password'] === '') {
            return response()->json(['error' => 'Support mailbox credentials are not configured in backend .env.'], 422);
        }

        $to = strtolower(trim($data['to']));
        $cc = ! empty($data['cc']) ? strtolower(trim($data['cc'])) : '';
        $subject = trim($data['subject']);
        $bodyText = trim($data['body']);
        $inReplyTo = trim((string) ($data['inReplyTo'] ?? ''));
        $uploadedFiles = $request->file('attachments', []);
        if (! is_array($uploadedFiles)) {
            $uploadedFiles = $uploadedFiles ? [$uploadedFiles] : [];
        }

        try {
            // Configure a temporary SMTP mailer bound to support@vishuestore.com
            Config::set('mail.mailers.support_smtp', [
                'transport' => 'smtp',
                'host' => $cfg['smtp_host'],
                'port' => $cfg['smtp_port'],
                'encryption' => $cfg['smtp_encryption'] ?: null,
                'username' => $cfg['username'],
                'password' => $cfg['password'],
                'timeout' => 20,
            ]);

            Mail::mailer('support_smtp')->send(
                'emails.support-reply',
                [
                    'subjectLine' => $subject,
                    'badgeText' => $inReplyTo !== '' ? 'Support Reply' : 'Vishu eStore Support',
                    'bodyText' => $bodyText,
                    'attachmentCount' => count($uploadedFiles),
                ],
                function ($mail) use ($cfg, $to, $cc, $subject, $inReplyTo, $uploadedFiles) {
                    $mail->from($cfg['username'], 'Vishu eStore Support')
                        ->replyTo($cfg['username'], 'Vishu eStore Support')
                        ->to($to)
                        ->subject($subject);

                    if ($cc !== '') {
                        $mail->cc($cc);
                    }

                    if ($inReplyTo !== '') {
                        $headers = $mail->getHeaders();
                        $cleanRef = preg_replace('/[\r\n]+/', '', $inReplyTo) ?: '';
                        if ($cleanRef !== '') {
                            $headers->addTextHeader('In-Reply-To', $cleanRef);
                            $headers->addTextHeader('References', $cleanRef);
                        }
                    }

                    foreach ($uploadedFiles as $file) {
                        if ($file && $file->isValid()) {
                            $mail->attach($file->getRealPath(), [
                                'as' => $file->getClientOriginalName(),
                                'mime' => $file->getMimeType() ?: 'application/octet-stream',
                            ]);
                        }
                    }
                }
            );

            $attachNote = count($uploadedFiles) > 0
                ? ' [' . count($uploadedFiles) . ' attachment' . (count($uploadedFiles) === 1 ? '' : 's') . ']'
                : '';

            EmailLog::create([
                'external_id' => 'eml-' . time() . '-' . substr(bin2hex(random_bytes(2)), 0, 4),
                'to' => $to,
                'subject' => $subject . $attachNote,
                'category' => $inReplyTo !== '' ? 'Support Reply' : 'Support Sent',
                'body_preview' => mb_substr($bodyText, 0, 180),
                'sent_at_label' => now('Asia/Kolkata')->format('d M, H:i'),
            ]);

            ActivityLog::record('Support', ($inReplyTo !== '' ? 'Replied to' : 'Sent email to') . " {$to}: {$subject}{$attachNote}");

            return response()->json([
                'ok' => true,
                'message' => "Email sent from {$cfg['username']} to {$to}{$attachNote}.",
            ]);
        } catch (\Throwable $e) {
            Log::warning('Support SMTP send failed', ['to' => $to, 'error' => $e->getMessage()]);

            return response()->json([
                'error' => 'Could not send email via Hostinger SMTP. Please verify credentials and try again.',
            ], 502);
        }
    }

    /**
     * @return array{imap_host:string,imap_port:int,imap_encryption:string,smtp_host:string,smtp_port:int,smtp_encryption:string,username:string,password:string}
     */
    private function mailConfig(): array
    {
        $raw = (array) config('haru.support_mail', []);

        return [
            'imap_host' => trim((string) ($raw['imap_host'] ?? 'imap.hostinger.com')),
            'imap_port' => (int) ($raw['imap_port'] ?? 993),
            'imap_encryption' => strtolower(trim((string) ($raw['imap_encryption'] ?? 'ssl'))),
            'smtp_host' => trim((string) ($raw['smtp_host'] ?? 'smtp.hostinger.com')),
            'smtp_port' => (int) ($raw['smtp_port'] ?? 465),
            'smtp_encryption' => strtolower(trim((string) ($raw['smtp_encryption'] ?? 'ssl'))),
            'username' => trim((string) ($raw['username'] ?? '')),
            'password' => (string) ($raw['password'] ?? ''),
        ];
    }

    /**
     * @return resource
     */
    private function imapConnect(array $cfg)
    {
        $transport = $cfg['imap_encryption'] === 'ssl' ? 'ssl://' : '';
        $errno = 0;
        $errstr = '';
        $fp = @fsockopen($transport . $cfg['imap_host'], $cfg['imap_port'], $errno, $errstr, 12);
        if (! $fp) {
            throw new \RuntimeException("Could not connect to IMAP server ({$cfg['imap_host']}:{$cfg['imap_port']}): {$errstr}");
        }
        stream_set_timeout($fp, 12);

        // Greeting line
        $greeting = fgets($fp, 4096);
        if (! is_string($greeting) || ! str_starts_with($greeting, '* OK')) {
            fclose($fp);
            throw new \RuntimeException('IMAP server rejected connection.');
        }

        // LOGIN with quoted escaping
        $loginRes = $this->imapCommand(
            $fp,
            'A1',
            'LOGIN ' . $this->imapQuote($cfg['username']) . ' ' . $this->imapQuote($cfg['password'])
        );
        if (! $this->imapOk($loginRes['status'])) {
            fclose($fp);
            throw new \RuntimeException('Hostinger IMAP login failed. Check support@vishuestore.com password.');
        }

        return $fp;
    }

    private function imapQuote(string $str): string
    {
        return '"' . addcslashes($str, "\\\"") . '"';
    }

    /**
     * @param resource $fp
     * @return array{lines:string[],status:string}
     */
    private function imapCommand($fp, string $tag, string $command): array
    {
        fwrite($fp, "{$tag} {$command}\r\n");
        $lines = [];
        $status = '';

        while (! feof($fp)) {
            $line = fgets($fp, 16384);
            if ($line === false) {
                break;
            }
            $trimmed = rtrim($line, "\r\n");
            if (str_starts_with($trimmed, "{$tag} ")) {
                $status = $trimmed;
                break;
            }
            $lines[] = $trimmed;
        }

        return ['lines' => $lines, 'status' => $status];
    }

    private function imapOk(string $statusLine): bool
    {
        return (bool) preg_match('/^\S+\s+OK\b/i', $statusLine);
    }

    /**
     * @return array{total:int,messages:array<int,array<string,mixed>>}
     */
    private function imapListInbox(array $cfg, int $limit): array
    {
        $fp = $this->imapConnect($cfg);

        try {
            $select = $this->imapCommand($fp, 'A2', 'SELECT INBOX');
            if (! $this->imapOk($select['status'])) {
                throw new \RuntimeException('Could not open INBOX folder.');
            }

            $total = 0;
            foreach ($select['lines'] as $line) {
                if (preg_match('/^\*\s+(\d+)\s+EXISTS$/i', $line, $m)) {
                    $total = (int) $m[1];
                }
            }

            if ($total === 0) {
                $this->imapCommand($fp, 'A9', 'LOGOUT');
                fclose($fp);

                return ['total' => 0, 'messages' => []];
            }

            $start = max(1, $total - $limit + 1);
            $fetch = $this->imapCommand(
                $fp,
                'A3',
                "FETCH {$start}:{$total} (UID FLAGS BODY.PEEK[HEADER.FIELDS (FROM REPLY-TO SUBJECT DATE MESSAGE-ID)])"
            );

            $messages = $this->parseHeaderBlocks($fetch['lines']);
            usort($messages, static fn (array $a, array $b) => ($b['uid'] ?? 0) <=> ($a['uid'] ?? 0));

            $this->imapCommand($fp, 'A9', 'LOGOUT');
            fclose($fp);

            return ['total' => $total, 'messages' => $messages];
        } catch (\Throwable $e) {
            @fclose($fp);
            throw $e;
        }
    }

    /**
     * @param string[] $lines
     * @return array<int,array<string,mixed>>
     */
    private function parseHeaderBlocks(array $lines): array
    {
        $messages = [];
        $current = null;
        $headerLines = [];

        $flush = function () use (&$current, &$headerLines, &$messages): void {
            if (! $current || empty($current['uid'])) {
                $current = null;
                $headerLines = [];

                return;
            }
            $headers = $this->parseHeaders(implode("\n", $headerLines));
            $fromRaw = $this->decodeMimeHeader((string) ($headers['from'] ?? ''));
            $fromEmail = $fromRaw;
            $fromName = $fromRaw;
            if (preg_match('/^(.*?)<([^>]+)>/', $fromRaw, $m)) {
                $fromName = trim($m[1], " \"'") ?: trim($m[2]);
                $fromEmail = trim($m[2]);
            }

            $replyToRaw = $this->decodeMimeHeader((string) ($headers['reply-to'] ?? ''));
            $replyToEmail = $fromEmail;
            $replyToName = $fromName;
            if ($replyToRaw !== '') {
                if (preg_match('/^(.*?)<([^>]+)>/', $replyToRaw, $rm)) {
                    $replyToName = trim($rm[1], " \"'") ?: trim($rm[2]);
                    $replyToEmail = trim($rm[2]);
                } elseif (filter_var(trim($replyToRaw), FILTER_VALIDATE_EMAIL)) {
                    $replyToEmail = trim($replyToRaw);
                    $replyToName = trim($replyToRaw);
                }
            }

            $messages[] = [
                'uid' => (int) $current['uid'],
                'fromName' => $fromName,
                'fromEmail' => $fromEmail,
                'replyToName' => $replyToName,
                'replyToEmail' => $replyToEmail,
                'subject' => $this->decodeMimeHeader((string) ($headers['subject'] ?? '(No subject)')),
                'date' => (string) ($headers['date'] ?? ''),
                'messageId' => trim((string) ($headers['message-id'] ?? '')),
                'seen' => (bool) ($current['seen'] ?? false),
            ];
            $current = null;
            $headerLines = [];
        };

        foreach ($lines as $line) {
            if (preg_match('/^\*\s+\d+\s+FETCH\s+\((.*)$/i', $line, $m)) {
                $flush();
                $meta = $m[1];
                $uid = 0;
                if (preg_match('/UID\s+(\d+)/i', $meta, $um)) {
                    $uid = (int) $um[1];
                }
                $seen = (bool) preg_match('/\\\\Seen\b/i', $meta);
                $current = ['uid' => $uid, 'seen' => $seen];
                $headerLines = [];
                continue;
            }
            if ($current !== null) {
                if ($line === ')') {
                    $flush();
                } else {
                    $headerLines[] = $line;
                }
            }
        }
        $flush();

        return $messages;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function imapFetchMessage(array $cfg, int $uid): ?array
    {
        $fp = $this->imapConnect($cfg);

        try {
            $select = $this->imapCommand($fp, 'A2', 'SELECT INBOX');
            if (! $this->imapOk($select['status'])) {
                throw new \RuntimeException('Could not open INBOX folder.');
            }

            $fetch = $this->imapCommand($fp, 'A3', "UID FETCH {$uid} (FLAGS BODY.PEEK[])");
            $raw = implode("\n", $fetch['lines']);

            // Remove leading "* N FETCH (...) {\d+}\n" and trailing ")"
            $raw = preg_replace('/^\*\s+\d+\s+FETCH\s+\([^\n]*\n/i', '', $raw) ?? $raw;
            $raw = preg_replace('/\n\)\s*$/', '', $raw) ?? $raw;

            $this->imapCommand($fp, 'A9', 'LOGOUT');
            fclose($fp);

            if (trim($raw) === '') {
                return null;
            }

            $parts = preg_split("/\r?\n\r?\n/", $raw, 2);
            $headers = $this->parseHeaders($parts[0] ?? '');
            $bodyRaw = $parts[1] ?? '';

            $fromRaw = $this->decodeMimeHeader((string) ($headers['from'] ?? ''));
            $fromEmail = $fromRaw;
            $fromName = $fromRaw;
            if (preg_match('/^(.*?)<([^>]+)>/', $fromRaw, $m)) {
                $fromName = trim($m[1], " \"'") ?: trim($m[2]);
                $fromEmail = trim($m[2]);
            }

            $bodyText = $this->extractReadableBody($headers, $bodyRaw);

            // Extract Reply-To header first, then fallback to "Email: customer@..." inside Contact Us body
            $replyToRaw = $this->decodeMimeHeader((string) ($headers['reply-to'] ?? ''));
            $replyToEmail = $fromEmail;
            $replyToName = $fromName;
            if ($replyToRaw !== '') {
                if (preg_match('/^(.*?)<([^>]+)>/', $replyToRaw, $rm)) {
                    $replyToName = trim($rm[1], " \"'") ?: trim($rm[2]);
                    $replyToEmail = trim($rm[2]);
                } elseif (filter_var(trim($replyToRaw), FILTER_VALIDATE_EMAIL)) {
                    $replyToEmail = trim($replyToRaw);
                    $replyToName = trim($replyToRaw);
                }
            } elseif (preg_match('/^Email:\s*([^\s\r\n]+@[^\s\r\n]+)/im', $bodyText, $em)) {
                $candidate = trim($em[1]);
                if (filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                    $replyToEmail = $candidate;
                    if (preg_match('/^Name:\s*(.+)$/im', $bodyText, $nm)) {
                        $replyToName = trim($nm[1]);
                    }
                }
            }

            return [
                'uid' => $uid,
                'fromName' => $fromName,
                'fromEmail' => $fromEmail,
                'replyToName' => $replyToName,
                'replyToEmail' => $replyToEmail,
                'subject' => $this->decodeMimeHeader((string) ($headers['subject'] ?? '(No subject)')),
                'date' => (string) ($headers['date'] ?? ''),
                'messageId' => trim((string) ($headers['message-id'] ?? '')),
                'body' => mb_substr($bodyText, 0, 20000),
            ];
        } catch (\Throwable $e) {
            @fclose($fp);
            throw $e;
        }
    }

    /**
     * @return array<string,string>
     */
    private function parseHeaders(string $raw): array
    {
        $unfolded = preg_replace("/\r?\n[ \t]+/", ' ', $raw) ?? $raw;
        $headers = [];
        foreach (preg_split("/\r?\n/", $unfolded) ?: [] as $line) {
            $pos = strpos($line, ':');
            if ($pos === false) {
                continue;
            }
            $key = strtolower(trim(substr($line, 0, $pos)));
            $val = trim(substr($line, $pos + 1));
            $headers[$key] = $val;
        }

        return $headers;
    }

    private function decodeMimeHeader(string $value): string
    {
        if (function_exists('iconv_mime_decode')) {
            $decoded = @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            if (is_string($decoded) && $decoded !== '') {
                return $decoded;
            }
        }

        return $value;
    }

    /**
     * @param array<string,string> $headers
     */
    private function extractReadableBody(array $headers, string $bodyRaw): string
    {
        $contentType = strtolower($headers['content-type'] ?? '');
        $encoding = strtolower($headers['content-transfer-encoding'] ?? '');

        if (preg_match('/boundary=["\']?([^"\';\s]+)["\']?/i', $headers['content-type'] ?? '', $bm)) {
            $boundary = '--' . $bm[1];
            $chunks = explode($boundary, $bodyRaw);
            $plainFallback = '';
            $htmlFallback = '';
            foreach ($chunks as $chunk) {
                if (trim($chunk) === '' || trim($chunk) === '--') {
                    continue;
                }
                $sub = preg_split("/\r?\n\r?\n/", ltrim($chunk), 2);
                if (count($sub) < 2) {
                    continue;
                }
                $subHeaders = $this->parseHeaders($sub[0]);
                $subType = strtolower($subHeaders['content-type'] ?? '');
                $subEnc = strtolower($subHeaders['content-transfer-encoding'] ?? '');
                $decoded = $this->decodeTransferEncoding($sub[1], $subEnc);
                if (str_contains($subType, 'text/plain')) {
                    $plainFallback .= trim($decoded) . "\n";
                } elseif (str_contains($subType, 'text/html') && $htmlFallback === '') {
                    $htmlFallback = trim(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $decoded) ?? $decoded));
                }
            }
            if (trim($plainFallback) !== '') {
                return trim($plainFallback);
            }
            if (trim($htmlFallback) !== '') {
                return trim(html_entity_decode($htmlFallback, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            }
        }

        $decoded = $this->decodeTransferEncoding($bodyRaw, $encoding);
        if (str_contains($contentType, 'text/html')) {
            return trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $decoded) ?? $decoded), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return trim($decoded);
    }

    private function decodeTransferEncoding(string $body, string $encoding): string
    {
        if (str_contains($encoding, 'base64')) {
            $decoded = base64_decode(preg_replace('/\s+/', '', $body) ?? '', true);
            return $decoded !== false ? $decoded : $body;
        }
        if (str_contains($encoding, 'quoted-printable')) {
            return quoted_printable_decode($body);
        }

        return $body;
    }
}
