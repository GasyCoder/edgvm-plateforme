<?php

namespace App\Enums;

/**
 * Par où part un message de l'École.
 */
enum CanalDiffusion: string
{
    case Email = 'email';
    case Sms = 'sms';
    case LesDeux = 'les_deux';

    public function libelle(): string
    {
        return match ($this) {
            self::Email => 'E-mail',
            self::Sms => 'SMS',
            self::LesDeux => 'E-mail et SMS',
        };
    }

    public function parEmail(): bool
    {
        return $this !== self::Sms;
    }

    public function parSms(): bool
    {
        return $this !== self::Email;
    }
}
