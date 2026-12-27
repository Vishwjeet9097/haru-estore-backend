<?php

namespace App\Services;

class DisposableEmailGuard
{
    /**
     * Curated list of common disposable / temporary email domains.
     * Always compared lowercased, including subdomains (e.g. sub.mailinator.com).
     */
    private const BLOCKED_DOMAINS = [
        '10minutemail.com', '10minutemail.net', '10minutemail.org', '20minutemail.com',
        '33mail.com', 'anonbox.net', 'binkmail.com', 'burnermail.io', 'chacuo.net',
        'deadaddress.com', 'discard.email', 'discardmail.com', 'dispostable.com',
        'dodgeit.com', 'dodgit.com', 'drdrb.net', 'dropmail.me', 'emailondeck.com',
        'emailtemporario.com.br', 'fakeinbox.com', 'fakemailgenerator.com', 'filzmail.com',
        'fmail.cc', 'getairmail.com', 'getnada.com', 'grr.la', 'guerrillamail.biz',
        'guerrillamail.com', 'guerrillamail.de', 'guerrillamail.info', 'guerrillamail.net',
        'guerrillamail.org', 'guerrillamailblock.com', 'harakirimail.com', 'inboxbear.com',
        'inboxkitten.com', 'incognitomail.org', 'jetable.org', 'kasmail.com',
        'koszmail.pl', 'kurzepost.de', 'letthemeatspam.com', 'linshiyouxiang.net',
        'mail-temporaire.fr', 'mailcatch.com', 'maildrop.cc', 'mailexpire.com',
        'mailforspam.com', 'mailhazard.com', 'mailinater.com', 'mailinator.com',
        'mailinator.net', 'mailinator.org', 'mailinator2.com', 'mailnesia.com',
        'mailnull.com', 'mailsac.com', 'mailscrap.com', 'mailtothis.com',
        'meltmail.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'mt2015.com',
        'mytemp.email', 'nada.email', 'nospam.ze.tc', 'nowmymail.com',
        'objectmail.com', 'oneoffemail.com', 'pokemail.net', 'proxymail.eu',
        'rcpt.at', 'receiveee.com', 'safetymail.info', 'sharklasers.com',
        'shitmail.me', 'smellfear.com', 'spam4.me', 'spamavert.com',
        'spambog.com', 'spambox.us', 'spamgourmet.com', 'spamherelots.com',
        'spamhole.com', 'spamspot.com', 'spamthis.co.uk', 'supergreatmail.com',
        'temp-mail.io', 'temp-mail.org', 'tempail.com', 'tempemail.com',
        'tempemail.net', 'tempinbox.com', 'tempmail.com', 'tempmail.de',
        'tempmail.net', 'tempmail.org', 'tempmailaddress.com', 'tempmailo.com',
        'throwaway.email', 'throwawaymail.com', 'tmail.ws', 'tmpmail.net',
        'tmpmail.org', 'trash-mail.com', 'trashmail.com', 'trashmail.de',
        'trashmail.me', 'trashmail.net', 'trashmail.org', 'trashymail.com',
        'wegwerfmail.de', 'wegwerfmail.net', 'yopmail.com', 'yopmail.fr',
        'yopmail.net', 'zippymail.info',
    ];

    public static function isDisposable(string $email): bool
    {
        $clean = strtolower(trim($email));
        $atPos = strrpos($clean, '@');
        if ($atPos === false) {
            return true;
        }
        $domain = substr($clean, $atPos + 1);
        if ($domain === '' || ! str_contains($domain, '.')) {
            return true;
        }

        foreach (self::BLOCKED_DOMAINS as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.' . $blocked)) {
                return true;
            }
        }

        return false;
    }

    public static function rejectionMessage(): string
    {
        return 'Temporary or disposable email addresses are not allowed. Please use a genuine email address (such as Gmail, Outlook, Yahoo, or your work email).';
    }
}
