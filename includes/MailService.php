<?php

declare(strict_types=1);

final class MailService
{
    private array $cfg;

    public function __construct(array $overrides = [])
    {
        $siteName = (string) setting('site_name', 'SMM Panel');
        $this->cfg = array_merge([
            'host'       => (string) setting('mail_host', ''),
            'port'       => (int) (setting('mail_port', '587') ?: 587),
            'username'   => (string) setting('mail_username', ''),
            'password'   => (string) setting('mail_password', ''),
            'encryption' => (string) setting('mail_encryption', 'tls'),
            'from'       => (string) setting('mail_from', ''),
            'from_name'  => $siteName,
            'debug'      => (int) (setting('mail_debug', '0') ?: 0),
        ], $overrides);
    }

    public function configured(): bool
    {
        return $this->cfg['host'] !== '';
    }

    public function send(string $to, string $subject, string $html, ?string $text = null): bool
    {
        if (!$this->configured()) {
            error_log('MailService: SMTP host belum dikonfigurasi.');
            return false;
        }

        $from = $this->cfg['from'] !== '' ? $this->cfg['from'] : $this->cfg['username'];

        $socket = $this->connect();
        if ($socket === null) {
            return false;
        }

        $ok = true;
        $ok = $this->command($socket, 'EHLO ' . ($this->cfg['host'])) && $ok;

        if ($this->cfg['encryption'] === 'tls') {
            $ok = $this->command($socket, 'STARTTLS') && $ok;
            $crypto = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($crypto === false) {
                error_log('MailService: TLS handshake gagal.');
                fclose($socket);
                return false;
            }
            $ok = $this->command($socket, 'EHLO ' . ($this->cfg['host'])) && $ok;
        }

        if ($this->cfg['username'] !== '') {
            $this->writeAll($socket, 'AUTH LOGIN' . "\r\n");
            $this->readResponse($socket);
            $this->writeAll($socket, base64_encode($this->cfg['username']) . "\r\n");
            $this->readResponse($socket);
            $this->writeAll($socket, base64_encode($this->cfg['password']) . "\r\n");
            $authResp = $this->readResponse($socket);
            if ($this->cfg['debug']) {
                error_log('MailService SMTP AUTH: ' . $authResp);
            }
            if (!str_starts_with($authResp, '235') && !str_starts_with($authResp, '334')) {
                $ok = false;
            }
        }

        $ok = $this->command($socket, 'MAIL FROM:<' . $from . '>') && $ok;
        $ok = $this->command($socket, 'RCPT TO:<' . $to . '>') && $ok;

        if ($ok && $this->command($socket, 'DATA', '354')) {
            $message = $this->buildMessage($to, $from, $subject, $html, $text);
            $ok = $this->writeAll($socket, $message . "\r\n.\r\n") && $this->command($socket, 'QUIT');
        } else {
            $ok = false;
        }

        fclose($socket);
        return $ok;
    }

    /**
     * @return resource|null
     */
    private function connect()
    {
        $host = $this->cfg['host'];
        if ($this->cfg['encryption'] === 'ssl') {
            $host = 'ssl://' . $host;
        }
        $errno = 0;
        $errstr = '';
        $socket = @stream_socket_client(
            $host . ':' . $this->cfg['port'],
            $errno,
            $errstr,
            15,
            STREAM_CLIENT_CONNECT,
            stream_context_create(['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]])
        );
        if ($socket === false) {
            error_log("MailService: koneksi gagal ($errno) $errstr");
            return null;
        }
        stream_set_timeout($socket, 15);
        $this->readResponse($socket);
        return $socket;
    }

    /**
     * @param resource $socket
     */
    private function command($socket, string $cmd, string $expect = '250'): bool
    {
        $this->writeAll($socket, $cmd . "\r\n");
        $resp = $this->readResponse($socket);
        if ($this->cfg['debug']) {
            error_log("MailService SMTP: C: $cmd | S: $resp");
        }
        return str_starts_with($resp, $expect);
    }

    /**
     * @param resource $socket
     */
    private function readResponse($socket): string
    {
        $resp = '';
        while (($line = fgets($socket)) !== false) {
            $resp .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return trim($resp);
    }

    /**
     * @param resource $socket
     */
    private function writeAll($socket, string $data): bool
    {
        $len = strlen($data);
        $written = 0;
        while ($written < $len) {
            $n = fwrite($socket, substr($data, $written));
            if ($n === false || $n === 0) {
                return false;
            }
            $written += $n;
        }
        return true;
    }

    private function buildMessage(string $to, string $from, string $subject, string $html, ?string $text): string
    {
        $boundary = 'b_' . bin2hex(random_bytes(8));
        $fromName = $this->cfg['from_name'] !== '' ? $this->cfg['from_name'] . ' <' . $from . '>' : $from;
        $text = $text ?? trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html))) ?? '');

        return "From: " . $this->encodeHeader($fromName) . "\r\n"
            . "To: " . $this->encodeHeader($to) . "\r\n"
            . "Subject: " . $this->encodeHeader($subject) . "\r\n"
            . "Date: " . date('r') . "\r\n"
            . "MIME-Version: 1.0\r\n"
            . "Content-Type: multipart/alternative; boundary=\"" . $boundary . "\"\r\n"
            . "Message-ID: <" . bin2hex(random_bytes(16)) . "@" . ($this->cfg['host'] ?: 'localhost') . ">\r\n"
            . "\r\n"
            . "--" . $boundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "\r\n"
            . $this->base64Lines($text) . "\r\n"
            . "--" . $boundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . "\r\n"
            . $this->base64Lines($html) . "\r\n"
            . "--" . $boundary . "--\r\n";
    }

    private function base64Lines(string $data): string
    {
        return rtrim(chunk_split(base64_encode($data), 76, "\r\n"));
    }

    private function encodeHeader(string $value): string
    {
        if (preg_match('/[^\x20-\x7e]/', $value)) {
            return '=?UTF-8?B?' . base64_encode($value) . '?=';
        }
        return $value;
    }
}
