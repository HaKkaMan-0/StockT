<?php
// 最小 WebSocket 用戶端（RFC 6455），給 worker.php 接富果即時推送用。不需要任何套件。
// 支援 ws:// 與 wss://、握手驗證、遮罩送出、分段訊息、ping/pong、close。

declare(strict_types=1);

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    http_response_code(404);
    exit;
}

class WsClient
{
    /** @var resource|null */
    private $sock = null;
    private string $buf = '';
    private string $fragments = '';
    private ?int $fragOpcode = null;
    public int $lastRecv = 0;

    /** $caFile：Windows 上 PHP 的 openssl 找不到系統憑證時要指定（審查 S3） */
    public function __construct(private string $url, private int $timeout = 10, private ?string $caFile = null)
    {
    }

    public function connect(): void
    {
        $u = parse_url($this->url);
        if (!$u || !isset($u['host'], $u['scheme']) || !in_array($u['scheme'], ['ws', 'wss'], true)) {
            throw new RuntimeException("WebSocket 網址不對：{$this->url}");
        }
        $tls = $u['scheme'] === 'wss';
        $host = $u['host'];
        $port = $u['port'] ?? ($tls ? 443 : 80);
        $path = ($u['path'] ?? '/') . (isset($u['query']) ? '?' . $u['query'] : '');
        $ssl = ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true, 'peer_name' => $host];
        if ($this->caFile) {
            $ssl['cafile'] = $this->caFile;
        }
        $ctx = stream_context_create(['ssl' => $ssl]);
        $sock = @stream_socket_client(($tls ? 'tls' : 'tcp') . "://$host:$port", $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            throw new RuntimeException("WebSocket 連不上 {$host}:{$port}：{$errstr} ({$errno})");
        }
        stream_set_timeout($sock, $this->timeout);

        $key = base64_encode(random_bytes(16));
        $hostHeader = $host . (isset($u['port']) ? ':' . $u['port'] : '');
        fwrite($sock, "GET $path HTTP/1.1\r\nHost: $hostHeader\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . "Sec-WebSocket-Key: $key\r\nSec-WebSocket-Version: 13\r\nUser-Agent: stockt-worker\r\n\r\n");

        $resp = '';
        while (!str_contains($resp, "\r\n\r\n")) {
            $chunk = fread($sock, 1024);
            if ($chunk === '' || $chunk === false) {
                $meta = stream_get_meta_data($sock);
                fclose($sock);
                throw new RuntimeException('WebSocket 握手沒有回應' . ($meta['timed_out'] ? '（逾時）' : ''));
            }
            $resp .= $chunk;
        }
        [$head, $rest] = explode("\r\n\r\n", $resp, 2);
        if (!preg_match('#^HTTP/1\.1 101#', $head)) {
            fclose($sock);
            throw new RuntimeException('WebSocket 握手失敗：' . strtok($head, "\r\n"));
        }
        $accept = base64_encode(sha1($key . '258EAFA5-E914-47DA-95CA-C5AB0DC85B11', true));
        if (!preg_match('/^Sec-WebSocket-Accept:\s*(\S+)/mi', $head, $m) || trim($m[1]) !== $accept) {
            fclose($sock);
            throw new RuntimeException('WebSocket 握手驗證失敗');
        }
        stream_set_blocking($sock, false);
        $this->sock = $sock;
        $this->buf = $rest;
        $this->lastRecv = time();
    }

    public function isOpen(): bool
    {
        return $this->sock !== null && !feof($this->sock);
    }

    /** @return resource|null 給 stream_select 用 */
    public function socket()
    {
        return $this->sock;
    }

    public function send(string $text, int $opcode = 0x1): void
    {
        if (!$this->sock) {
            throw new RuntimeException('WebSocket 沒有連線');
        }
        $len = strlen($text);
        $frame = chr(0x80 | $opcode);
        if ($len < 126) {
            $frame .= chr(0x80 | $len);
        } elseif ($len < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $len);
        } else {
            $frame .= chr(0x80 | 127) . pack('J', $len);
        }
        $mask = random_bytes(4);
        $frame .= $mask;
        for ($i = 0; $i < $len; $i++) {
            $frame .= $text[$i] ^ $mask[$i % 4];
        }
        stream_set_blocking($this->sock, true);
        $written = 0;
        while ($written < strlen($frame)) {
            $n = fwrite($this->sock, substr($frame, $written));
            if ($n === false || $n === 0) {
                $this->close();
                throw new RuntimeException('WebSocket 送出失敗');
            }
            $written += $n;
        }
        stream_set_blocking($this->sock, false);
    }

    public function sendJson(array $data): void
    {
        $this->send(json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    /** 讀出目前收到的完整文字訊息（不會等待）。連線斷了丟例外。 */
    public function receive(): array
    {
        if (!$this->sock) {
            return [];
        }
        while (true) {
            $chunk = fread($this->sock, 65536);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $this->buf .= $chunk;
            $this->lastRecv = time();
        }
        if (feof($this->sock) && $this->buf === '') {
            $this->close();
            throw new RuntimeException('WebSocket 連線被關閉');
        }
        $messages = [];
        while (($frame = $this->parseFrame()) !== null) {
            [$fin, $opcode, $payload] = $frame;
            switch ($opcode) {
                case 0x0: // 分段的後續
                    $this->fragments .= $payload;
                    if ($fin && $this->fragOpcode !== null) {
                        $messages[] = $this->fragments;
                        $this->fragments = '';
                        $this->fragOpcode = null;
                    }
                    break;
                case 0x1:
                case 0x2:
                    if ($fin) {
                        $messages[] = $payload;
                    } else {
                        $this->fragments = $payload;
                        $this->fragOpcode = $opcode;
                    }
                    break;
                case 0x8:
                    $this->close();
                    throw new RuntimeException('伺服器關閉 WebSocket' . (strlen($payload) >= 2 ? '（代碼 ' . unpack('n', $payload)[1] . '）' : ''));
                case 0x9:
                    $this->send($payload, 0xA); // pong
                    break;
            }
        }
        return $messages;
    }

    /** 從緩衝區切出一個完整 frame；不夠就回 null */
    private function parseFrame(): ?array
    {
        $b = $this->buf;
        if (strlen($b) < 2) {
            return null;
        }
        $fin = (ord($b[0]) & 0x80) !== 0;
        $opcode = ord($b[0]) & 0x0F;
        $masked = (ord($b[1]) & 0x80) !== 0;
        $len = ord($b[1]) & 0x7F;
        $pos = 2;
        if ($len === 126) {
            if (strlen($b) < 4) return null;
            $len = unpack('n', substr($b, 2, 2))[1];
            $pos = 4;
        } elseif ($len === 127) {
            if (strlen($b) < 10) return null;
            $len = unpack('J', substr($b, 2, 8))[1];
            $pos = 10;
        }
        $maskKey = '';
        if ($masked) {
            if (strlen($b) < $pos + 4) return null;
            $maskKey = substr($b, $pos, 4);
            $pos += 4;
        }
        if (strlen($b) < $pos + $len) {
            return null;
        }
        $payload = substr($b, $pos, $len);
        if ($masked) {
            for ($i = 0; $i < $len; $i++) {
                $payload[$i] = $payload[$i] ^ $maskKey[$i % 4];
            }
        }
        $this->buf = substr($b, $pos + $len);
        return [$fin, $opcode, $payload];
    }

    public function close(): void
    {
        if ($this->sock) {
            @fwrite($this->sock, chr(0x88) . chr(0x80) . random_bytes(4));
            @fclose($this->sock);
        }
        $this->sock = null;
        $this->buf = '';
    }
}
