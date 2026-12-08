<?php
declare(strict_types=1);

namespace Core\Mail;

/** One outgoing email. Plain text is required; HTML is optional. */
final class Message
{
    /**
     * @param array<string,string> $headers extra headers, e.g. List-Unsubscribe (a "Message-ID" entry sets the message id)
     * @param ?string $returnPath envelope sender (Return-Path), e.g. a VERP bounce address
     * @param list<array{name:string,type:string,content:string}> $attachments small files, e.g. a calendar invitation (.ics)
     */
    public function __construct(
        public readonly string $toEmail,
        public readonly string $toName,
        public readonly string $subject,
        public readonly string $text,
        public readonly ?string $html = null,
        public readonly ?string $replyTo = null,
        public readonly array $headers = [],
        public readonly ?string $returnPath = null,
        public readonly array $attachments = [],
    ) {
        if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid recipient address');
        }
        if (preg_match('/[\r\n]/', $subject . $toName . (string) $replyTo)) {
            throw new \InvalidArgumentException('Header injection attempt');
        }
        if ($returnPath !== null && !filter_var($returnPath, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid return path');
        }
        $size = 0;
        foreach ($attachments as $a) {
            if (!is_array($a) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$/', (string) ($a['name'] ?? '')) || !preg_match('~^[a-z]+/[a-z0-9.+-]+(; ?[a-z]+=[A-Za-z0-9-]+)*$~', (string) ($a['type'] ?? '')) || !is_string($a['content'] ?? null)) {
                throw new \InvalidArgumentException('Invalid attachment');
            }
            $size += strlen($a['content']);
        }
        if ($size > 256 * 1024) {
            throw new \InvalidArgumentException('Attachments too large');
        }
    }

    /** A copy with a different envelope sender and extra headers (VERP and tracking headers). */
    public function withEnvelope(?string $returnPath, array $headers): self
    {
        return new self($this->toEmail, $this->toName, $this->subject, $this->text, $this->html, $this->replyTo, $headers + $this->headers, $returnPath, $this->attachments);
    }
}
