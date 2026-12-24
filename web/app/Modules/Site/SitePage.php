<?php

declare(strict_types=1);

namespace App\Modules\Site;

/** A page of words that Admin can change. */
enum SitePage: string
{
    case About = 'about';
    case Faqs = 'faqs';
    case Contact = 'contact';
    case Privacy = 'privacy-policy';
    case Terms = 'terms-and-conditions';

    public function title(): string
    {
        return match ($this) {
            self::About => 'About us', self::Faqs => 'Questions and answers', self::Contact => 'Contact us', self::Privacy => 'Privacy Policy', self::Terms => 'Terms of Use',
        };
    }

    public function isLegal(): bool
    {
        return $this === self::Privacy || $this === self::Terms;
    }
}
