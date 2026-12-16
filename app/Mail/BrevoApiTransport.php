<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Mail transport that sends email through Brevo's HTTPS API
 * (port 443) instead of SMTP. Hosts such as Render's free plan block the
 * SMTP ports 25, 465 and 587, so password reset links, welcome emails and
 * notifications are sent this way when MAIL_MAILER=brevo.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

namespace App\Mail;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\MessageConverter;

class BrevoApiTransport extends AbstractTransport
{
    /**
     * Brevo's transactional email endpoint.
     */
    public const ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

    /**
     * @param  string  $strApiKey  The Brevo API key (never logged or shown).
     * @param  int  $intTimeoutSeconds  How long to wait for Brevo before giving up.
     */
    public function __construct(
        private readonly string $strApiKey,
        private readonly int $intTimeoutSeconds = 15,
    ) {
        parent::__construct();
    }

    /**
     * Sends one message through the Brevo API. Any failure is thrown as a
     * TransportException, the same as a failed SMTP send, so callers such as
     * PasswordResetLinkController show their friendly error message.
     */
    protected function doSend(SentMessage $objMessage): void
    {
        if ($this->strApiKey === '') {
            throw new TransportException('The Brevo mailer is selected but BREVO_API_KEY is not set.');
        }

        $objEmail = MessageConverter::toEmail($objMessage->getOriginalMessage());
        $arrPayload = $this->_buildPayload($objEmail);

        try {
            $objResponse = Http::withHeaders(['api-key' => $this->strApiKey])
                ->acceptJson()
                ->timeout($this->intTimeoutSeconds)
                ->post(self::ENDPOINT, $arrPayload);
        } catch (ConnectionException $objException) {
            throw new TransportException('Could not reach the Brevo email API.', 0, $objException);
        }

        if ($objResponse->failed()) {
            // Brevo's error body holds only a code and message, never the key.
            throw new TransportException(sprintf(
                'Brevo rejected the email (HTTP %d): %s',
                $objResponse->status(),
                (string) $objResponse->json('message', 'no message'),
            ));
        }
    }

    /**
     * Converts a Symfony email into the JSON body Brevo expects.
     *
     * @return array<string, mixed>
     */
    private function _buildPayload(Email $objEmail): array
    {
        $arrFrom = $objEmail->getFrom();
        $arrPayload = [
            'sender' => $this->_formatAddress($arrFrom[0]),
            'to' => array_map(fn (Address $objAddress) => $this->_formatAddress($objAddress), $objEmail->getTo()),
            'subject' => (string) $objEmail->getSubject(),
        ];

        if ($objEmail->getCc() !== []) {
            $arrPayload['cc'] = array_map(fn (Address $objAddress) => $this->_formatAddress($objAddress), $objEmail->getCc());
        }

        if ($objEmail->getBcc() !== []) {
            $arrPayload['bcc'] = array_map(fn (Address $objAddress) => $this->_formatAddress($objAddress), $objEmail->getBcc());
        }

        $arrReplyTo = $objEmail->getReplyTo();

        if ($arrReplyTo !== []) {
            $arrPayload['replyTo'] = $this->_formatAddress($arrReplyTo[0]);
        }

        $strHtml = $objEmail->getHtmlBody();
        $strText = $objEmail->getTextBody();

        if ($strHtml !== null) {
            $arrPayload['htmlContent'] = (string) $strHtml;
        }

        if ($strText !== null) {
            $arrPayload['textContent'] = (string) $strText;
        }

        $arrAttachments = [];

        foreach ($objEmail->getAttachments() as $objAttachment) {
            $arrAttachments[] = [
                'name' => $objAttachment->getFilename() ?? 'attachment',
                'content' => base64_encode($objAttachment->getBody()),
            ];
        }

        if ($arrAttachments !== []) {
            $arrPayload['attachment'] = $arrAttachments;
        }

        return $arrPayload;
    }

    /**
     * Formats one address as Brevo's {email, name} object.
     *
     * @return array<string, string>
     */
    private function _formatAddress(Address $objAddress): array
    {
        $arrAddress = ['email' => $objAddress->getAddress()];

        if ($objAddress->getName() !== '') {
            $arrAddress['name'] = $objAddress->getName();
        }

        return $arrAddress;
    }

    /**
     * The transport's name, used by Symfony in log and debug output.
     */
    public function __toString(): string
    {
        return 'brevo+api://api.brevo.com';
    }
}
