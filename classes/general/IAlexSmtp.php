<?php

namespace IAlex;

use Bitrix\Main\Event;
use Bitrix\Main\Config\Option;
use Bitrix\Main\Mail\Context;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP as MailerSMTP;

class Smtp
{
    public const MODULE_ID = 'ialex.smtp';

    public static function onBeforePhpMail(Event $event): void
    {
    }

    public static function isEnabled(array $config = array()): bool
    {
        $settings = self::getConfig($config);

        return $settings['enabled'] === 'Y';
    }

    public static function getConfig(array $overrides = array()): array
    {
        $defaults = self::getDefaultOptions();
        $settings = array();

        foreach ($defaults as $name => $default) {
            $settings[$name] = Option::get(self::MODULE_ID, $name, $default);
        }

        foreach ($overrides as $name => $value) {
            if ($value === null) {
                continue;
            }

            $settings[$name] = $value;
        }

        $settings['enabled'] = ($settings['enabled'] ?? 'N') === 'Y' ? 'Y' : 'N';
        $settings['auth'] = ($settings['auth'] ?? 'N') === 'Y' ? 'Y' : 'N';
        $settings['debug'] = ($settings['debug'] ?? 'N') === 'Y' ? 'Y' : 'N';
        $settings['host'] = trim((string) ($settings['host'] ?? ''));
        $settings['port'] = max(1, (int) ($settings['port'] ?? 587));
        $settings['timeout'] = max(1, (int) ($settings['timeout'] ?? 10));
        $settings['charset'] = trim((string) ($settings['charset'] ?? '')) ?: 'UTF-8';
        $settings['username'] = trim((string) ($settings['username'] ?? ''));
        $settings['password'] = (string) ($settings['password'] ?? '');
        $settings['from_email'] = trim((string) ($settings['from_email'] ?? ''));
        $settings['from_name'] = trim((string) ($settings['from_name'] ?? ''));
        $settings['reply_to_email'] = trim((string) ($settings['reply_to_email'] ?? ''));
        $settings['reply_to_name'] = trim((string) ($settings['reply_to_name'] ?? ''));

        if (!in_array($settings['secure'], array('none', 'tls', 'ssl'), true)) {
            $settings['secure'] = 'tls';
        }

        return $settings;
    }

    public static function createMailer(array $config = array()): PHPMailer
    {
        self::loadMailerClasses();

        $settings = self::getConfig($config);

        self::assertRequiredSettings($settings);

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = $settings['host'];
        $mail->Port = (int) $settings['port'];
        $mail->Timeout = (int) $settings['timeout'];
        $mail->CharSet = $settings['charset'];
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->SMTPAuth = $settings['auth'] === 'Y';
        $mail->Username = $mail->SMTPAuth ? $settings['username'] : '';
        $mail->Password = $mail->SMTPAuth ? $settings['password'] : '';
        $mail->XMailer = self::MODULE_ID . ' + PHPMailer/' . PHPMailer::VERSION;

        self::configureSecurity($mail, $settings['secure']);
        self::configureDebug($mail, $settings['debug'] === 'Y');

        $mail->setFrom($settings['from_email'], $settings['from_name']);

        if ($settings['reply_to_email'] !== '') {
            $mail->addReplyTo($settings['reply_to_email'], $settings['reply_to_name']);
        }

        return $mail;
    }

    public static function sendCustomMail(
        $to,
        $subject,
        $message,
        $additionalHeaders = '',
        $additionalParameters = '',
        ?Context $context = null
    ): bool {
        $settings = self::getConfig();
        $summary = self::buildPreparedMessageSummary(
            (string) $to,
            (string) $subject,
            (string) $message,
            (string) $additionalHeaders,
            $settings,
            $context
        );

        if ($settings['enabled'] !== 'Y') {
            $result = self::sendNativeMail(
                (string) $to,
                (string) $subject,
                (string) $message,
                (string) $additionalHeaders,
                (string) $additionalParameters
            );

            if (!$result) {
                self::auditLog(
                    'IALEX_SMTP_NATIVE_FALLBACK_ERROR',
                    'ialex.smtp is disabled, native mail() fallback failed.',
                    $summary,
                    'ERROR'
                );
            }

            return $result;
        }

        if (!$context instanceof Context) {
            $context = new Context();
        }

        try {
            $result = self::sendPreparedPhpMail(
                (string) $to,
                (string) $subject,
                (string) $message,
                (string) $additionalHeaders,
                $context,
                $settings,
                true
            );

            if (!$result) {
                self::auditLog(
                    'IALEX_SMTP_CUSTOM_MAIL_RESULT_FALSE',
                    'custom_mail() SMTP send returned false.',
                    $summary,
                    'ERROR'
                );
            }

            return $result;
        } catch (\Throwable $exception) {
            $summary['error'] = $exception->getMessage();
            self::auditLog(
                'IALEX_SMTP_CUSTOM_MAIL_ERROR',
                'custom_mail() SMTP send failed.',
                $summary,
                'ERROR'
            );
            self::logMessage('Prepared SMTP send failed: ' . $exception->getMessage());

            return false;
        }
    }

