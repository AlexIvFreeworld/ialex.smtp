<?php

namespace IAlex;

if (!class_exists(\PHPMailer\PHPMailer\PHPMailer::class, false)) {
    require_once dirname(__DIR__, 2) . '/lib/PHPMailer/Exception.php';
    require_once dirname(__DIR__, 2) . '/lib/PHPMailer/PHPMailer.php';
    require_once dirname(__DIR__, 2) . '/lib/PHPMailer/SMTP.php';
}

use PHPMailer\PHPMailer\PHPMailer;

class PreparedMailer extends PHPMailer
{
    private const HEADER_CC_REGEX = '/^\s*cc:(?<emails>.+)$/im';
    private const HEADER_BCC_REGEX = '/^\s*bcc:(?<emails>.+)$/im';

    public function sendPreparedMessage(
        string $sourceTo,
        string $subject,
        string $message,
        string $additionalHeaders = ''
    ): bool {
        $addresses = static::parseAddresses($sourceTo) ?: array();

        if (empty($addresses)) {
            return false;
        }

        $headers = trim($additionalHeaders, "\r\n");
        $this->Subject = $subject;

        $this->clearAllRecipients();

        foreach ($addresses as $address) {
            if (empty($address['address'])) {
                continue;
            }

            $this->addAddress($address['address'], (string) ($address['name'] ?? ''));
        }

        $headers = $this->appendMissingHeader($headers, 'From', $this->buildDefaultFromHeader());
        $headers = $this->appendMissingHeader($headers, 'To', $sourceTo);
        $headers = $this->appendMissingHeader($headers, 'Subject', $subject);
        $headers = $this->prepareRecipientsFromHeader($headers, self::HEADER_CC_REGEX, 'addCC');
        $headers = $this->prepareRecipientsFromHeader($headers, self::HEADER_BCC_REGEX, 'addBCC', true);

        $this->MIMEBody = $message;
        $this->MIMEHeader = $headers !== '' ? $headers . static::$LE : '';

        return $this->postSend();
    }

    private function prepareRecipientsFromHeader(
        string $headers,
        string $pattern,
        string $method,
        bool $removeHeader = false
    ): string {
        if (preg_match($pattern, $headers, $matches) !== 1) {
            return $headers;
        }

        $recipients = static::parseAddresses(trim((string) $matches['emails'])) ?: array();

        foreach ($recipients as $recipient) {
            if (empty($recipient['address'])) {
                continue;
            }

            $this->{$method}($recipient['address'], (string) ($recipient['name'] ?? ''));
        }

        if ($removeHeader) {
            $headers = $this->removeHeader(
                $headers,
                $method === 'addBCC' ? 'bcc' : 'cc'
            );
        }

        return $headers;
    }

    private function appendMissingHeader(string $headers, string $name, string $value): string
    {
        if ($value === '' || $this->hasHeader($headers, $name)) {
            return $headers;
        }

        if ($headers === '') {
            return $name . ': ' . $value;
        }

        return $headers . static::$LE . $name . ': ' . $value;
    }

    private function hasHeader(string $headers, string $name): bool
    {
        return preg_match('/^\s*' . preg_quote($name, '/') . ':/im', $headers) === 1;
    }

    private function removeHeader(string $headers, string $name): string
    {
        $headers = preg_replace(
            '/^\s*' . preg_quote($name, '/') . ':(.*)\R?/im',
            '',
            $headers
        );

        return trim((string) $headers, "\r\n");
    }

    private function buildDefaultFromHeader(): string
    {
        if ($this->From === '') {
            return '';
        }

        if ($this->FromName === '') {
            return $this->From;
        }

        return $this->FromName . ' <' . $this->From . '>';
    }
}
