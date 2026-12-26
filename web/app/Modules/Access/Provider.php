<?php

declare(strict_types=1);

namespace App\Modules\Access;

/** The companies whose account can open an account here. Their addresses are fixed in code. */
enum Provider: string
{
    case Google = 'google';
    case Facebook = 'facebook';
    case LinkedIn = 'linkedin';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google', self::Facebook => 'Facebook', self::LinkedIn => 'LinkedIn'
        };
    }

    /** Its name among the integrations. */
    public function service(): string
    {
        return "{$this->value}-sign-in";
    }

    public function door(): string
    {
        return match ($this) {
            self::Google => 'https://accounts.google.com/o/oauth2/v2/auth',
            self::Facebook => 'https://www.facebook.com/v26.0/dialog/oauth',
            self::LinkedIn => 'https://www.linkedin.com/oauth/v2/authorization',
        };
    }

    public function exchange(): string
    {
        return match ($this) {
            self::Google => 'https://oauth2.googleapis.com/token',
            self::Facebook => 'https://graph.facebook.com/v26.0/oauth/access_token',
            self::LinkedIn => 'https://www.linkedin.com/oauth/v2/accessToken',
        };
    }

    public function person(): string
    {
        return match ($this) {
            self::Google => 'https://openidconnect.googleapis.com/v1/userinfo',
            self::Facebook => 'https://graph.facebook.com/v26.0/me',
            self::LinkedIn => 'https://api.linkedin.com/v2/userinfo',
        };
    }

    public function scope(): string
    {
        return $this === self::Facebook ? 'public_profile,email' : 'openid profile email';
    }

    /** Only Google can swear for an address, and only for one that it looks after itself. */
    public function isSure(?string $email, mixed $verified, mixed $company): bool
    {
        return $this === self::Google && $email !== null && filter_var($verified, FILTER_VALIDATE_BOOL) && (str_ends_with($email, '@gmail.com') || (is_string($company) && $company !== ''));
    }
}
