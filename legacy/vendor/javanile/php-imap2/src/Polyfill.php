<?php

/*
 * This file is part of the PHP IMAP2 package.
 *
 * (c) Francesco Bianco <bianco@javanile.org>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Javanile\Imap2;

use ZBateson\MailMimeParser\Message;
use ZBateson\MailMimeParser\Header\HeaderConsts;

class Polyfill
{
    // MintHCM #188326 START - real implementations instead of stubs (used when ext-imap is missing, e.g. PHP 8.4)
    public static function base64($string)
    {
        return base64_decode($string);
    }

    public static function convert8bit($string)
    {
        return quoted_printable_encode($string);
    }

    /**
     * Same result shape as native imap_mime_header_decode(): list of objects {charset, text},
     * text is not converted, plain parts get charset "default".
     */
    public static function mimeHeaderDecode($string)
    {
        $string = (string) $string;
        $result = [];
        $offset = 0;
        $previousEncoded = false;
        preg_match_all('/=\?([^?]+)\?([QqBb])\?([^?]*)\?=/', $string, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as $match) {
            $plain = substr($string, $offset, $match[0][1] - $offset);
            // RFC 2047: whitespace between adjacent encoded words is ignored
            if ('' !== $plain && !($previousEncoded && '' === trim($plain))) {
                $result[] = (object) ['charset' => 'default', 'text' => $plain];
            }
            $encoded = $match[3][0];
            $text = 'B' === strtoupper($match[2][0])
                ? base64_decode($encoded)
                : quoted_printable_decode(str_replace('_', ' ', $encoded));
            $charset = explode('*', $match[1][0])[0];
            $result[] = (object) ['charset' => $charset, 'text' => $text];
            $offset = $match[0][1] + strlen($match[0][0]);
            $previousEncoded = true;
        }
        if ($offset < strlen($string)) {
            $result[] = (object) ['charset' => 'default', 'text' => substr($string, $offset)];
        }

        return $result;
    }

    public static function mutf7ToUtf8($string)
    {
        return mb_convert_encoding($string, 'UTF-8', 'UTF7-IMAP');
    }

    public static function qPrint($string)
    {
        return quoted_printable_decode($string);
    }
    // MintHCM #188326 END

    public static function rfc822ParseAdrList($string, $defaultHost)
    {
        $message = Message::from('To: '.$string, false);

        return Functions::getAddressObjectList(
            $message->getHeader(HeaderConsts::TO)->getAddresses(),
            $defaultHost
        );
    }

    /**
     *
     * @param $headers
     * @param $defaultHostname
     *
     * @return mixed
     */
    public static function rfc822ParseHeaders($headers, $defaultHost = 'UNKNOWN')
    {
        $message = Message::from($headers, false);

        $date = $message->getHeaderValue(HeaderConsts::DATE);
        $subject = $message->getHeaderValue(HeaderConsts::SUBJECT);

        $hasReplyTo = $message->getHeader(HeaderConsts::REPLY_TO) !== null;
        $hasSender = $message->getHeader(HeaderConsts::SENDER) !== null;

        // MintHCM #188326 START - missing header (e.g. no "To:" for BCC-only mail) must not cause a fatal error
        $addresses = function ($name) use ($message) {
            $header = $message->getHeader($name);

            return null === $header ? [] : Functions::getAddressObjectList($header->getAddresses());
        };
        $messageId = $message->getHeaderValue(HeaderConsts::MESSAGE_ID);

        return (object) [
            'date' => $date,
            'Date' => $date,
            'subject' => $subject,
            'Subject' => $subject,
            'message_id' => null === $messageId ? null : '<'.$messageId.'>',
            'toaddress' => $message->getHeaderValue(HeaderConsts::TO),
            'to' => $addresses(HeaderConsts::TO),
            'fromaddress' => $message->getHeaderValue(HeaderConsts::FROM),
            'from' => $addresses(HeaderConsts::FROM),
            'reply_toaddress' => $message->getHeaderValue($hasReplyTo ? HeaderConsts::REPLY_TO : HeaderConsts::FROM),
            'reply_to' => $addresses($hasReplyTo ? HeaderConsts::REPLY_TO : HeaderConsts::FROM),
            'senderaddress' => $message->getHeaderValue($hasSender ? HeaderConsts::SENDER : HeaderConsts::FROM),
            'sender' => $addresses($hasSender ? HeaderConsts::SENDER : HeaderConsts::FROM),
        ];
        // MintHCM #188326 END
    }

    public static function rfc822WriteHeaders($string)
    {
        return $string;
    }

    // MintHCM #188326 START - mb_convert_decoding() does not exist and arguments were swapped; utf8() was a stub
    public static function utf7Decode($string)
    {
        return mb_convert_encoding($string, 'UTF-8', 'UTF7-IMAP');
    }

    public static function utf7Encode($string)
    {
        return mb_convert_encoding($string, 'UTF7-IMAP', 'UTF-8');
    }

    public static function utf8ToMutf7($string)
    {
        return mb_convert_encoding($string, 'UTF7-IMAP', 'UTF-8');
    }

    /**
     * Same as native imap_utf8(): decodes MIME encoded words and converts them to UTF-8.
     */
    public static function utf8($string)
    {
        $result = '';
        foreach (self::mimeHeaderDecode($string) as $part) {
            if ('default' === $part->charset || 0 === strcasecmp($part->charset, 'UTF-8')) {
                $result .= $part->text;
                continue;
            }
            try {
                $result .= mb_convert_encoding($part->text, 'UTF-8', $part->charset);
            } catch (\ValueError $e) {
                $converted = function_exists('iconv') ? @iconv($part->charset, 'UTF-8//IGNORE', $part->text) : false;
                $result .= false === $converted ? $part->text : $converted;
            }
        }

        return $result;
    }
    // MintHCM #188326 END

    public static function mailCompose($envelope, $bodies)
    {
        return false;
    }
}
