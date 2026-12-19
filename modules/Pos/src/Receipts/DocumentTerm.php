<?php

declare(strict_types=1);

namespace FountainTrade\Pos\Receipts;

enum DocumentTerm
{
    case EmailSent;
    case MailSubject;
    case MailNumber;
    case MailLinkIntro;
    case MailLink;
    case MailFooter;
}