    public static function send(array $message, array $config = array()): bool
    {
        $settings = self::getConfig($config);
        $summary = self::buildDirectMessageSummary($message, $settings);

        if ($settings['enabled'] !== 'Y') {
            throw new \RuntimeException('The ialex.smtp module is disabled.');
        }

        $mail = self::createMailer($settings);

        self::applyMessage($mail, $message);

        try {
            $result = $mail->send();

            if (!$result) {
                self::auditLog(
                    'IALEX_SMTP_DIRECT_SEND_ERROR',
                    'Direct SMTP send returned false.',
                    $summary,
                    'ERROR'
                );
            }

            return $result;
        } catch (MailerException $exception) {
            $summary['error'] = $exception->getMessage();
            self::auditLog(
                'IALEX_SMTP_DIRECT_SEND_EXCEPTION',
                'Direct SMTP send failed with exception.',
                $summary,
                'ERROR'
            );

            throw new \RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    public static function testConnection(array $config = array()): bool
    {
        $settings = self::getConfig($config);
        $summary = array(
            'transport' => self::buildTransportSummary($settings),
        );

        $mail = self::createMailer($settings);

        try {
            $result = $mail->smtpConnect();
            $mail->smtpClose();

            if (!$result) {
                self::auditLog(
                    'IALEX_SMTP_TEST_CONNECTION_ERROR',
                    'SMTP connection test returned false.',
                    $summary,
                    'ERROR'
                );
            }

            return $result;
        } catch (MailerException $exception) {
            $summary['error'] = $exception->getMessage();
            self::auditLog(
                'IALEX_SMTP_TEST_CONNECTION_EXCEPTION',
                'SMTP connection test failed with exception.',
                $summary,
                'ERROR'
            );

            throw new \RuntimeException($exception->getMessage(), 0, $exception);
        }
    }

    public static function sendPreparedPhpMail(
        string $to,
        string $subject,
        string $message,
        string $additionalHeaders = '',
        ?Context $context = null,
        array $config = array(),
        bool $skipAuditLog = false
    ): bool {
        self::loadMailerClasses();

        $settings = self::getConfig($config);
        $summary = self::buildPreparedMessageSummary(
            $to,
            $subject,
            $message,
            $additionalHeaders,
            $settings,
            $context
        );

        if ($settings['enabled'] !== 'Y') {
            throw new \RuntimeException('The ialex.smtp module is disabled.');
        }

        self::assertRequiredSettings($settings);

        $mailer = new PreparedMailer(true);
        self::configurePreparedMailer($mailer, $settings, $context);

        try {
            $result = $mailer->sendPreparedMessage($to, $subject, $message, $additionalHeaders);

            if (!$skipAuditLog && !$result) {
                self::auditLog(
                    'IALEX_SMTP_PREPARED_SEND_ERROR',
                    'Prepared SMTP send returned false.',
                    $summary,
                    'ERROR'
                );
            }

            return $result;
        } catch (\Throwable $exception) {
            if (!$skipAuditLog) {
                $summary['error'] = $exception->getMessage();
                self::auditLog(
                    'IALEX_SMTP_PREPARED_SEND_EXCEPTION',
                    'Prepared SMTP send failed with exception.',
                    $summary,
                    'ERROR'
                );
            }

            throw $exception;
        }
    }

    private static function applyMessage(PHPMailer $mail, array $message): void
    {
        if (empty($message['to'])) {
            throw new \InvalidArgumentException('The "to" field is required.');
        }

        self::applyAddresses($mail, $message['to'], 'addAddress', 'to');
        self::applyAddresses($mail, $message['cc'] ?? array(), 'addCC', 'cc');
        self::applyAddresses($mail, $message['bcc'] ?? array(), 'addBCC', 'bcc');

        if (!empty($message['reply_to'])) {
            $mail->clearReplyTos();
            self::applyAddresses($mail, $message['reply_to'], 'addReplyTo', 'reply_to');
        }

        if (!empty($message['from'])) {
            $mail->setFrom(
                trim((string) $message['from']),
                trim((string) ($message['from_name'] ?? ''))
            );
        }

        $mail->Subject = (string) ($message['subject'] ?? '');

        $isHtml = !array_key_exists('is_html', $message) || (bool) $message['is_html'];
        $mail->isHTML($isHtml);
        $mail->Body = (string) ($message['body'] ?? '');

        if (!empty($message['alt_body'])) {
            $mail->AltBody = (string) $message['alt_body'];
        } elseif ($isHtml) {
            $mail->AltBody = trim(strip_tags((string) ($message['body'] ?? '')));
        }

        if (!empty($message['headers']) && is_array($message['headers'])) {
            self::applyHeaders($mail, $message['headers']);
        }

        if (!empty($message['attachments']) && is_array($message['attachments'])) {
            self::applyAttachments($mail, $message['attachments']);
        }
    }

    private static function applyAddresses(PHPMailer $mail, $addresses, string $method, string $field): void
    {
        if ($addresses === null || $addresses === '' || $addresses === array()) {
            return;
        }

        foreach (self::normalizeCollection($addresses) as $address) {
            if (is_string($address)) {
                $email = trim($address);

                if ($email === '') {
                    continue;
                }

                $mail->{$method}($email);
                continue;
            }

            if (!is_array($address)) {
                throw new \InvalidArgumentException(sprintf('Invalid "%s" entry format.', $field));
            }

            $email = trim((string) ($address['email'] ?? $address['address'] ?? ''));
            $name = trim((string) ($address['name'] ?? ''));

            if ($email === '') {
                throw new \InvalidArgumentException(sprintf('Empty email in "%s" entry.', $field));
            }

            $mail->{$method}($email, $name);
        }
    }

    private static function applyHeaders(PHPMailer $mail, array $headers): void
    {
        foreach ($headers as $name => $value) {
            if (is_int($name) && is_array($value)) {
                $headerName = trim((string) ($value['name'] ?? ''));
                $headerValue = (string) ($value['value'] ?? '');
            } else {
                $headerName = trim((string) $name);
                $headerValue = (string) $value;
            }

            if ($headerName === '') {
                continue;
            }

            $mail->addCustomHeader($headerName, $headerValue);
        }
    }

    private static function applyAttachments(PHPMailer $mail, array $attachments): void
    {
        foreach ($attachments as $attachment) {
            if (is_string($attachment)) {
                $path = trim($attachment);

                if ($path === '') {
                    continue;
                }

                $mail->addAttachment($path);
                continue;
            }

            if (!is_array($attachment)) {
                throw new \InvalidArgumentException('Invalid attachment format.');
            }

            $path = trim((string) ($attachment['path'] ?? ''));

            if ($path === '') {
                throw new \InvalidArgumentException('Attachment path is required.');
            }

            $mail->addAttachment(
                $path,
                (string) ($attachment['name'] ?? ''),
                (string) ($attachment['encoding'] ?? PHPMailer::ENCODING_BASE64),
                (string) ($attachment['type'] ?? ''),
                (string) ($attachment['disposition'] ?? 'attachment')
            );
        }
    }

    private static function configureSecurity(PHPMailer $mail, string $secure): void
    {
        if ($secure === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            $mail->SMTPAutoTLS = false;

            return;
        }

        if ($secure === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            $mail->SMTPAutoTLS = true;

            return;
        }

        $mail->SMTPSecure = '';
        $mail->SMTPAutoTLS = false;
    }

    private static function configurePreparedMailer(PreparedMailer $mailer, array $settings, ?Context $context = null): void
    {
        $mailer->isSMTP();
        $mailer->Host = $settings['host'];
        $mailer->Port = (int) $settings['port'];
        $mailer->Timeout = (int) $settings['timeout'];
        $mailer->CharSet = $settings['charset'];
        $mailer->Encoding = PHPMailer::ENCODING_BASE64;
        $mailer->SMTPAuth = $settings['auth'] === 'Y';
        $mailer->Username = $mailer->SMTPAuth ? $settings['username'] : '';
        $mailer->Password = $mailer->SMTPAuth ? $settings['password'] : '';
        $mailer->SMTPKeepAlive = false;
        $mailer->XMailer = self::MODULE_ID . ' + PHPMailer/' . PHPMailer::VERSION;

        // Use configured sender as SMTP envelope sender for stable SMTP authentication.
        $mailer->Sender = $settings['from_email'];
        $mailer->From = $settings['from_email'];
        $mailer->FromName = $settings['from_name'];

        self::configureSecurity($mailer, $settings['secure']);
        self::configureDebug($mailer, $settings['debug'] === 'Y');
    }

    private static function configureDebug(PHPMailer $mail, bool $enabled): void
    {
        $mail->SMTPDebug = $enabled ? MailerSMTP::DEBUG_SERVER : MailerSMTP::DEBUG_OFF;

        if (!$enabled) {
            return;
        }

        $mail->Debugoutput = static function ($message, $level): void {
            $logMessage = '[ialex.smtp][' . $level . '] ' . $message;

            if (function_exists('AddMessage2Log')) {
                AddMessage2Log($logMessage, self::MODULE_ID);
                return;
            }

            error_log($logMessage);
        };
    }

    private static function loadMailerClasses(): void
    {
        if (!class_exists(PHPMailer::class, false)) {
            require_once dirname(__DIR__, 2) . '/lib/PHPMailer/Exception.php';
            require_once dirname(__DIR__, 2) . '/lib/PHPMailer/PHPMailer.php';
            require_once dirname(__DIR__, 2) . '/lib/PHPMailer/SMTP.php';
        }
    }

    private static function sendNativeMail(
        string $to,
        string $subject,
        string $message,
        string $additionalHeaders = '',
        string $additionalParameters = ''
    ): bool {
        if ($additionalParameters !== '') {
            return @mail($to, $subject, $message, $additionalHeaders, $additionalParameters);
        }

        return @mail($to, $subject, $message, $additionalHeaders);
    }

    private static function logMessage(string $message): void
    {
        if (function_exists('AddMessage2Log')) {
            AddMessage2Log($message, self::MODULE_ID);

            return;
        }

        error_log('[' . self::MODULE_ID . '] ' . $message);
    }

    private static function auditLog(
        string $auditTypeId,
        string $message,
        array $context,
        string $severity
    ): void {
        if (!class_exists(\CEventLog::class)) {
            return;
        }

        $description = $message;
        $normalizedContext = self::normalizeLogContext($context);

        if (!empty($normalizedContext)) {
            $encodedContext = json_encode(
                $normalizedContext,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            if ($encodedContext === false) {
                $encodedContext = print_r($normalizedContext, true);
            }

            $description .= "\n" . $encodedContext;
        }

        \CEventLog::Add(array(
            'SEVERITY' => $severity,
            'AUDIT_TYPE_ID' => $auditTypeId,
            'MODULE_ID' => self::MODULE_ID,
            'ITEM_ID' => $auditTypeId,
            'DESCRIPTION' => $description,
        ));
    }

    private static function assertRequiredSettings(array $settings): void
    {
        if ($settings['host'] === '') {
            throw new \InvalidArgumentException('SMTP host is required.');
        }

        if ($settings['from_email'] === '') {
            throw new \InvalidArgumentException('Sender email is required.');
        }

        if ($settings['auth'] === 'Y' && $settings['username'] === '') {
            throw new \InvalidArgumentException('SMTP username is required when authentication is enabled.');
        }

        if ($settings['auth'] === 'Y' && $settings['password'] === '') {
            throw new \InvalidArgumentException('SMTP password is required when authentication is enabled.');
        }
    }

    private static function getDefaultOptions(): array
    {
        static $defaults;

        if ($defaults === null) {
            $defaults = array();
            $defaultsFile = dirname(__DIR__, 2) . '/default_option.php';

            if (is_file($defaultsFile)) {
                include $defaultsFile;

                if (isset($ialex_smtp_default_option) && is_array($ialex_smtp_default_option)) {
                    $defaults = $ialex_smtp_default_option;
                }
            }
        }

        return $defaults;
    }

    private static function buildPreparedMessageSummary(
        string $to,
        string $subject,
        string $message,
        string $additionalHeaders,
        array $settings,
        ?Context $context = null
    ): array {
        return array(
            'transport' => self::buildTransportSummary($settings),
            'recipients' => self::truncate(self::maskEmailString($to), 250),
            'subject' => self::truncate($subject, 180),
            'message_length' => strlen($message),
            'headers_length' => strlen($additionalHeaders),
            'context_has_smtp' => $context instanceof Context && $context->getSmtp() !== null ? 'Y' : 'N',
        );
    }

    private static function buildDirectMessageSummary(array $message, array $settings): array
    {
        return array(
            'transport' => self::buildTransportSummary($settings),
            'to' => self::truncate(self::maskEmailString(self::stringifyForLog($message['to'] ?? '')), 250),
            'cc' => self::truncate(self::maskEmailString(self::stringifyForLog($message['cc'] ?? '')), 250),
            'bcc' => self::truncate(self::maskEmailString(self::stringifyForLog($message['bcc'] ?? '')), 250),
            'subject' => self::truncate((string) ($message['subject'] ?? ''), 180),
            'is_html' => !array_key_exists('is_html', $message) || (bool) $message['is_html'] ? 'Y' : 'N',
            'attachments_count' => isset($message['attachments']) && is_array($message['attachments'])
                ? count($message['attachments'])
                : 0,
        );
    }

    private static function buildTransportSummary(array $settings): array
    {
        return array(
            'host' => (string) ($settings['host'] ?? ''),
            'port' => (int) ($settings['port'] ?? 0),
            'secure' => (string) ($settings['secure'] ?? ''),
            'auth' => (string) ($settings['auth'] ?? 'N'),
            'username' => self::maskIdentifier((string) ($settings['username'] ?? '')),
            'from_email' => self::maskEmail((string) ($settings['from_email'] ?? '')),
            'reply_to_email' => self::maskEmail((string) ($settings['reply_to_email'] ?? '')),
            'timeout' => (int) ($settings['timeout'] ?? 0),
        );
    }

    private static function normalizeLogContext(array $context): array
    {
        $result = array();

        foreach ($context as $key => $value) {
            if (is_array($value)) {
                $result[$key] = self::normalizeLogContext($value);
                continue;
            }

            if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
                $result[$key] = $value;
                continue;
            }

            $result[$key] = self::truncate((string) $value, 500);
        }

        return $result;
    }

    private static function stringifyForLog($value): string
    {
        if (is_scalar($value) || $value === null) {
            return (string) $value;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($encoded !== false) {
            return $encoded;
        }

        return print_r($value, true);
    }

    private static function maskEmailString(string $value): string
    {
        if ($value === '') {
            return '';
        }

        return (string) preg_replace_callback(
            '/([a-z0-9._%+\-]+)@([a-z0-9.\-]+\.[a-z]{2,})/iu',
            static function (array $matches): string {
                return self::maskEmail($matches[0]);
            },
            $value
        );
    }

    private static function maskEmail(string $value): string
    {
        $value = trim($value);

        if ($value === '' || strpos($value, '@') === false) {
            return $value;
        }

        list($local, $domain) = explode('@', $value, 2);
        $localLength = function_exists('mb_strlen') ? mb_strlen($local) : strlen($local);
        $visibleLength = min(2, $localLength);
        $visibleLocal = $visibleLength > 0
            ? (function_exists('mb_substr') ? mb_substr($local, 0, $visibleLength) : substr($local, 0, $visibleLength))
            : '';

        return $visibleLocal . '***@' . $domain;
    }

    private static function maskIdentifier(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (strpos($value, '@') !== false) {
            return self::maskEmail($value);
        }

        $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
        $visibleLength = min(2, $length);
        $visible = $visibleLength > 0
            ? (function_exists('mb_substr') ? mb_substr($value, 0, $visibleLength) : substr($value, 0, $visibleLength))
            : '';

        return $visible . '***';
    }

    private static function truncate(string $value, int $maxLength): string
    {
        if ($maxLength < 1) {
            return '';
        }

        $length = function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);

        if ($length <= $maxLength) {
            return $value;
        }

        $sliceLength = max(1, $maxLength - 3);
        $prefix = function_exists('mb_substr') ? mb_substr($value, 0, $sliceLength) : substr($value, 0, $sliceLength);

        return $prefix . '...';
    }

    private static function normalizeCollection($value): array
    {
        if (!is_array($value)) {
            return array($value);
        }

        if (array_key_exists('email', $value) || array_key_exists('address', $value)) {
            return array($value);
        }

        return $value;
    }
}
