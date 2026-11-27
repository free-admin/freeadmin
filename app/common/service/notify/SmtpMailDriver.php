<?php
// 作者：赵建闯    邮箱：ansuxinkf@163.com
// +----------------------------------------------------------------------
// | FreeAdmin SMTP 邮件驱动（原生 socket 实现，不依赖第三方库）
// +----------------------------------------------------------------------

declare(strict_types=1);

namespace app\common\service\notify;

/**
 * SMTP 邮件驱动
 * 支持 ssl（465 直连）/ tls（587 STARTTLS）/ none 三种加密方式
 */
class SmtpMailDriver implements MailDriverInterface
{
    /** 连接/读写超时（秒） */
    protected const TIMEOUT = 15;

    /**
     * @param string $host      SMTP 主机
     * @param int    $port      端口
     * @param string $secure    ssl|tls|none
     * @param string $user      SMTP 账号
     * @param string $pass      SMTP 密码/授权码
     * @param string $from      发件邮箱（留空使用账号）
     * @param string $fromName  发件人名称
     */
    public function __construct(
        protected string $host,
        protected int $port,
        protected string $secure,
        protected string $user,
        protected string $pass,
        protected string $from = '',
        protected string $fromName = ''
    ) {
    }

    /**
     * 发送 HTML 邮件
     * @param string $to
     * @param string $subject
     * @param string $html
     * @return string
     */
    public function send(string $to, string $subject, string $html): string
    {
        if ($this->host === '') {
            throw new \RuntimeException('未配置 SMTP 主机');
        }
        $secure = in_array($this->secure, ['ssl', 'tls', 'none'], true) ? $this->secure : 'ssl';
        $remote = ($secure === 'ssl' ? 'ssl://' : '') . $this->host . ':' . $this->port;
        $context = stream_context_create([
            'ssl' => [
                'verify_peer'       => false,
                'verify_peer_name'  => false,
                'allow_self_signed' => true,
            ],
        ]);
        $fp = @stream_socket_client($remote, $errno, $errstr, self::TIMEOUT, STREAM_CLIENT_CONNECT, $context);
        if ($fp === false) {
            throw new \RuntimeException('SMTP 连接失败：' . ($errstr !== '' ? $errstr : '未知错误'));
        }
        stream_set_timeout($fp, self::TIMEOUT);

        $hostName = (string) (parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST) ?: 'localhost');
        $from     = $this->from !== '' ? $this->from : $this->user;
        if ($from === '') {
            $from = 'noreply@' . $hostName;
        }

        try {
            $this->expect($fp, [220]);
            $this->command($fp, 'EHLO ' . $hostName, [250]);
            if ($secure === 'tls') {
                $this->command($fp, 'STARTTLS', [220]);
                $method = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (!@stream_socket_enable_crypto($fp, true, $method)) {
                    throw new \RuntimeException('STARTTLS 加密协商失败');
                }
                $this->command($fp, 'EHLO ' . $hostName, [250]);
            }
            if ($this->user !== '') {
                $this->command($fp, 'AUTH LOGIN', [334]);
                $this->command($fp, base64_encode($this->user), [334]);
                $this->command($fp, base64_encode($this->pass), [235]);
            }
            $this->command($fp, 'MAIL FROM:<' . $from . '>', [250]);
            $this->command($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
            $this->command($fp, 'DATA', [354]);
            fwrite($fp, $this->buildMessage($from, $to, $subject, $html));
            $this->expect($fp, [250]);
            $this->command($fp, 'QUIT', [221]);
        } finally {
            fclose($fp);
        }

        return 'smtp ok';
    }

    /**
     * 组装 MIME 报文（UTF-8 + Base64 正文）
     * @param string $from
     * @param string $to
     * @param string $subject
     * @param string $html
     * @return string
     */
    protected function buildMessage(string $from, string $to, string $subject, string $html): string
    {
        $name    = $this->fromName !== '' ? $this->fromName : $from;
        $headers = [
            'Date: ' . date('r'),
            'From: =?UTF-8?B?' . base64_encode($name) . '?= <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: =?UTF-8?B?' . base64_encode($subject) . '?=',
            'Message-ID: <' . bin2hex(random_bytes(8)) . '@' . $this->host . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];

        return implode("\r\n", $headers) . "\r\n\r\n"
            . chunk_split(base64_encode($html), 76, "\r\n")
            . ".\r\n";
    }

    /**
     * 发送命令并校验响应码
     * @param resource $fp
     * @param string   $command
     * @param array    $codes
     * @return string
     */
    protected function command($fp, string $command, array $codes): string
    {
        fwrite($fp, $command . "\r\n");

        return $this->expect($fp, $codes);
    }

    /**
     * 读取响应并校验响应码（支持多行响应）
     * @param resource $fp
     * @param array    $codes
     * @return string
     */
    protected function expect($fp, array $codes): string
    {
        $response = '';
        while (($line = fgets($fp, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if ($response === '') {
            throw new \RuntimeException('SMTP 无响应（连接可能已断开）');
        }
        $code = (int) substr($response, 0, 3);
        if (!in_array($code, $codes, true)) {
            throw new \RuntimeException('SMTP 错误：' . trim($response));
        }

        return $response;
    }
}