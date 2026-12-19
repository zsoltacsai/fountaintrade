<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Receipts;

enum DocumentKind: string
{
    case Slip = 'slip';
    case Receipt = 'receipt';

    public function key(DocumentTerm $term): string
    {
        return match ($this) {
            self::Slip => match ($term) {
                DocumentTerm::EmailSent => 'pos::document.slip.email_sent',
                DocumentTerm::MailSubject => 'pos::document.slip.mail.subject',
                DocumentTerm::MailNumber => 'pos::document.slip.mail.number',
                DocumentTerm::MailLinkIntro => 'pos::document.slip.mail.link_intro',
                DocumentTerm::MailLink => 'pos::document.slip.mail.link',
                DocumentTerm::MailFooter => 'pos::document.slip.mail.footer',
            },
            self::Receipt => match ($term) {
                DocumentTerm::EmailSent => 'pos::document.receipt.email_sent',
                DocumentTerm::MailSubject => 'pos::document.receipt.mail.subject',
                DocumentTerm::MailNumber => 'pos::document.receipt.mail.number',
                DocumentTerm::MailLinkIntro => 'pos::document.receipt.mail.link_intro',
                DocumentTerm::MailLink => 'pos::document.receipt.mail.link',
                DocumentTerm::MailFooter => 'pos::document.receipt.mail.footer',
            },
        };
    }

    /**
     * @param  array<string, string>  $replace
     */
    public function text(DocumentTerm $term, array $replace = []): string
    {
        return __($this->key($term), $replace);
    }
}
